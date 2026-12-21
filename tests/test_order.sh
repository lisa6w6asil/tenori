#!/bin/bash
# 模擬注文(ステップ7)
source "$(dirname "$0")/lib.sh"
snapshot
# テストで使う商品の在庫と価格を決まった値にする(終了時に元に戻る)
q "UPDATE products SET stock = 5, price = 2800 WHERE id = 1" > /dev/null   # 手編みミトン
q "UPDATE products SET stock = 12, price = 1200 WHERE id = 2" > /dev/null  # 木のスプーン
q "UPDATE products SET stock = 3, price = 3500 WHERE id = 3" > /dev/null   # 陶器のマグカップ
q "UPDATE products SET stock = 1, price = 4800 WHERE id = 5" > /dev/null   # 革のキーケース

orders() { q "SELECT count(*) FROM orders WHERE id > ?" "$MAX_ORDER"; }
stock() { q "SELECT stock FROM products WHERE id = ?" "$1"; }
add() { post "$1" /cart.php --data-urlencode "csrf_token=$(token "$1")" -d action=add -d "product_id=$2" > /dev/null; }
# 確認画面を開き、注文トークンを控える
open_checkout() {
    local r
    r=$(curl -s -o "$WORK/co_$1" -b "$(jar "$1")" -c "$(jar "$1")" -w "%{http_code} %{redirect_url}" "$B/checkout.php")
    grep -o 'name="order_token" value="[^"]*"' "$WORK/co_$1" | sed 's/.*value="//;s/"$//' > "$WORK/ot_$1"
    echo "$r"
}
# confirm セッション 名前 [curl の引数] → "HTTPコード 移動先"
confirm() {
    local s=$1 name=$2
    shift 2
    post "$s" /checkout.php --data-urlencode "csrf_token=$(token "$s")" --data-urlencode "order_token=$(< "$WORK/ot_$s")" \
        --data-urlencode "customer_name=$name" "$@"
}
next_messages() { get "$1" "$2" | messages | tr '\n' ' ' | sed 's/ $//'; }

section "空のカートでは注文画面に進めない"
check "カートへ戻される" "303 $B/cart.php" "$(open_checkout e)"
check "理由" "error: カートに商品がありません。" "$(next_messages e /cart.php)"

section "注文を確定すると、注文番号が表示され、カートが空になり、在庫が減る"
add a 1; add a 1; add a 2
check "確認画面" "200 " "$(open_checkout a)"
check_has "確認画面の合計(DB の価格: 2,800×2 + 1,200)" 'cart-total-amount">6,800円' "$(< "$WORK/co_a")"
check "確定 → 完了画面へ" "303 $B/complete.php" "$(confirm a '山田 花子')"
order_id=$(q "SELECT max(id) FROM orders")
complete=$(get a /complete.php)
check_has "注文番号(6桁)" "注文番号 <span>$(printf '%06d' "$order_id")</span>" "$complete"
check_has "購入者名" "山田 花子 様" "$complete"
check_has "カートが空" "カートに商品はありません" "$(get a /cart.php)"
check "ミトンの在庫 5 → 3" 3 "$(stock 1)"
check "スプーンの在庫 12 → 11" 11 "$(stock 2)"
check "orders に記録" "山田 花子|6800" "$(q "SELECT customer_name, total_amount FROM orders WHERE id = ?" "$order_id")"
check "order_items に注文時点の商品名と価格" "1|手編みミトン|2800|2 2|木のスプーン|1200|1" \
    "$(q "SELECT product_id, product_name, unit_price, quantity FROM order_items WHERE order_id = ? ORDER BY product_id" "$order_id" | tr '\n' ' ' | sed 's/ $//')"
check "完了画面を再読み込みしても注文は増えない" "200 1" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar a)" "$B/complete.php") $(orders)"

section "簡易サーバーが本当に同時に処理できるか(ログイン失敗は0.5秒かかるので、2本同時なら約0.5秒)"
start=$(date +%s%N)
for s in w1 w2; do
    ( t=$(token "$s" /admin/login.php)
      post "$s" /admin/login.php --data-urlencode "csrf_token=$t" -d login_id=no_such_admin_for_test -d password=x > /dev/null ) &
done
wait
elapsed_ms=$(( ($(date +%s%N) - start) / 1000000 ))
check "2本の合計が0.9秒未満(1本ずつなら1秒以上かかる。実測 ${elapsed_ms}ms)" yes "$([ "$elapsed_ms" -lt 900 ] && echo yes || echo no)"

section "確定ボタンを2回押しても注文が2件にならない(同じトークンで2本同時に送る)"
add d 6
open_checkout d > /dev/null
before=$(orders)
t=$(token d)
for i in 1 2; do
    # トークンは先に取っておき、POST だけを同時に送る(Cookie は読むだけにする)
    curl -s -o /dev/null -b "$(jar d)" -w "%{http_code} %{redirect_url}" "$B/checkout.php" --data-urlencode "csrf_token=$t" \
        --data-urlencode "order_token=$(< "$WORK/ot_d")" --data-urlencode "customer_name=二重送信テスト" > "$WORK/double_$i" &
done
wait
check "1本目は完了画面へ" "303 $B/complete.php" "$(< "$WORK/double_1")"
check "2本目も同じ完了画面へ" "303 $B/complete.php" "$(< "$WORK/double_2")"
check "注文は1件だけ増える" "$((before + 1))" "$(orders)"

section "同時に注文: 5人が在庫1の商品を同時に確定しても、成功は1人で在庫はマイナスにならない"
for s in c1 c2 c3 c4 c5; do add $s 5; open_checkout $s > /dev/null; done
for s in c1 c2 c3 c4 c5; do token $s > "$WORK/tok_$s"; done
for s in c1 c2 c3 c4 c5; do
    curl -s -o /dev/null -b "$(jar $s)" -c "$(jar $s)" -w "%{http_code} %{redirect_url}" "$B/checkout.php" \
        --data-urlencode "csrf_token=$(< "$WORK/tok_$s")" --data-urlencode "order_token=$(< "$WORK/ot_$s")" \
        --data-urlencode "customer_name=同時$s" > "$WORK/race_$s" &
done
wait
check "完了画面に進んだのは1人" 1 "$(cat "$WORK"/race_c* | grep -c "complete.php")"
check "革のキーケースの在庫は0" 0 "$(stock 5)"
check "同時注文で作られた注文は1件" 1 "$(q "SELECT count(*) FROM orders WHERE customer_name LIKE '同時c%'")"
for s in c1 c2 c3 c4 c5; do
    if grep -q checkout.php "$WORK/race_$s"; then
        check_has "$s に在庫不足の理由" "「革のキーケース」の在庫が足りません(残り0点)" "$(next_messages $s /cart.php)"
    fi
done

section "在庫が足りなければ確定せず、それまでの在庫減算も取り消す"
add t 1; add t 3; add t 3; add t 3
open_checkout t > /dev/null
before=$(orders); mitten=$(stock 1)
q "UPDATE products SET stock = 2 WHERE id = 3" > /dev/null    # 確認画面のあとでマグの在庫が減った
check "確認画面へ戻される" "303 $B/checkout.php" "$(confirm t 取り消しテスト)"
check_has "理由" "error: 「陶器のマグカップ」の在庫が足りません(残り2点)。数量をご確認ください。" "$(next_messages t /checkout.php)"
check "注文は増えない" "$before" "$(orders)"
check "先に処理したミトンの在庫も減っていない" "$mitten" "$(stock 1)"
check "マグの在庫は2のまま" 2 "$(stock 3)"

section "確認画面のあとで価格が変わったら確定しない"
add p 2
open_checkout p > /dev/null
q "UPDATE products SET price = 1300 WHERE id = 2" > /dev/null
before=$(orders)
check "確認画面へ戻される" "303 $B/checkout.php" "$(confirm p 価格テスト)"
check_has "理由" "error: 価格が変わりました。内容をご確認のうえ、もう一度確定してください。" "$(next_messages p /checkout.php)"
check "注文は増えない" "$before" "$(orders)"
q "UPDATE products SET price = 1200 WHERE id = 2" > /dev/null

section "CSRF トークン・注文トークン"
add k 2
open_checkout k > /dev/null
before=$(orders)
check "CSRF トークンなしは 400" 400 "$(post k /checkout.php --data-urlencode "order_token=$(< "$WORK/ot_k")" -d customer_name=x | cut -d' ' -f1)"
check "注文トークンなし" "303 $B/checkout.php" "$(post k /checkout.php --data-urlencode "csrf_token=$(token k)" -d customer_name=x)"
check "違う注文トークン" "303 $B/checkout.php" "$(post k /checkout.php --data-urlencode "csrf_token=$(token k)" -d order_token=0000 -d customer_name=x)"
check "注文は増えない" "$before" "$(orders)"

section "購入者名の検証(入力した値は残す)"
open_checkout k > /dev/null
before=$(orders)
name_error() { confirm k "$1" > /dev/null; messages < "$WORK/last"; }
check "空欄" "error: お名前を入力してください。" "$(name_error '')"
check "半角スペースだけ" "error: お名前を入力してください。" "$(name_error '   ')"
check "全角スペースだけ" "error: お名前を入力してください。" "$(name_error '　　')"
check "51文字" "error: お名前は50文字以内で入力してください。" "$(name_error "$(printf 'あ%.0s' {1..51})")"
check "改行入り" "error: お名前に改行などの特殊な文字は使えません。" "$(name_error "$(printf 'a\nb')")"
check "タブ入り" "error: お名前に改行などの特殊な文字は使えません。" "$(name_error "$(printf 'a\tb')")"
check "不正な UTF-8" "error: お名前を正しく入力してください。" \
    "$(post k /checkout.php --data-urlencode "csrf_token=$(token k)" --data-urlencode "order_token=$(< "$WORK/ot_k")" -d 'customer_name=%ff%fe' > /dev/null; messages < "$WORK/last")"
confirm k "$(printf 'い%.0s' {1..51})" > /dev/null
check_has "エラーのあとも入力が残る" "value=\"$(printf 'い%.0s' {1..51})\"" "$(< "$WORK/last")"
check "どれも注文されない" "$before" "$(orders)"
check "前後の全角空白を除いて50文字なら確定できる" "303 $B/complete.php" "$(confirm k "　$(printf 'う%.0s' {1..50})　")"
check "保存された名前は50文字" 50 "$(q "SELECT char_length(customer_name) FROM orders ORDER BY id DESC LIMIT 1")"

section "購入者名に <script> を入れても、画面ではエスケープされる"
add x 2
open_checkout x > /dev/null
confirm x '<script>alert(1)</script>' > /dev/null
complete=$(get x /complete.php)
check_has "エスケープされて表示" "&lt;script&gt;alert(1)&lt;/script&gt; 様" "$complete"
check "生の <script> は無い" 0 "$(grep -c '<script>' <<< "$complete")"

section "注文していないセッションで完了画面を開く"
check "トップへ戻される" "303 $B/" "$(post n /complete.php -X GET)"

finish
