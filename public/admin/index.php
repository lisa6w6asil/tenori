<?php
// 管理画面(商品の一覧と在庫数の変更、商品の登録)
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$adminId = require_admin(); // 未ログインならここでログイン画面へ移動する(POST でも何も変更しない)

$createErrors = [];
$old = ['name' => '', 'price' => '', 'stock' => '', 'image_file' => ''];

// --- POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $input = validate_product_input($_POST);
        if ($input['errors'] === []) {
            $newId = create_product($input['values']);
            flash_add('info', "「{$input['values']['name']}」を登録しました(商品ID {$newId})。");
            redirect('/admin/');
        }
        // 入力エラー: リダイレクトせず、入力した値を残したまま下で表示する
        $createErrors = $input['errors'];
        $old = $input['old'];
    } elseif ($action === 'update_stock') {
        $productId = validate_int($_POST['product_id'] ?? null, 1, DB_INT_MAX);
        $shownStock = validate_int($_POST['shown_stock'] ?? null, PRODUCT_STOCK_MIN, PRODUCT_STOCK_MAX);
        $newStock = validate_int($_POST['stock'] ?? null, PRODUCT_STOCK_MIN, PRODUCT_STOCK_MAX);

        if ($productId === null || $shownStock === null) {
            flash_add('error', '商品の指定が正しくありません。');
        } elseif ($newStock === null) {
            flash_add('error', '在庫数は' . PRODUCT_STOCK_MIN . '〜' . number_format(PRODUCT_STOCK_MAX) . 'の整数で入力してください。');
        } else {
            $result = update_product_stock($productId, $shownStock, $newStock);
            flash_add($result['ok'] ? 'info' : 'error', $result['message']);
        }
        redirect('/admin/');
    } else {
        flash_add('error', '操作が正しくありません。');
        redirect('/admin/');
    }
}

// --- 表示 ---
$stmt = db()->prepare('SELECT login_id FROM admins WHERE id = :id');
$stmt->execute([':id' => $adminId]);
$loginId = (string) $stmt->fetchColumn();

$products = admin_products();
$imageFiles = product_image_files();
$messages = flash_take();

$pageTitle = '管理画面';
require APP_ROOT . '/src/templates/header.php';
?>
<div class="admin-bar">
  <h1 class="page-title">管理画面</h1>
  <div class="admin-user">
    <span>ログイン中: <?= h($loginId) ?></span>
    <form method="post" action="/admin/logout.php">
      <?= csrf_field() ?>
      <button type="submit" class="button button-sub">ログアウト</button>
    </form>
  </div>
</div>

<?php foreach ($messages as $m): ?>
  <p class="message message-<?= $m['type'] === 'error' ? 'error' : 'info' ?>"><?= h($m['message']) ?></p>
<?php endforeach; ?>

<h2 class="section-title">商品の一覧と在庫数の変更</h2>
<div class="table-wrap">
<table class="admin-table">
  <thead>
    <tr><th>ID</th><th>画像</th><th>商品名</th><th>価格(税込)</th><th>在庫数</th><th>在庫数の変更</th></tr>
  </thead>
  <tbody>
  <?php foreach ($products as $p): ?>
    <tr>
      <td><?= h($p['id']) ?></td>
      <td><img src="/images/products/<?= h($p['image_file']) ?>" alt="" width="56" height="56"></td>
      <td><?= h($p['name']) ?></td>
      <td class="num"><?= h(number_format((int) $p['price'])) ?>円</td>
      <td class="num"><?= h($p['stock']) ?></td>
      <td>
        <form method="post" action="/admin/" class="qty-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_stock">
          <input type="hidden" name="product_id" value="<?= h($p['id']) ?>">
          <input type="hidden" name="shown_stock" value="<?= h($p['stock']) ?>">
          <input type="number" name="stock" value="<?= h($p['stock']) ?>"
                 min="<?= h(PRODUCT_STOCK_MIN) ?>" max="<?= h(PRODUCT_STOCK_MAX) ?>" step="1" required
                 aria-label="<?= h($p['name']) ?>の在庫数">
          <button type="submit" class="button button-sub">変更</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<h2 class="section-title">商品の登録</h2>
<?php foreach ($createErrors as $error): ?>
  <p class="message message-error"><?= h($error) ?></p>
<?php endforeach; ?>

<form method="post" action="/admin/" class="checkout-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <label class="field">
    <span class="field-label">商品名(<?= h(PRODUCT_NAME_MAX) ?>文字以内)</span>
    <input type="text" name="name" value="<?= h($old['name']) ?>" maxlength="<?= h(PRODUCT_NAME_MAX) ?>" required>
  </label>
  <label class="field">
    <span class="field-label">価格(税込、<?= h(number_format(PRODUCT_PRICE_MIN)) ?>〜<?= h(number_format(PRODUCT_PRICE_MAX)) ?>円)</span>
    <input type="number" name="price" value="<?= h($old['price']) ?>"
           min="<?= h(PRODUCT_PRICE_MIN) ?>" max="<?= h(PRODUCT_PRICE_MAX) ?>" step="1" required>
  </label>
  <label class="field">
    <span class="field-label">在庫数(<?= h(PRODUCT_STOCK_MIN) ?>〜<?= h(number_format(PRODUCT_STOCK_MAX)) ?>)</span>
    <input type="number" name="stock" value="<?= h($old['stock']) ?>"
           min="<?= h(PRODUCT_STOCK_MIN) ?>" max="<?= h(PRODUCT_STOCK_MAX) ?>" step="1" required>
  </label>
  <label class="field">
    <span class="field-label">画像(用意済みの画像から選ぶ)</span>
    <select name="image_file" required>
      <option value="">選んでください</option>
      <?php foreach ($imageFiles as $file): ?>
        <option value="<?= h($file) ?>"<?= $old['image_file'] === $file ? ' selected' : '' ?>><?= h($file) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit" class="button">登録する</button>
</form>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
