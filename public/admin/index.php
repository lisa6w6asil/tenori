<?php
// 管理画面(ステップ8では仮のページ。商品登録と在庫変更はステップ9で作る)
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$adminId = require_admin(); // 未ログインならここでログイン画面へ移動する

$stmt = db()->prepare('SELECT login_id FROM admins WHERE id = :id');
$stmt->execute([':id' => $adminId]);
$loginId = (string) $stmt->fetchColumn();

$pageTitle = '管理画面';
require APP_ROOT . '/src/templates/header.php';
?>
<h1 class="page-title">管理画面</h1>

<p>ログイン中: <?= h($loginId) ?></p>
<p class="note">商品登録と在庫数の変更は、ステップ9で作ります。</p>

<form method="post" action="/admin/logout.php">
  <?= csrf_field() ?>
  <button type="submit" class="button button-sub">ログアウト</button>
</form>

<?php require APP_ROOT . '/src/templates/footer.php'; ?>
