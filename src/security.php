<?php
// セキュリティ関係の共通関数(CSRF トークンは使う段階で追加する)
declare(strict_types=1);

/**
 * HTML に出す値をエスケープする(XSS 対策)。画面に出す値は必ずこれを通す。
 * ENT_QUOTES: ダブルクォートとシングルクォートの両方を変換する
 */
function h(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
