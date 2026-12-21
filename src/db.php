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

        // SSL の設定(公開デモの Neon 用。ステップ11で追加)。指定がなければ今までどおり DSN に何も足さない
        // verify-full: 通信を暗号化し、証明書で接続先が本物か(ホスト名も)確かめる
        $sslMode = env_optional('DB_SSLMODE', '');
        if ($sslMode !== '') {
            if (!in_array($sslMode, ['disable', 'require', 'verify-ca', 'verify-full'], true)) {
                throw new RuntimeException('DB_SSLMODE の値が正しくありません');
            }
            $dsn .= ';sslmode=' . $sslMode;
        }
        // 証明書を確かめるための、信頼できる発行元の一覧(ファイルのパス)
        $sslRootCert = env_optional('DB_SSLROOTCERT', '');
        if ($sslRootCert !== '') {
            if (str_contains($sslRootCert, ';') || str_contains($sslRootCert, ' ')) {
                throw new RuntimeException('DB_SSLROOTCERT の値が正しくありません');
            }
            $dsn .= ';sslrootcert=' . $sslRootCert;
        }

        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // SQL のエラーで例外を投げる
            PDO::ATTR_EMULATE_PREPARES   => false,                  // 本物のプリペアドステートメントを使う
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // 結果を「列名 => 値」の配列で受け取る
        ]);
    }
    return $pdo;
}
