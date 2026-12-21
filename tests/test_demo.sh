#!/bin/bash
# 公開デモの在庫対策(ステップ11): DEMO_MODE=1 で動いているサーバーに対して実行する。
# 古い注文が、商品一覧を開いたときに取り消され、在庫が戻ることを確かめる。
# 通常は tests/test_container.sh が、デモ用のコンテナを起動してから呼ぶ:
#   BASE_URL=http://localhost:18082 bash tests/test_demo.sh
source "$(dirname "$0")/lib.sh"

html=$(get banner /)
if ! grep -q 'class="demo-banner' <<< "$html"; then
    echo "このサーバーは DEMO_MODE=1 ではありません($B)。tests/test_container.sh から実行してください。"
    exit 2
fi
snapshot
q "UPDATE products SET stock = 5, price = 2800 WHERE id = 1" > /dev/null
q "UPDATE products SET stock = 12, price = 1200 WHERE id = 2" > /dev/null

stock() { q "SELECT stock FROM products WHERE id = ?" "$1"; }
# order_via_app セッション 商品ID 数量 → 画面から注文し、注文IDを出す
order_via_app() {
    local s=$1 id=$2 n=$3 t ot i
    for i in $(seq "$n"); do
        post "$s" /cart.php --data-urlencode "csrf_token=$(token "$s")" -d action=add -d "product_id=$id" > /dev/null
    done
    ot=$(get "$s" /checkout.php | grep -o 'name="order_token" value="[^"]*"' | sed 's/.*value="//;s/"$//')
    t=$(token "$s" /checkout.php)
    post "$s" /checkout.php --data-urlencode "csrf_token=$t" --data-urlencode "order_token=$ot" -d customer_name=デモテスト > /dev/null
    q "SELECT max(id) FROM orders"
}
age() { q "UPDATE orders SET ordered_at = now() - interval '2 hours' WHERE id = ? RETURNING id" "$1" > /dev/null; }
exists() { q "SELECT count(*) FROM orders WHERE id = ?" "$1"; }

section "デモの案内"
check_has "ヘッダーの下に案内(注文は1時間後に取り消される)" "デモサイトです。注文は1時間後に取り消され、在庫が戻ります。" "$html"

section "1時間より前の注文は、商品一覧を開いたときに取り消され、在庫が戻る"
old=$(order_via_app a 1 2)
new=$(order_via_app b 2 1)
check "注文直後: ミトンの在庫 5 → 3" 3 "$(stock 1)"
check "注文直後: スプーンの在庫 12 → 11" 11 "$(stock 2)"
age "$old"
get c / > /dev/null
check "古い注文は消える" 0 "$(exists "$old")"
check "古い注文の明細も消える" 0 "$(q "SELECT count(*) FROM order_items WHERE order_id = ?" "$old")"
check "古い注文の分の在庫が戻る(3 → 5)" 5 "$(stock 1)"
check "新しい注文は残る" 1 "$(exists "$new")"
check "新しい注文の分の在庫は戻らない(11 のまま)" 11 "$(stock 2)"
check_has "商品一覧に戻った在庫が表示される" "在庫 5点" "$(get c /)"

section "同時に5人が商品一覧を開いても、在庫は1回しか戻らない"
old=$(order_via_app d 1 1)
check "注文直後: ミトンの在庫 5 → 4" 4 "$(stock 1)"
age "$old"
for s in p1 p2 p3 p4 p5; do get $s / > /dev/null & done
wait
check "在庫は 4 → 5(二重に戻って 6 にならない)" 5 "$(stock 1)"
check "古い注文は消える" 0 "$(exists "$old")"

section "在庫は上限 9,999 を超えない"
q "UPDATE products SET stock = 9999 WHERE id = 2" > /dev/null
old=$(order_via_app e 2 3)
q "UPDATE products SET stock = 9998 WHERE id = 2" > /dev/null    # その間に管理者が在庫を増やした想定
age "$old"
get f / > /dev/null
check "9998 + 3 でも 9999 で止まる" 9999 "$(stock 2)"
check "古い注文は消える" 0 "$(exists "$old")"

finish
