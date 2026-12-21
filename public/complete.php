<?php
// 注文完了
// 注文番号はセッションに残し、次の注文まで表示できる(再読み込みや二重送信の2回目でも同じ番号を見せるため)
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$orderId = $_SESSION['last_order_id'] ?? null;
if (!is_int($orderId)) {
    redirect('/');
}

// セッションにある注文IDだけを読む(ほかの人の注文は見られない)
$stmt = db()->prepare('SELECT id, customer_name, total_amount FROM orders WHERE id = :id');
$stmt->execute([':id' => $orderId]);
$order = $stmt->fetch();
if ($order === false) {
    unset($_SESSION['last_order_id']);
    redirect('/');
}

$pageTitle = 'ご注文ありがとうございました';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">ご注文ありがとうございました</h1>

<div class="complete">
  <p><?= h($order['customer_name']) ?> 様</p>
  <p class="order-number">注文番号 <span><?= h(format_order_number((int) $order['id'])) ?></span></p>
  <p>お支払い金額 <?= h(number_format((int) $order['total_amount'])) ?>円(税込)</p>
  <p class="note">これは模擬注文です。実際の決済や発送は行われません。</p>
</div>

<p class="back-link"><a href="/">トップへ戻る</a></p>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
