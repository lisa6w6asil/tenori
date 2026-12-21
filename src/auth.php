<?php
// 管理者の認証: ログイン、ロック、ログインの必須確認、ログアウト
declare(strict_types=1);

const LOGIN_MAX_FAILURES = 5;   // この回数続けて失敗したらロックする
const LOGIN_LOCK_MINUTES = 15;  // ロックする時間(分)

// 存在しないログインIDのときに password_verify() で比べるためのダミーのハッシュ(中身はランダムな文字列)。
// IDが無いときだけ応答が速いと、時間差から「このIDは存在する」と推測されるため、同じ重さの処理をする。
// 毎回 password_hash() で作ると、そのぶん遅くなって逆に差が出るので、作っておいた値を使う。
const DUMMY_PASSWORD_HASH = '$2y$10$xmq0lm2JAKepi3/yY5EqqOGcplym.3Sxt.M7Ho.85NEE2d6rC1WM6';

// ログインに失敗したときは、処理を始めてからこの秒数がたつまで待ってから応答する。
// 失敗の理由(IDが無い / パスワード違いで失敗回数を DB に書き込む など)によって処理時間が違うと、
// 時間差から「このIDは存在する」と推測されるため、応答時間をそろえる(ステップ8のテスト10で約28msの差を確認)。
// 総当たり攻撃を遅くする効果もある。
const LOGIN_FAILURE_MIN_SECONDS = 0.5;

/** $startedAtNs(hrtime(true) の値)から LOGIN_FAILURE_MIN_SECONDS たつまで待つ */
function wait_login_failure_time(int $startedAtNs): void
{
    $remainingNs = (int) (LOGIN_FAILURE_MIN_SECONDS * 1_000_000_000) - (hrtime(true) - $startedAtNs);
    if ($remainingNs > 0) {
        usleep(intdiv($remainingNs, 1000));
    }
}

/** ログに書く値を1行の文字列にする(改行入りのIDでログの行を偽造されないように) */
function log_value(string $value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

/**
 * ログインを試す。成功したら true。
 * 失敗の理由(ID違い・パスワード違い・ロック中)は呼び出し元に返さない(画面で区別しないため)。
 */
function admin_login(string $loginId, string $password): bool
{
    // ロック中かどうかは DB の時刻(now())で判定する(PHP と DB の時計のずれの影響を受けないため)
    $stmt = db()->prepare(
        'SELECT id, password_hash,
                CASE WHEN locked_until IS NOT NULL AND locked_until > now() THEN 1 ELSE 0 END AS locked
           FROM admins
          WHERE login_id = :login_id'
    );
    $stmt->execute([':login_id' => $loginId]);
    $admin = $stmt->fetch();

    if ($admin === false) {
        password_verify($password, DUMMY_PASSWORD_HASH); // 結果は使わない。時間をそろえるためだけに実行
        error_log('ログイン失敗(存在しないID): ' . log_value($loginId));
        return false;
    }

    $passwordOk = password_verify($password, $admin['password_hash']);

    if ((int) $admin['locked'] === 1) {
        // ロック中は、パスワードが正しくても失敗。回数も数えない
        error_log('ログイン失敗(ロック中): ' . log_value($loginId));
        return false;
    }

    if (!$passwordOk) {
        // 失敗回数を1つ増やす。上限に達したら、ロック解除時刻を設定して回数を0に戻す。
        // SET の右側の failed_count は、更新前の値を指す
        $update = db()->prepare(
            'UPDATE admins
                SET failed_count = CASE WHEN failed_count + 1 >= :max1 THEN 0 ELSE failed_count + 1 END,
                    locked_until = CASE WHEN failed_count + 1 >= :max2
                                        THEN now() + make_interval(mins => CAST(:mins AS integer))
                                        ELSE locked_until END
              WHERE id = :id
          RETURNING failed_count, locked_until'
        );
        $update->execute([
            ':max1' => LOGIN_MAX_FAILURES,
            ':max2' => LOGIN_MAX_FAILURES,
            ':mins' => LOGIN_LOCK_MINUTES,
            ':id'   => $admin['id'],
        ]);
        $after = $update->fetch();
        $lockedNow = $after['locked_until'] !== null && (int) $after['failed_count'] === 0;
        error_log('ログイン失敗(パスワード違い): ' . log_value($loginId) . ($lockedNow ? ' → ロックしました' : ''));
        return false;
    }

    // 成功: 失敗回数とロックを解除する
    $reset = db()->prepare('UPDATE admins SET failed_count = 0, locked_until = NULL WHERE id = :id');
    $reset->execute([':id' => $admin['id']]);

    // ハッシュの方式が古くなっていたら(PHP の更新で既定の方式が変わったときなど)作り直す
    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        $rehash = db()->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
        $rehash->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $admin['id']]);
    }

    // セッションIDを作り直す(ログイン前のIDを知っている攻撃者に、ログイン後のセッションを使わせないため)
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']); // CSRF トークンも作り直す(次に csrf_token() を呼んだときに新しく作られる)
    $_SESSION['admin_id'] = (int) $admin['id'];
    error_log('ログイン成功: ' . log_value($loginId));
    return true;
}

function is_admin_logged_in(): bool
{
    return is_int($_SESSION['admin_id'] ?? null);
}

/**
 * 管理画面の先頭で呼ぶ。ログインしていなければログイン画面へ移動させる。
 * 戻り値: ログイン中の管理者ID
 */
function require_admin(): int
{
    // ログアウト後に「戻る」で管理画面が表示されないよう、ブラウザに保存させない
    header('Cache-Control: no-store');
    if (!is_admin_logged_in()) {
        redirect('/admin/login.php');
    }
    return $_SESSION['admin_id'];
}

/** ログアウト: セッションを丸ごと破棄する(同じブラウザのカートも消える) */
function admin_logout(): void
{
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600, // 過去の日時にして、ブラウザに Cookie を消させる
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ]);
    session_destroy();
}
