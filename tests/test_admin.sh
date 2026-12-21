#!/bin/bash
# 管理画面(ステップ9)
source "$(dirname "$0")/lib.sh"
snapshot
create_test_admin

count() { q "SELECT count(*) FROM products"; }
admin_token() { get "$1" /admin/ | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
# create セッション 商品名 価格 在庫数 画像 → "HTTPコード 移動先"(本文は $WORK/last)
create() {
    post "$1" /admin/ --data-urlencode "csrf_token=$(admin_token "$1")" -d action=create \
        --data-urlencode "name=$2" --data-urlencode "price=$3" --data-urlencode "stock=$4" --data-urlencode "image_file=$5"
}
change_stock() {
    post "$1" /admin/ --data-urlencode "csrf_token=$(admin_token "$1")" -d action=update_stock \
        --data-urlencode "product_id=$2" --data-urlencode "shown_stock=$3" --data-urlencode "stock=$4"
}
errors() { messages < "$WORK/last" | tr '\n' ' ' | sed 's/ $//'; }
last_message() { get "$1" /admin/ | messages | tail -1; }

section "ログインしていなければ、POST しても何も変わらない"
before_count=$(count); before_stock=$(q "SELECT stock FROM products WHERE id = 1")
check "登録の POST はログイン画面へ" "303 $B/admin/login.php" "$(post anon /admin/ -d action=create -d name=x -d price=100 -d stock=1 -d image_file=knit-mitten-01.svg)"
check "在庫変更の POST はログイン画面へ" "303 $B/admin/login.php" "$(post anon /admin/ -d action=update_stock -d product_id=1 -d shown_stock="$before_stock" -d stock=99)"
check "商品数は変わらない" "$before_count" "$(count)"
check "在庫数は変わらない" "$before_stock" "$(q "SELECT stock FROM products WHERE id = 1")"

check "test_admin でログイン" "303 $B/admin/" "$(login_test_admin a)"

section "CSRF: トークンが無い・違うと 400 で、何も変わらない"
check "登録・トークンなし" 400 "$(post a /admin/ -d action=create -d name=x -d price=100 -d stock=1 -d image_file=knit-mitten-01.svg | cut -d' ' -f1)"
check "在庫変更・違うトークン" 400 "$(post a /admin/ -d csrf_token=0000 -d action=update_stock -d product_id=1 -d shown_stock="$before_stock" -d stock=99 | cut -d' ' -f1)"
check "商品数は変わらない" "$before_count" "$(count)"
check "在庫数は変わらない" "$before_stock" "$(q "SELECT stock FROM products WHERE id = 1")"

section "範囲外の値は登録されず、理由が表示される"
img=glass-earring-01.svg
PRICE_ERR="error: 価格は1〜1,000,000の整数で入力してください。"
STOCK_ERR="error: 在庫数は0〜9,999の整数で入力してください。"
IMAGE_ERR="error: 画像は一覧から選んでください。"
for v in -1 0 1000001 abc 1.5 ""; do create a テスト商品 "$v" 1 $img > /dev/null; check "価格「$v」" "$PRICE_ERR" "$(errors)"; done
for v in -1 10000 abc 1.5 ""; do create a テスト商品 100 "$v" $img > /dev/null; check "在庫数「$v」" "$STOCK_ERR" "$(errors)"; done
create a "" 100 1 $img > /dev/null;                               check "商品名 空欄" "error: 商品名を入力してください。" "$(errors)"
create a "$(printf 'あ%.0s' {1..101})" 100 1 $img > /dev/null;    check "商品名 101文字" "error: 商品名は100文字以内で入力してください。" "$(errors)"
create a "$(printf 'a\nb')" 100 1 $img > /dev/null;              check "商品名 改行入り" "error: 商品名に改行などの特殊な文字は使えません。" "$(errors)"
for v in ../../src/db.php ../.env no-such-image-01.svg "knit-mitten-01.svg/" ""; do
    create a テスト商品 100 1 "$v" > /dev/null; check "画像「$v」" "$IMAGE_ERR" "$(errors)"
done
create a "" -5 x ../.env > /dev/null
check "全部おかしいと、理由を全部表示" "error: 商品名を入力してください。 $PRICE_ERR $STOCK_ERR $IMAGE_ERR" "$(errors)"
create a 残るか確認 abc 7 $img > /dev/null
# 登録フォームの部分だけを取り出して、入力欄の値を見る
check "エラーのあとも入力が残る" 'name="name" value="残るか確認" name="price" value="abc" name="stock" value="7" <option value="glass-earring-01.svg" selected' \
    "$(sed -n '/name="action" value="create"/,/<\/form>/p' "$WORK/last" \
       | grep -o -E 'name="(name|price|stock)" value="[^"]*"|<option value="[^"]*" selected' | tr '\n' ' ' | sed 's/ $//')"
check "どれも登録されていない" "$before_count" "$(count)"

section "商品名・価格・在庫数・画像(用意済みから選択)で商品を登録できる"
check "ガラスのピアス 3,200円 在庫4" "303 $B/admin/" "$(create a ガラスのピアス 3200 4 glass-earring-01.svg)"
new_id=$(q "SELECT max(id) FROM products")
check "登録のメッセージ" "info: 「ガラスのピアス」を登録しました(商品ID $new_id)。" "$(last_message a)"
check "DB に登録" "ガラスのピアス|3200|4|glass-earring-01.svg" "$(q "SELECT name, price, stock, image_file FROM products WHERE id = ?" "$new_id")"
create a 在庫0テスト 1000 0 wood-spoon-01.svg > /dev/null
zero_id=$(q "SELECT max(id) FROM products")
index=$(get u /)
check_has "商品一覧に表示" ">ガラスのピアス</h2>" "$index"
check_has "在庫0で登録した商品は売り切れ" "$(printf 'alt="在庫0テスト"')" "$index"
check "在庫0テストに売り切れの札" 1 "$(grep -A4 'alt="在庫0テスト"' <<< "$index" | grep -c '売り切れ')"
post u /cart.php --data-urlencode "csrf_token=$(token u)" -d action=add -d "product_id=$new_id" > /dev/null
check "登録した商品をカートに入れられる" "info: 「ガラスのピアス」をカートに入れました。" "$(get u /cart.php | messages)"

section "商品ごとに在庫数を変更できる"
check "4 → 10" "303 $B/admin/" "$(change_stock a "$new_id" 4 10)"
check "変更のメッセージ" "info: 「ガラスのピアス」の在庫数を10点に変更しました。" "$(last_message a)"
check "DB の在庫" 10 "$(q "SELECT stock FROM products WHERE id = ?" "$new_id")"
for v in -1 10000 abc 1.5 ""; do
    change_stock a "$new_id" 10 "$v" > /dev/null
    check "新しい在庫数「$v」は断る" "$STOCK_ERR" "$(last_message a)"
done
check "断ったあとも在庫は10" 10 "$(q "SELECT stock FROM products WHERE id = ?" "$new_id")"

section "画面を表示したあとで在庫が変わっていたら、上書きしない(楽観的ロック)"
q "UPDATE products SET stock = stock - 1 WHERE id = ?" "$new_id" > /dev/null   # その間にお客さんが1つ買った
change_stock a "$new_id" 10 15 > /dev/null
check "理由と現在の在庫数" "error: 「ガラスのピアス」の在庫数がほかの操作で変わりました(現在 9 点)。確認してからもう一度変更してください。" "$(last_message a)"
check "DB の在庫は9のまま" 9 "$(q "SELECT stock FROM products WHERE id = ?" "$new_id")"
change_stock a 999999 0 1 > /dev/null
check "存在しない商品" "error: 指定された商品が見つかりません。" "$(last_message a)"
change_stock a abc 0 1 > /dev/null
check "商品ID abc" "error: 商品の指定が正しくありません。" "$(last_message a)"

section "XSS: <script> を含む商品名は、どの画面でもエスケープされる"
xss='<script>alert("xss")</script>&'
escaped='&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;&amp;'
create a "$xss" 500 3 ceramic-mug-01.svg > /dev/null
xss_id=$(q "SELECT max(id) FROM products")
check "DB には入力どおり保存" "$xss" "$(q "SELECT name FROM products WHERE id = ?" "$xss_id")"
admin_html=$(get a /admin/)
check_has "管理画面でエスケープ" "$escaped" "$admin_html"
check "管理画面に生の <script> は無い" 0 "$(grep -c '<script>' <<< "$admin_html")"
index=$(get v /)
check_has "商品一覧でエスケープ" "$escaped" "$index"
check "商品一覧に生の <script> は無い" 0 "$(grep -c '<script>' <<< "$index")"
post v /cart.php --data-urlencode "csrf_token=$(token v)" -d action=add -d "product_id=$xss_id" > /dev/null
cart_html=$(get v /cart.php)
check_has "カートでエスケープ" "$escaped" "$cart_html"
check "カートに生の <script> は無い" 0 "$(grep -c '<script>' <<< "$cart_html")"

finish
