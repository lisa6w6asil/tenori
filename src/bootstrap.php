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
        fwrite(STDERR, "エラーが発生しました。詳細はログ(" . ini_get('error_log') . ")を見てください。\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><title>エラー</title></head>'
        . '<body><p>エラーが発生しました。</p></body></html>';
});

// --- 設定 ---
// 必ず要るキー
const CONFIG_REQUIRED_KEYS = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'SESSION_COOKIE_SECURE'];
// なくてもよいキー(ないときは今までと同じ動き。ステップ11で追加)
const CONFIG_OPTIONAL_KEYS = ['DB_SSLMODE', 'DB_SSLROOTCERT', 'LOG_DESTINATION', 'DEMO_MODE', 'DEMO_ORDER_TTL_HOURS'];

/**
 * .env 形式のファイルを読み込む。
 * INI_SCANNER_RAW: クォートの中身をそのまま値にする(${...} の置き換えや \ の特別扱いをしない)
 */
function load_env(string $path): array
{
    if (!is_readable($path)) {
        throw new RuntimeException('設定ファイルが読めません: ' . $path);
    }
    // @ で PHP 自身の警告を止める。書式エラーの警告文には .env の中身の一部
    // (パスワードかもしれない)が含まれることがあり、それをログに残さないため。
    $env = @parse_ini_file($path, false, INI_SCANNER_RAW);
    if ($env === false) {
        throw new RuntimeException('設定ファイルの書式が正しくありません(値はダブルクォートで囲む): ' . $path);
    }
    foreach (CONFIG_REQUIRED_KEYS as $key) {
        if (!array_key_exists($key, $env)) {
            throw new RuntimeException('設定ファイルに ' . $key . ' がありません: ' . $path);
        }
    }
    return $env;
}

/**
 * 環境変数から設定を読む(公開デモのコンテナ用)。
 * 決まったキーだけを読む(関係のない環境変数まで取り込まないため)。
 */
function load_env_from_environment(): array
{
    $env = [];
    foreach (CONFIG_REQUIRED_KEYS as $key) {
        $value = getenv($key);
        if ($value === false) {
            throw new RuntimeException('.env がなく、環境変数 ' . $key . ' もありません');
        }
        $env[$key] = $value;
    }
    foreach (CONFIG_OPTIONAL_KEYS as $key) {
        $value = getenv($key);
        if ($value !== false) {
            $env[$key] = $value;
        }
    }
    return $env;
}

/**
 * 設定を読む。どこから読むかは、次の順で1つだけ決める(混ぜない)。
 *   1. 環境変数 ENV_FILE があれば、そのファイル(例: ENV_FILE=.env.neon。手元から Neon に管理者を作るとき)
 *   2. .env があれば .env(今までどおり)
 *   3. どちらもなければ環境変数(公開デモのコンテナ)
 */
function load_config(): array
{
    $file = getenv('ENV_FILE');
    if (is_string($file) && $file !== '') {
        return load_env(str_starts_with($file, '/') ? $file : APP_ROOT . '/' . $file);
    }
    if (is_file(APP_ROOT . '/.env')) {
        return load_env(APP_ROOT . '/.env');
    }
    return load_env_from_environment();
}

/** 設定の値を1つ取り出す。初めて呼ばれたときに1回だけ設定を読む */
function config(): array
{
    static $config = null;
    if ($config === null) {
        $config = load_config();
    }
    return $config;
}

/** 必ずあるはずの設定の値 */
function env(string $key): string
{
    $config = config();
    if (!array_key_exists($key, $config)) {
        throw new RuntimeException('設定に ' . $key . ' がありません');
    }
    return (string) $config[$key];
}

/** なくてもよい設定の値(ないときは $default) */
function env_optional(string $key, string $default): string
{
    $config = config();
    return array_key_exists($key, $config) ? (string) $config[$key] : $default;
}

// ログの書き先: "file"(既定。logs/app.log)か "stderr"(コンテナのログ。Render の画面で見られる)
$logDestination = env_optional('LOG_DESTINATION', 'file');
if ($logDestination === 'stderr') {
    ini_set('error_log', '/dev/stderr');
} elseif ($logDestination !== 'file') {
    throw new RuntimeException('LOG_DESTINATION は file か stderr にしてください');
}
unset($logDestination);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/order.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/demo.php';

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
