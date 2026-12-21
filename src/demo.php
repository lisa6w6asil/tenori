<?php
// 公開デモ用の処理(ステップ11で追加)。DEMO_MODE=1 のときだけ使う。
// 見に来た人の注文で在庫がなくなったままにならないよう、古い注文を取り消して在庫を戻す。
declare(strict_types=1);

function demo_mode(): bool
{
    return env_optional('DEMO_MODE', '0') === '1';
}

/** 注文を取り消すまでの時間(時間単位、1〜720) */
function demo_order_ttl_hours(): int
{
    $hours = validate_int(env_optional('DEMO_ORDER_TTL_HOURS', '1'), 1, 720);
    if ($hours === null) {
        throw new RuntimeException('DEMO_ORDER_TTL_HOURS は1〜720の整数にしてください');
    }
    return $hours;
}

/**
 * $hours 時間より前の注文を取り消し、その数量を在庫に足し戻す。取り消した注文の件数を返す。
 *
 * 同時に呼ばれても二重に足し戻さない: 先に動いたほうが order_items の行を DELETE してロックするので、
 * 後から動いたほうは、待ったあとで行がもう消えていることに気づき、何も足さない(READ COMMITTED の動き)。
 */
function demo_cancel_old_orders(int $hours): int
{
    $pdo = db();

    // 古い注文がなければ、書き込みのトランザクションを始めない(商品一覧を開くたびに呼ばれるため)
    $check = $pdo->prepare(
        'SELECT EXISTS (SELECT 1 FROM orders WHERE ordered_at < now() - make_interval(hours => CAST(:hours AS integer)))'
    );
    $check->execute([':hours' => $hours]);
    if (!$check->fetchColumn()) {
        return 0;
    }

    $pdo->beginTransaction();
    try {
        // 1. 古い注文の明細を消し、消した数量を商品ごとに合計して在庫に足す(上限 9,999 を超えない)
        $restore = $pdo->prepare(
            'WITH old_items AS (
                 DELETE FROM order_items
                  WHERE order_id IN (
                        SELECT id FROM orders
                         WHERE ordered_at < now() - make_interval(hours => CAST(:hours AS integer)))
              RETURNING product_id, quantity
             ), totals AS (
                 SELECT product_id, sum(quantity) AS qty FROM old_items GROUP BY product_id
             )
             UPDATE products p
                SET stock = LEAST(p.stock + t.qty, CAST(:max_stock AS integer))
               FROM totals t
              WHERE p.id = t.product_id'
        );
        $restore->execute([':hours' => $hours, ':max_stock' => PRODUCT_STOCK_MAX]);

        // 2. 明細がなくなった古い注文を消す
        $delete = $pdo->prepare(
            'DELETE FROM orders o
              WHERE o.ordered_at < now() - make_interval(hours => CAST(:hours AS integer))
                AND NOT EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id)'
        );
        $delete->execute([':hours' => $hours]);
        $canceled = $delete->rowCount();

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($canceled > 0) {
        error_log("デモ: {$hours}時間より前の注文 {$canceled} 件を取り消し、在庫を戻しました");
    }
    return $canceled;
}
