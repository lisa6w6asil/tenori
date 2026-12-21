<?php
// データベース接続の確認(ターミナルから実行する)
// 使い方: php scripts/check_db.php
// パスワードは表示しない。
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit('ターミナルから実行してください');
}

// 入力を含まない固定の SQL でも、要件に合わせて prepare() + execute() で実行する
$stmt = db()->prepare(
    "SELECT current_user AS db_user,
            current_database() AS db_name,
            pg_encoding_to_char(encoding) AS encoding,
            current_setting('server_version') AS version,
            current_setting('TimeZone') AS timezone
       FROM pg_database
      WHERE datname = current_database()"
);
$stmt->execute();
$info = $stmt->fetch();

$stmt = db()->prepare(
    "SELECT tablename, tableowner FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"
);
$stmt->execute();
$tables = $stmt->fetchAll();

echo "接続OK\n";
echo "ユーザー      : {$info['db_user']}\n";
echo "データベース  : {$info['db_name']}\n";
echo "文字コード    : {$info['encoding']}\n";
echo "PostgreSQL    : {$info['version']}\n";
echo "タイムゾーン  : {$info['timezone']}\n";
echo 'テーブル(' . count($tables) . "個):\n";
foreach ($tables as $t) {
    echo "  {$t['tablename']} (所有者: {$t['tableowner']})\n";
}
