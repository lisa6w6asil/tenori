<?php
// 共通の頭の部分。読み込む前に $pageTitle(ページ名)を用意しておく。
declare(strict_types=1);
/** @var string $pageTitle */
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?> | tenori</title>
<link rel="stylesheet" href="/css/style.css">
</head>
<body>
<header class="site-header">
  <div class="container site-header-inner">
    <a class="logo" href="/">tenori</a>
    <p class="tagline">手づくり雑貨のお店</p>
    <nav class="site-nav"><a href="/cart.php">カート</a></nav>
  </div>
</header>
<?php if (demo_mode()): ?>
<p class="demo-banner container">デモサイトです。注文は<?= h(demo_order_ttl_hours()) ?>時間後に取り消され、在庫が戻ります。お名前は架空のものを入れてください。</p>
<?php endif; ?>
<main class="container">
