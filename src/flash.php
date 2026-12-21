<?php
// フラッシュメッセージ: セッションに一時的に保存し、次の画面で1回だけ表示するメッセージ。
// POST → リダイレクト → GET(PRG パターン)で、処理結果を次の画面に伝えるために使う。
declare(strict_types=1);

/** $type は 'info'(お知らせ)か 'error'(エラー) */
function flash_add(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** 保存されているメッセージを取り出し、セッションから消す */
function flash_take(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($messages) ? $messages : [];
}
