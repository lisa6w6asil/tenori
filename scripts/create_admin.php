<?php
// 管理者を作る(ターミナルから実行する)
// 使い方: php scripts/create_admin.php
// パスワードはコマンドの引数で渡さない。引数はシェルの履歴(~/.bash_history)や
// プロセス一覧(ps)に残るため、実行中に入力してもらう(入力した文字は画面に表示しない)。
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit('ターミナルから実行してください');
}

const PASSWORD_MIN_LENGTH = 12;
const PASSWORD_MAX_BYTES = 72; // bcrypt は先頭72バイトまでしか使わないため、それより長いと後ろが無視される

/** 1行入力してもらう。$hidden が true なら、入力した文字を画面に表示しない */
function prompt(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label);
    $useStty = $hidden && stream_isatty(STDIN);
    if ($useStty) {
        shell_exec('stty -echo'); // 入力した文字を画面に表示しない
    }
    $line = fgets(STDIN);
    if ($useStty) {
        shell_exec('stty echo');  // 元に戻す
        fwrite(STDOUT, "\n");
    }
    if ($line === false) {
        fwrite(STDERR, "入力がありませんでした。\n");
        exit(1);
    }
    return rtrim($line, "\r\n");
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$loginId = prompt('ログインID(英数字と _ の3〜50文字): ');
if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $loginId)) {
    fail('ログインIDは、英数字と _ の3〜50文字にしてください。');
}

$check = db()->prepare('SELECT 1 FROM admins WHERE login_id = :login_id');
$check->execute([':login_id' => $loginId]);
if ($check->fetchColumn() !== false) {
    fail("ログインID「{$loginId}」はすでにあります。");
}

$password = prompt('パスワード(' . PASSWORD_MIN_LENGTH . '文字以上): ', true);
if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < PASSWORD_MIN_LENGTH) {
    fail('パスワードは' . PASSWORD_MIN_LENGTH . '文字以上にしてください。');
}
if (strlen($password) > PASSWORD_MAX_BYTES) {
    fail('パスワードは' . PASSWORD_MAX_BYTES . 'バイト以内にしてください(半角なら72文字、全角なら24文字まで)。');
}
$confirm = prompt('パスワード(確認のためもう一度): ', true);
if (!hash_equals($password, $confirm)) {
    fail('2回入力したパスワードが一致しません。');
}

$insert = db()->prepare(
    'INSERT INTO admins (login_id, password_hash) VALUES (:login_id, :hash) RETURNING id'
);
$insert->execute([':login_id' => $loginId, ':hash' => password_hash($password, PASSWORD_DEFAULT)]);
$id = $insert->fetchColumn();

echo "管理者「{$loginId}」を作成しました(id={$id})。\n";
