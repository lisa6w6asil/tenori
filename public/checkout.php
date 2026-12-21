<?php
// 注文確認(GET: 内容の確認と購入者名の入力 / POST: 注文の確定)
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$errors = [];
$oldName = '';

// --- POST: 注文の確定 ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // 1. 注文トークンの照合(二重送信の防止)
    $sentToken = $_POST['order_token'] ?? '';
    $expectedToken = $_SESSION['order_token'] ?? null;
    if (!is_string($sentToken) || !is_string($expectedToken) || !hash_equals($expectedToken, $sentToken)) {
        if ($expectedToken === null && isset($_SESSION['last_order_id'])) {
            // トークンがすでに消えている = 直前に確定した注文の2回目の送信。同じ完了画面を見せる
            redirect('/complete.php');
        }
        flash_add('error', '注文内容をもう一度ご確認ください。');
        redirect('/checkout.php');
    }

    $cart = cart_get();
    if ($cart === []) {
        flash_add('error', 'カートに商品がありません。');
        redirect('/cart.php');
    }

    // 2. 購入者名の検証(エラーなら入力を残したまま、この下で確認画面を表示し直す)
    $name = validate_customer_name($_POST['customer_name'] ?? null);
    if ($name['error'] !== null) {
        $errors[] = $name['error'];
        $oldName = $name['value'];
    } else {
        // 3. 確認画面を表示したときから、カートの中身が変わっていないか
        $snapshot = $_SESSION['checkout_snapshot'] ?? null;
        if (!is_array($snapshot) || ($snapshot['cart'] ?? null) !== $cart) {
            $_SESSION['checkout_old_name'] = $name['value'];
            flash_add('error', 'カートの内容が変わりました。内容をご確認のうえ、もう一度確定してください。');
            redirect('/checkout.php');
        }

        // 4. 在庫の減算と注文の記録(1つのトランザクション)
        $result = place_order($cart, $name['value'], (int) $snapshot['total']);
        if (!$result['ok']) {
            $_SESSION['checkout_old_name'] = $name['value'];
            flash_add('error', $result['message']);
            redirect('/checkout.php');
        }

        // 5. 成功: カートと注文トークンを消し、注文番号を残して完了画面へ
        unset($_SESSION['cart'], $_SESSION['order_token'], $_SESSION['checkout_snapshot']);
        $_SESSION['last_order_id'] = $result['order_id'];
        redirect('/complete.php');
    }
}

// --- 表示(GET、または POST で名前にエラーがあったとき) ---
$cartData = cart_lines(); // 在庫が減っていれば、ここで数量が調整される
if ($cartData['lines'] === []) {
    foreach ($cartData['notices'] as $notice) {
        flash_add('info', $notice);
    }
    flash_add('error', 'カートに商品がありません。');
    redirect('/cart.php');
}

// 確認画面に表示した内容を控えておく(確定時に、カートや価格が変わっていないか比べるため)
$_SESSION['checkout_snapshot'] = ['cart' => cart_get(), 'total' => $cartData['total']];

if ($oldName === '' && isset($_SESSION['checkout_old_name']) && is_string($_SESSION['checkout_old_name'])) {
    $oldName = $_SESSION['checkout_old_name'];
}
unset($_SESSION['checkout_old_name']);

$messages = flash_take();

$pageTitle = 'ご注文内容の確認';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">ご注文内容の確認</h1>

<?php foreach ($messages as $m): ?>
  <p class="message message-<?= $m['type'] === 'error' ? 'error' : 'info' ?>"><?= h($m['message']) ?></p>
<?php endforeach; ?>
<?php foreach ($cartData['notices'] as $notice): ?>
  <p class="message message-info"><?= h($notice) ?></p>
<?php endforeach; ?>
<?php foreach ($errors as $error): ?>
  <p class="message message-error"><?= h($error) ?></p>
<?php endforeach; ?>

<ul class="cart-list">
<?php foreach ($cartData['lines'] as $line): ?>
  <li class="cart-item">
    <img class="cart-image" src="/images/products/<?= h($line['image_file']) ?>" alt="<?= h($line['name']) ?>"
         width="120" height="120">
    <div class="cart-body">
      <h2 class="product-name"><?= h($line['name']) ?></h2>
      <p class="cart-price"><?= h(number_format($line['price'])) ?>円 × <?= h($line['quantity']) ?>点</p>
    </div>
    <p class="cart-subtotal">小計 <?= h(number_format($line['subtotal'])) ?>円</p>
  </li>
<?php endforeach; ?>
</ul>
<p class="cart-total">合計 <span class="cart-total-amount"><?= h(number_format($cartData['total'])) ?>円</span><span class="tax">(税込)</span></p>

<form method="post" action="/checkout.php" class="checkout-form">
  <?= csrf_field() ?>
  <input type="hidden" name="order_token" value="<?= h(order_token()) ?>">
  <label class="field">
    <span class="field-label">お名前(架空のお名前を入力してください。本名は入れないでください)</span>
    <input type="text" name="customer_name" value="<?= h($oldName) ?>"
           maxlength="<?= h(CUSTOMER_NAME_MAX) ?>" required autocomplete="off">
  </label>
  <p class="note">これは模擬注文です。実際の決済や発送は行われません。</p>
  <button type="submit" class="button">注文を確定する</button>
</form>

<p class="back-link"><a href="/cart.php">カートに戻る</a></p>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
