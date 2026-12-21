<?php
// 入力値の検証
declare(strict_types=1);

// PostgreSQL の integer 型の最大値。これより大きい ID を DB に渡すとエラーになるため、先に弾く
const DB_INT_MAX = 2147483647;

/**
 * 値が min〜max の整数なら int で返し、そうでなければ null を返す。
 * "abc"、"1.5"、"-1"、""、配列(product_id[]=1 のような送信)などは null になる。
 */
function validate_int(mixed $value, int $min, int $max): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $result = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]);
    return $result === false ? null : $result;
}

/**
 * 1行の文字列(名前など)を検証する。前後の空白(全角スペースも)は取り除く。
 * $label はエラー文に使う項目名(例: 'お名前'、'商品名')。
 * 戻り値: ['value' => 前後の空白を取った値, 'error' => エラー文(問題なければ null)]
 */
function validate_text(mixed $raw, int $max, string $label): array
{
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
        return ['value' => '', 'error' => "{$label}を正しく入力してください。"];
    }
    // \x{3000} は全角スペース(\s だけでは取れないため)
    $value = preg_replace('/\A[\s\x{3000}]+|[\s\x{3000}]+\z/u', '', $raw);

    if ($value === '') {
        return ['value' => '', 'error' => "{$label}を入力してください。"];
    }
    // \p{Cc}: 改行・タブなどの制御文字
    if (preg_match('/\p{Cc}/u', $value)) {
        return ['value' => $value, 'error' => "{$label}に改行などの特殊な文字は使えません。"];
    }
    if (mb_strlen($value) > $max) {
        return ['value' => $value, 'error' => "{$label}は{$max}文字以内で入力してください。"];
    }
    return ['value' => $value, 'error' => null];
}
