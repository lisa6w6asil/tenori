<?php
// セキュリティ関係の共通関数
declare(strict_types=1);

/**
 * HTML に出す値をエスケープする(XSS 対策)。画面に出す値は必ずこれを通す。
 * ENT_QUOTES: ダブルクォートとシングルクォートの両方を変換する
 */
function h(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * CSRF トークンを返す。セッションにまだなければ作って保存する。
 * トークンはセッションごとに1つ(ブラウザの「戻る」でフォームが使えなくならないように)。
 */
function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // 推測できない64文字の16進数
    }
    return $_SESSION['csrf_token'];
}

/** フォームに入れる隠し項目の HTML */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/**
 * POST で届いたトークンがセッションのものと一致するか確かめる。
 * 一致しなければ 400 を返して処理を止める(状態を変える処理の前に必ず呼ぶ)。
 */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    // hash_equals: 比べる時間が中身によって変わらない比較(時間差からトークンを推測されないため)
    if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
        error_log('CSRF トークンが一致しません: ' . ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(400);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><title>エラー</title></head>'
            . '<body><p>正しくない操作です。ページを開き直してから、もう一度お試しください。</p></body></html>';
        exit;
    }
}

/**
 * 別のページへ移動させて処理を終える。
 * 303 See Other: POST のあと、移動先を GET で開かせる(PRG パターン)
 */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}
