#!/bin/bash
# ショッピングカート(ステップ6)
source "$(dirname "$0")/lib.sh"
snapshot
# テストで使う商品の在庫を決まった値にする(終了時に元に戻る)
# 1: 手編みミトン 2,800円 在庫5 / 2: 木のスプーン 1,200円 / 4: 刺しゅうハンカチ 在庫0 / 5: 革のキーケース 在庫1
q "UPDATE products SET stock = 5, price = 2800 WHERE id = 1" > /dev/null
q "UPDATE products SET stock = 12, price = 1200 WHERE id = 2" > /dev/null
q "UPDATE products SET stock = 0 WHERE id = 4" > /dev/null
q "UPDATE products SET stock = 1, price = 4800 WHERE id = 5" > /dev/null

cart_lines() { get "$1" /cart.php | grep -o -E 'alt="[^"]*"|name="quantity" value="[0-9]+"|小計 [0-9,]+円|cart-total-amount">[0-9,]+円' \
               | sed 's/name="quantity" value=/数量=/;s/cart-total-amount">/合計 /' | tr '\n' ' ' | sed 's/ $//'; }
add() { post "$1" /cart.php --data-urlencode "csrf_token=$(token "$1")" -d action=add -d "product_id=$2" "${@:3}"; }
update() { post "$1" /cart.php --data-urlencode "csrf_token=$(token "$1")" -d action=update -d "product_id=$2" --data-urlencode "quantity=$3" "${@:4}"; }
last_message() { get "$1" /cart.php | messages | tail -1; }

section "カートに入れると、ページを移動しても中身が保たれる"
check "入れる → 303 でカートへ" "303 $B/cart.php" "$(add a 1)"
check "メッセージ" "info: 「手編みミトン」をカートに入れました。" "$(last_message a)"
get a / > /dev/null
check "一覧に移動したあとも残っている" 'alt="手編みミトン" 数量="1" 小計 2,800円 合計 2,800円' "$(cart_lines a)"

section "セッションには商品IDと数量だけを持つ"
session=$(cat "/var/lib/php/sessions/sess_$(sid a)")
check "セッションの中身は csrf_token と cart だけ" "csrf_token cart" "$(grep -o -E '(^|;|\})[a-z_]+\|' <<< "$session" | tr -d ';}|' | tr '\n' ' ' | sed 's/ $//')"
check_has "cart は [商品ID 1 => 数量 1]" 'cart|a:1:{i:1;i:1;}' "$session"

section "在庫数より多い数量は入れられない / 在庫0の商品は入れられない"
add a 5 > /dev/null
add a 5 > /dev/null
check "在庫1の商品の2回目" "error: 「革のキーケース」は1点までしかカートに入れられません。" "$(last_message a)"
add a 4 > /dev/null
check "在庫0の商品を直接 POST" "error: 「刺しゅうハンカチ」は売り切れのため、カートに入れられません。" "$(last_message a)"

section "数量の変更(手編みミトン、在庫5)"
update a 1 2 > /dev/null
check "2 に変更" "info: 「手編みミトン」の数量を2点に変更しました。" "$(last_message a)"
for bad in 0 -1 abc 1.5 6 100 ""; do
    update a 1 "$bad" > /dev/null
    check "「$bad」は断る" "error: 「手編みミトン」の数量は、1〜5の整数で入力してください。" "$(last_message a)"
done
post a /cart.php --data-urlencode "csrf_token=$(token a)" -d action=update -d product_id=1 -d 'quantity[]=3' > /dev/null
check "配列で送っても断る" "error: 「手編みミトン」の数量は、1〜5の整数で入力してください。" "$(last_message a)"
check "変更後のカート" 'alt="手編みミトン" 数量="2" 小計 5,600円 alt="革のキーケース" 数量="1" 小計 4,800円 合計 10,400円' "$(cart_lines a)"

section "削除"
post a /cart.php --data-urlencode "csrf_token=$(token a)" -d action=remove -d product_id=5 > /dev/null
check "削除のメッセージ" "info: 商品をカートから削除しました。" "$(last_message a)"
check "削除後のカート" 'alt="手編みミトン" 数量="2" 小計 5,600円 合計 5,600円' "$(cart_lines a)"

section "存在しない商品・おかしな商品ID"
add a 9999 > /dev/null
check "9999" "error: 指定された商品が見つかりません。" "$(last_message a)"
for bad in 0 abc 99999999999; do
    add a "$bad" > /dev/null
    check "「$bad」" "error: 商品の指定が正しくありません。" "$(last_message a)"
done

section "CSRF: トークンが無い・違う・他人のものなら 400 で、カートは変わらない"
check "トークンなし" 400 "$(post a /cart.php -d action=add -d product_id=2 | cut -d' ' -f1)"
check "違うトークン" 400 "$(post a /cart.php -d action=add -d product_id=2 -d csrf_token=0000 | cut -d' ' -f1)"
check "他のセッションのトークン" 400 "$(post a /cart.php -d action=add -d product_id=2 --data-urlencode "csrf_token=$(token other)" | cut -d' ' -f1)"
check "カートは変わっていない" 'alt="手編みミトン" 数量="2" 小計 5,600円 合計 5,600円' "$(cart_lines a)"

section "価格はブラウザから受け取らず、DB の値で計算する"
update a 1 2 -d price=1 -d subtotal=1 -d total=1 > /dev/null
check "price=1 などを送っても DB の価格(2,800円×2)" 'alt="手編みミトン" 数量="2" 小計 5,600円 合計 5,600円' "$(cart_lines a)"
q "UPDATE products SET price = 3000 WHERE id = 1" > /dev/null
check "DB の価格を変えると、次の表示から新しい価格" 'alt="手編みミトン" 数量="2" 小計 6,000円 合計 6,000円' "$(cart_lines a)"
q "UPDATE products SET price = 2800 WHERE id = 1" > /dev/null

section "カートに入れたあとで在庫が減ったとき"
q "UPDATE products SET stock = 1 WHERE id = 1" > /dev/null
check "数量を在庫数まで減らして知らせる" "info: 「手編みミトン」は在庫が変わったため、数量を1点に変更しました。" "$(get a /cart.php | messages)"
check "お知らせは1回だけ" "" "$(get a /cart.php | messages)"
q "UPDATE products SET stock = 0 WHERE id = 1" > /dev/null
check "在庫0になったらカートから外す" "info: 「手編みミトン」は売り切れになったため、カートから外しました。" "$(get a /cart.php | messages)"
check_has "カートが空になる" "カートに商品はありません" "$(get a /cart.php)"

finish
