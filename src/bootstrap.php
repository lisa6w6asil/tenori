<?php
// 共通の初期処理。すべてのページとスクリプトの先頭で require する。
declare(strict_types=1);

// プロジェクトのルートフォルダ(/home/b/tenori)
define('APP_ROOT', dirname(__DIR__));

// --- エラーの扱い: 詳細は画面に出さず、logs/app.log に記録する ---
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/logs/app.log');

date_default_timezone_set('Asia/Tokyo');

// 応答ヘッダーから PHP のバージョン表示(X-Powered-By: PHP/8.3.6)を消す。
// 攻撃者に、使っているソフトとバージョンの手がかりを与えないため。
header_remove('X-Powered-By');

// 警告(Warning など)も例外に変えて、処理をそこで止める。
// 警告のまま処理が続くと、おかしな状態のまま DB を更新してしまうおそれがあるため。
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false; // @ で抑止された警告などは対象外
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// 想定外の例外: ログに詳細を書き、画面には決まった文言だけを出す
set_exception_handler(function (Throwable $e): void {
    error_log(sprintf('%s: %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "エラーが発生しました。詳細は logs/app.log を見てください。\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><title>エラー</title></head>'
        . '<body><p>エラーが発生しました。</p></body></html>';
});

/**
 * .env を読み込む。
 * INI_SCANNER_RAW: クォートの中身をそのまま値にする(${...} の置き換えや \ の特別扱いをしない)
 */
function load_env(string $path): array
{
    if (!is_readable($path)) {
        throw new RuntimeException('.env が読めません: ' . $path);
    }
    // @ で PHP 自身の警告を止める。書式エラーの警告文には .env の中身の一部
    // (パスワードかもしれない)が含まれることがあり、それをログに残さないため。
    $env = @parse_ini_file($path, false, INI_SCANNER_RAW);
    if ($env === false) {
        throw new RuntimeException('.env の書式が正しくありません(値はダブルクォートで囲む)');
    }
    $required = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'SESSION_COOKIE_SECURE'];
    foreach ($required as $key) {
        if (!array_key_exists($key, $env)) {
            throw new RuntimeException('.env に ' . $key . ' がありません');
        }
    }
    return $env;
}

/** .env の値を1つ取り出す。初めて呼ばれたときに1回だけ .env を読む */
function env(string $key): string
{
    static $env = null;
    if ($env === null) {
        $env = load_env(APP_ROOT . '/.env');
    }
    if (!array_key_exists($key, $env)) {
        throw new RuntimeException('.env に ' . $key . ' がありません');
    }
    return (string) $env[$key];
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/order.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin.php';

// --- セッション: Web からのアクセスのときだけ、安全な設定で開始する ---
if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');  // サーバーが発行していない ID を受け付けない(セッション固定攻撃の対策)
    ini_set('session.use_only_cookies', '1'); // セッション ID を URL に載せない
    session_name('TENORISESSID');             // 初期値の PHPSESSID だと PHP を使っていることが分かるため
    session_set_cookie_params([
        'lifetime' => 0,                                    // ブラウザを閉じたら消える
        'path'     => '/',
        'secure'   => env('SESSION_COOKIE_SECURE') === '1', // HTTPS のときだけ送る(開発中は http なので "0")
        'httponly' => true,                                 // JavaScript から読めない
        'samesite' => 'Lax',                                // 他サイトからの POST には Cookie を付けない
    ]);
    session_start();
}
