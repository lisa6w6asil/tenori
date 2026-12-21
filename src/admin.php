<?php
// 管理画面の処理: 商品の登録、在庫数の変更、画像の一覧
declare(strict_types=1);

const PRODUCT_NAME_MAX = 100;
const PRODUCT_PRICE_MIN = 1;
const PRODUCT_PRICE_MAX = 1000000;
const PRODUCT_STOCK_MIN = 0;
const PRODUCT_STOCK_MAX = 9999;

// 画像ファイル名の規則(design.md 4章)。SVG は第1弾の仮画像だけ。本物の写真に替えるとき、
// またはアップロード機能を作るときは、ここから svg を外す
const PRODUCT_IMAGE_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*\.(jpg|png|svg)\z/';

function product_image_dir(): string
{
    return APP_ROOT . '/public/images/products';
}

/** 選べる画像ファイル名の一覧(規則に合い、実在するファイルだけ) */
function product_image_files(): array
{
    $files = [];
    foreach (scandir(product_image_dir()) ?: [] as $file) {
        if (preg_match(PRODUCT_IMAGE_PATTERN, $file) && is_file(product_image_dir() . '/' . $file)) {
            $files[] = $file;
        }
    }
    sort($files);
    return $files;
}

/** 管理画面用の商品一覧 */
function admin_products(): array
{
    $stmt = db()->prepare('SELECT id, name, price, stock, image_file FROM products ORDER BY id');
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * 商品登録の入力を検証する。
 * 戻り値: ['values' => 検証済みの値, 'old' => 画面に戻す入力値(文字列), 'errors' => エラー文の配列]
 */
function validate_product_input(array $input): array
{
    $errors = [];
    $old = [];
    foreach (['name', 'price', 'stock', 'image_file'] as $key) {
        $old[$key] = is_string($input[$key] ?? null) && mb_check_encoding($input[$key], 'UTF-8') ? $input[$key] : '';
    }

    $name = validate_text($input['name'] ?? null, PRODUCT_NAME_MAX, '商品名');
    if ($name['error'] !== null) {
        $errors[] = $name['error'];
    }

    $price = validate_int($input['price'] ?? null, PRODUCT_PRICE_MIN, PRODUCT_PRICE_MAX);
    if ($price === null) {
        $errors[] = '価格は' . number_format(PRODUCT_PRICE_MIN) . '〜' . number_format(PRODUCT_PRICE_MAX) . 'の整数で入力してください。';
    }

    $stock = validate_int($input['stock'] ?? null, PRODUCT_STOCK_MIN, PRODUCT_STOCK_MAX);
    if ($stock === null) {
        $errors[] = '在庫数は' . PRODUCT_STOCK_MIN . '〜' . number_format(PRODUCT_STOCK_MAX) . 'の整数で入力してください。';
    }

    // 一覧にあるファイル名と完全に一致するものだけ受け付ける(../ などで別の場所を指定させない)
    $image = $input['image_file'] ?? null;
    if (!is_string($image) || !in_array($image, product_image_files(), true)) {
        $errors[] = '画像は一覧から選んでください。';
    }

    return [
        'values' => ['name' => $name['value'], 'price' => $price, 'stock' => $stock, 'image_file' => $image],
        'old'    => $old,
        'errors' => $errors,
    ];
}

/** 商品を登録し、新しい商品IDを返す */
function create_product(array $values): int
{
    $stmt = db()->prepare(
        'INSERT INTO products (name, price, stock, image_file)
         VALUES (:name, :price, :stock, :image_file)
         RETURNING id'
    );
    $stmt->execute([
        ':name'       => $values['name'],
        ':price'      => $values['price'],
        ':stock'      => $values['stock'],
        ':image_file' => $values['image_file'],
    ]);
    return (int) $stmt->fetchColumn();
}

/**
 * 在庫数を変更する(楽観的ロック)。
 * 画面に表示した在庫数($shownStock)と DB の値が同じときだけ更新する。
 * 違えば、その間にお客さんの注文などで在庫が変わっているので、更新せずに知らせる。
 */
function update_product_stock(int $productId, int $shownStock, int $newStock): array
{
    $stmt = db()->prepare(
        'UPDATE products SET stock = :new_stock
          WHERE id = :id AND stock = :shown_stock
      RETURNING name'
    );
    $stmt->execute([':new_stock' => $newStock, ':id' => $productId, ':shown_stock' => $shownStock]);
    $name = $stmt->fetchColumn();

    if ($name === false) {
        $product = find_product($productId);
        if ($product === null) {
            return ['ok' => false, 'message' => '指定された商品が見つかりません。'];
        }
        return ['ok' => false, 'message' => "「{$product['name']}」の在庫数がほかの操作で変わりました(現在 {$product['stock']} 点)。確認してからもう一度変更してください。"];
    }
    return ['ok' => true, 'message' => "「{$name}」の在庫数を{$newStock}点に変更しました。"];
}
