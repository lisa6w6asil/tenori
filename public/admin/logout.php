<?php
// ログアウト(POST だけ受け付ける)
// GET で受け付けると、他サイトに置かれたリンクや画像で勝手にログアウトさせられるため
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    header('Allow: POST');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><title>エラー</title></head>'
        . '<body><p>この操作は受け付けられません。</p></body></html>';
    exit;
}

verify_csrf();
admin_logout();
redirect('/admin/login.php?logged_out=1');
