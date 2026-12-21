#!/bin/bash
# 商品一覧(ステップ5)
source "$(dirname "$0")/lib.sh"

section "商品一覧: DB の商品が、商品名・価格(税込)・在庫状況・画像つきで表示される"
html=$(get u /)
check "商品一覧は 200" 200 "$(curl -s -o /dev/null -w '%{http_code}' "$B/")"
total=$(q "SELECT count(*) FROM products")
soldout=$(q "SELECT count(*) FROM products WHERE stock = 0")
check "DB の商品がすべて表示される" "$total" "$(grep -c 'class="product-name"' <<< "$html")"

while IFS='|' read -r id name price stock image; do
    check_has "id $id の商品名" ">$name</h2>" "$html"
    check_has "id $id の価格(カンマ区切り・税込)" "${price}円<span class=\"tax\">(税込)</span>" "$html"
    check_has "id $id の画像" "src=\"/images/products/$image\"" "$html"
    check "id $id の画像ファイルが配信される" 200 "$(curl -s -o /dev/null -w '%{http_code}' "$B/images/products/$image")"
done < <(q "SELECT id, name, to_char(price, 'FM9,999,999'), stock, image_file FROM products ORDER BY id")

section "在庫0の商品には「売り切れ」と表示され、カートに入れるボタンが無い"
check "「売り切れ」の札の数 = 在庫0の商品の数" "$soldout" "$(grep -c 'class="badge">売り切れ' <<< "$html")"
check "「カートに入れる」ボタンの数 = 在庫がある商品の数" "$((total - soldout))" "$(grep -c 'カートに入れる</button>' <<< "$html")"

section "デモの案内(DEMO_MODE=1 のときだけ表示。ステップ11)"
demo=$(php -r 'require "src/bootstrap.php"; echo demo_mode() ? "1" : "0";')
if [ "$demo" = 1 ]; then
    check_has "DEMO_MODE=1 なので案内を表示" 'class="demo-banner' "$html"
else
    check "DEMO_MODE でないので案内を出さない" 0 "$(grep -c 'class="demo-banner' <<< "$html")"
fi

finish
