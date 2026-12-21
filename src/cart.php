<?php
// ショッピングカート
// セッションには「商品ID => 数量」だけを持つ。価格・商品名は持たず、表示のたびに DB から読む。
declare(strict_types=1);

const CART_MAX_QTY = 99; // 1商品あたりの数量の上限(在庫数がこれより少なければ在庫数が上限)

/** セッションのカート [商品ID => 数量] */
function cart_get(): array
{
    $cart = $_SESSION['cart'] ?? [];
    return is_array($cart) ? $cart : [];
}

function cart_save(array $cart): void
{
    $_SESSION['cart'] = $cart;
}

/** 商品を1件読む。なければ null */
function find_product(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** その商品をカートに入れられる最大数 */
function cart_limit(array $product): int
{
    return min((int) $product['stock'], CART_MAX_QTY);
}

/**
 * カートに1個入れる。
 * 戻り値: ['ok' => 成功したか, 'message' => 画面に出す文]
 */
function cart_add(int $productId): array
{
    $product = find_product($productId);
    if ($product === null) {
        return ['ok' => false, 'message' => '指定された商品が見つかりません。'];
    }
    $limit = cart_limit($product);
    if ($limit < 1) {
        return ['ok' => false, 'message' => "「{$product['name']}」は売り切れのため、カートに入れられません。"];
    }

    $cart = cart_get();
    $newQty = (int) ($cart[$productId] ?? 0) + 1;
    if ($newQty > $limit) {
        return ['ok' => false, 'message' => "「{$product['name']}」は{$limit}点までしかカートに入れられません。"];
    }

    $cart[$productId] = $newQty;
    cart_save($cart);
    return ['ok' => true, 'message' => "「{$product['name']}」をカートに入れました。"];
}

/** 数量を変更する。$rawQty はブラウザから届いた値(まだ検証していない) */
function cart_update(int $productId, mixed $rawQty): array
{
    $cart = cart_get();
    if (!isset($cart[$productId])) {
        return ['ok' => false, 'message' => 'カートに入っていない商品です。'];
    }
    $product = find_product($productId);
    if ($product === null) {
        return ['ok' => false, 'message' => '指定された商品が見つかりません。'];
    }
    $limit = cart_limit($product);
    if ($limit < 1) {
        return ['ok' => false, 'message' => "「{$product['name']}」は売り切れのため、数量を変更できません。"];
    }

    $qty = validate_int($rawQty, 1, $limit);
    if ($qty === null) {
        return ['ok' => false, 'message' => "「{$product['name']}」の数量は、1〜{$limit}の整数で入力してください。"];
    }

    $cart[$productId] = $qty;
    cart_save($cart);
    return ['ok' => true, 'message' => "「{$product['name']}」の数量を{$qty}点に変更しました。"];
}

/** カートから削除する */
function cart_remove(int $productId): array
{
    $cart = cart_get();
    if (!isset($cart[$productId])) {
        return ['ok' => false, 'message' => 'カートに入っていない商品です。'];
    }
    unset($cart[$productId]);
    cart_save($cart);
    return ['ok' => true, 'message' => '商品をカートから削除しました。'];
}

/**
 * 表示用の明細を DB の値で作る。
 * カートに入れたあとで在庫が減っていたら、数量を在庫数まで減らしてお知らせを出す(在庫0なら外す)。
 * 戻り値: ['lines' => 明細の配列, 'total' => 合計金額, 'notices' => お知らせの配列]
 */
function cart_lines(): array
{
    $cart = cart_get();
    if ($cart === []) {
        return ['lines' => [], 'total' => 0, 'notices' => []];
    }

    // 商品IDの数だけ ? を並べる(例: 3件なら "?,?,?")。値は execute() で別に渡す
    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id, name, price, stock, image_file FROM products WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $products = [];
    foreach ($stmt->fetchAll() as $row) {
        $products[(int) $row['id']] = $row;
    }

    $lines = [];
    $total = 0;
    $notices = [];
    foreach ($cart as $id => $qty) {
        $id = (int) $id;
        $qty = (int) $qty;
        $product = $products[$id] ?? null;

        if ($product === null) {
            unset($cart[$id]);
            $notices[] = '取り扱いがなくなった商品を、カートから外しました。';
            continue;
        }
        $limit = cart_limit($product);
        if ($limit < 1) {
            unset($cart[$id]);
            $notices[] = "「{$product['name']}」は売り切れになったため、カートから外しました。";
            continue;
        }
        if ($qty > $limit) {
            $qty = $limit;
            $cart[$id] = $qty;
            $notices[] = "「{$product['name']}」は在庫が変わったため、数量を{$qty}点に変更しました。";
        }

        $subtotal = (int) $product['price'] * $qty; // 価格は DB の値だけを使う
        $total += $subtotal;
        $lines[] = [
            'id'         => $id,
            'name'       => $product['name'],
            'price'      => (int) $product['price'],
            'image_file' => $product['image_file'],
            'quantity'   => $qty,
            'max'        => $limit,
            'subtotal'   => $subtotal,
        ];
    }

    cart_save($cart);
    return ['lines' => $lines, 'total' => $total, 'notices' => $notices];
}
