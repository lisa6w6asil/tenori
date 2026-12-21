<?php
// 商品一覧
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// 公開デモでは、古い注文を取り消して在庫を戻してから表示する(design.md 10章)
if (demo_mode()) {
    demo_cancel_old_orders(demo_order_ttl_hours());
}

// 登録されている商品はすべて販売中とみなす(design.md 0章)
$stmt = db()->prepare('SELECT id, name, price, stock, image_file FROM products ORDER BY id');
$stmt->execute();
$products = $stmt->fetchAll();

$pageTitle = '商品一覧';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">商品一覧</h1>

<?php if ($products === []): ?>
  <p class="empty">ただいま販売中の商品はありません。</p>
<?php else: ?>
  <ul class="product-list">
  <?php foreach ($products as $p): ?>
    <?php $soldOut = (int) $p['stock'] === 0; ?>
    <li class="product<?= $soldOut ? ' is-sold-out' : '' ?>">
      <div class="product-image">
        <img src="/images/products/<?= h($p['image_file']) ?>" alt="<?= h($p['name']) ?>"
             width="800" height="800" loading="lazy">
        <?php if ($soldOut): ?>
          <span class="badge">売り切れ</span>
        <?php endif; ?>
      </div>
      <h2 class="product-name"><?= h($p['name']) ?></h2>
      <p class="product-price"><?= h(number_format((int) $p['price'])) ?>円<span class="tax">(税込)</span></p>
      <?php if (!$soldOut): ?>
        <p class="product-stock">在庫 <?= h($p['stock']) ?>点</p>
        <form method="post" action="/cart.php" class="add-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= h($p['id']) ?>">
          <button type="submit" class="button">カートに入れる</button>
        </form>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
