<?php
// データベース接続
declare(strict_types=1);

/**
 * PDO の接続を返す。1回のリクエストの中では同じ接続を使い回す(static 変数)。
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', env('DB_HOST'), env('DB_PORT'), env('DB_NAME'));
        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // SQL のエラーで例外を投げる
            PDO::ATTR_EMULATE_PREPARES   => false,                  // 本物のプリペアドステートメントを使う
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // 結果を「列名 => 値」の配列で受け取る
        ]);
    }
    return $pdo;
}
