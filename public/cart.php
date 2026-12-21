<?php
// カート(表示+入れる・数量変更・削除の POST 処理)
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// --- POST: 状態を変える操作。最後に必ず GET の cart.php へリダイレクトする(PRG パターン) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(); // トークンが違えばここで 400 になり、下には進まない

    $productId = validate_int($_POST['product_id'] ?? null, 1, DB_INT_MAX);
    if ($productId === null) {
        flash_add('error', '商品の指定が正しくありません。');
        redirect('/cart.php');
    }

    $result = match ($_POST['action'] ?? '') {
        'add'    => cart_add($productId),
        'update' => cart_update($productId, $_POST['quantity'] ?? null),
        'remove' => cart_remove($productId),
        default  => ['ok' => false, 'message' => '操作が正しくありません。'],
    };
    flash_add($result['ok'] ? 'info' : 'error', $result['message']);
    redirect('/cart.php');
}

// --- GET: 表示 ---
$messages = flash_take();
$cart = cart_lines();

$pageTitle = 'カート';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">カート</h1>

<?php foreach ($messages as $m): ?>
  <p class="message message-<?= $m['type'] === 'error' ? 'error' : 'info' ?>"><?= h($m['message']) ?></p>
<?php endforeach; ?>
<?php foreach ($cart['notices'] as $notice): ?>
  <p class="message message-info"><?= h($notice) ?></p>
<?php endforeach; ?>

<?php if ($cart['lines'] === []): ?>
  <p class="empty">カートに商品はありません。</p>
<?php else: ?>
  <ul class="cart-list">
  <?php foreach ($cart['lines'] as $line): ?>
    <li class="cart-item">
      <img class="cart-image" src="/images/products/<?= h($line['image_file']) ?>" alt="<?= h($line['name']) ?>"
           width="120" height="120">
      <div class="cart-body">
        <h2 class="product-name"><?= h($line['name']) ?></h2>
        <p class="cart-price"><?= h(number_format($line['price'])) ?>円<span class="tax">(税込)</span></p>

        <div class="cart-actions">
          <form method="post" action="/cart.php" class="qty-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="product_id" value="<?= h($line['id']) ?>">
            <label>数量
              <input type="number" name="quantity" value="<?= h($line['quantity']) ?>"
                     min="1" max="<?= h($line['max']) ?>" step="1" required>
            </label>
            <button type="submit" class="button button-sub">変更</button>
          </form>
          <form method="post" action="/cart.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="product_id" value="<?= h($line['id']) ?>">
            <button type="submit" class="button-link">削除</button>
          </form>
        </div>
      </div>
      <p class="cart-subtotal">小計 <?= h(number_format($line['subtotal'])) ?>円</p>
    </li>
  <?php endforeach; ?>
  </ul>

  <p class="cart-total">合計 <span class="cart-total-amount"><?= h(number_format($cart['total'])) ?>円</span><span class="tax">(税込)</span></p>
  <p class="cart-next"><a class="button" href="/checkout.php">注文手続きへ</a></p>
<?php endif; ?>

<p class="back-link"><a href="/">買い物を続ける</a></p>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
