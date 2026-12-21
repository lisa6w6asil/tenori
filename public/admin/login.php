<?php
// 管理者ログイン
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

header('Cache-Control: no-store');

if (is_admin_logged_in()) {
    redirect('/admin/');
}

// ID違い・パスワード違い・ロック中のどれでも、この同じ文言を出す
const LOGIN_FAILED_MESSAGE = 'ログインIDまたはパスワードが違うか、一時的にログインできません。';

$error = null;
$oldLoginId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $startedAt = hrtime(true); // 失敗したときの応答時間をそろえるため、開始時刻を控える

    $loginId = $_POST['login_id'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!is_string($loginId) || !is_string($password)
        || $loginId === '' || $password === ''
        || !mb_check_encoding($loginId, 'UTF-8')
        || mb_strlen($loginId) > 50 || strlen($password) > 1024) {
        $error = LOGIN_FAILED_MESSAGE;
    } elseif (admin_login($loginId, $password)) {
        redirect('/admin/');
    } else {
        $error = LOGIN_FAILED_MESSAGE;
    }
    // ここに来るのは失敗したときだけ(成功なら上で移動している)。理由にかかわらず同じ時間まで待つ
    wait_login_failure_time($startedAt);
    $oldLoginId = is_string($loginId) && mb_check_encoding($loginId, 'UTF-8') ? $loginId : '';
}

$loggedOut = isset($_GET['logged_out']);

$pageTitle = '管理者ログイン';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">管理者ログイン</h1>

<?php if ($loggedOut): ?>
  <p class="message message-info">ログアウトしました。</p>
<?php endif; ?>
<?php if ($error !== null): ?>
  <p class="message message-error"><?= h($error) ?></p>
<?php endif; ?>

<form method="post" action="/admin/login.php" class="checkout-form login-form">
  <?= csrf_field() ?>
  <label class="field">
    <span class="field-label">ログインID</span>
    <input type="text" name="login_id" value="<?= h($oldLoginId) ?>" maxlength="50" required autocomplete="username">
  </label>
  <label class="field">
    <span class="field-label">パスワード</span>
    <input type="password" name="password" required autocomplete="current-password">
  </label>
  <button type="submit" class="button">ログイン</button>
</form>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
