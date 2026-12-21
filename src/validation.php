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
