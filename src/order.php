<?php
// 模擬注文: 注文トークン、購入者名の検証、注文の確定(トランザクション)
declare(strict_types=1);

const CUSTOMER_NAME_MAX = 50;

/**
 * 注文トークン(注文を1回だけ受け付けるための使い捨ての文字列)を返す。
 * すでにあればそれを使う(再読み込みで、開いている確認画面が無効にならないように)。
 * 注文が確定したら消す。
 */
function order_token(): string
{
    if (!isset($_SESSION['order_token']) || !is_string($_SESSION['order_token'])) {
        $_SESSION['order_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['order_token'];
}

/**
 * 購入者名を検証する。
 * 戻り値: ['value' => 前後の空白を取った名前, 'error' => エラー文(問題なければ null)]
 */
function validate_customer_name(mixed $raw): array
{
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
        return ['value' => '', 'error' => 'お名前を正しく入力してください。'];
    }
    // 前後の空白を取り除く。\x{3000} は全角スペース(\s だけでは取れないため)
    $name = preg_replace('/\A[\s\x{3000}]+|[\s\x{3000}]+\z/u', '', $raw);

    if ($name === '') {
        return ['value' => '', 'error' => 'お名前を入力してください。'];
    }
    // \p{Cc}: 改行・タブなどの制御文字
    if (preg_match('/\p{Cc}/u', $name)) {
        return ['value' => $name, 'error' => 'お名前に改行などの特殊な文字は使えません。'];
    }
    if (mb_strlen($name) > CUSTOMER_NAME_MAX) {
        return ['value' => $name, 'error' => 'お名前は' . CUSTOMER_NAME_MAX . '文字以内で入力してください。'];
    }
    return ['value' => $name, 'error' => null];
}

/**
 * 注文を確定する。在庫の減算と注文の記録を1つのトランザクションで行う。
 * $expectedTotal: 確認画面に表示した合計。確定時の合計と違えば確定しない
 * 戻り値: 成功 ['ok' => true, 'order_id' => 注文ID] / 失敗 ['ok' => false, 'message' => 理由]
 */
function place_order(array $cart, string $customerName, int $expectedTotal): array
{
    // 商品IDの小さい順に処理する(2つの注文が互いのロックを待ち続けるデッドロックを避けるため)
    ksort($cart, SORT_NUMERIC);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // 在庫の確認と減算を1文で行う。RETURNING で、減らした行の商品名と価格を受け取る。
        // 同じ名前のプレースホルダーは2回使えない(本物のプリペアのとき)ので :qty と :need に分ける
        $update = $pdo->prepare(
            'UPDATE products SET stock = stock - :qty
              WHERE id = :id AND stock >= :need
          RETURNING name, price'
        );

        $items = [];
        $total = 0;
        foreach ($cart as $productId => $qty) {
            $productId = (int) $productId;
            $qty = (int) $qty;
            $update->execute([':qty' => $qty, ':id' => $productId, ':need' => $qty]);
            $row = $update->fetch();

            if ($row === false) {
                // 在庫不足(または商品がない): ここまでの減算もすべて取り消す
                $pdo->rollBack();
                $product = find_product($productId);
                $message = $product === null
                    ? '取り扱いがなくなった商品があります。'
                    : "「{$product['name']}」の在庫が足りません(残り{$product['stock']}点)。数量をご確認ください。";
                return ['ok' => false, 'message' => $message];
            }

            $items[] = [
                'product_id' => $productId,
                'name'       => $row['name'],
                'price'      => (int) $row['price'],
                'quantity'   => $qty,
            ];
            $total += (int) $row['price'] * $qty;
        }

        if ($total !== $expectedTotal) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => '価格が変わりました。内容をご確認のうえ、もう一度確定してください。'];
        }

        $insertOrder = $pdo->prepare(
            'INSERT INTO orders (customer_name, total_amount) VALUES (:name, :total) RETURNING id'
        );
        $insertOrder->execute([':name' => $customerName, ':total' => $total]);
        $orderId = (int) $insertOrder->fetchColumn();

        // 注文時点の商品名と価格をコピーして残す
        $insertItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity)
             VALUES (:order_id, :product_id, :name, :price, :qty)'
        );
        foreach ($items as $item) {
            $insertItem->execute([
                ':order_id'   => $orderId,
                ':product_id' => $item['product_id'],
                ':name'       => $item['name'],
                ':price'      => $item['price'],
                ':qty'        => $item['quantity'],
            ]);
        }

        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId];
    } catch (Throwable $e) {
        // 想定外のエラー: 取り消してから例外を投げ直す(画面には「エラーが発生しました」、詳細はログ)
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** 注文番号の表示形式(6桁) */
function format_order_number(int $orderId): string
{
    return sprintf('%06d', $orderId);
}
