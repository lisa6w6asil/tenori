#!/bin/bash
# 公開範囲・応答ヘッダー・セッション Cookie・ソースコードの確認
source "$(dirname "$0")/lib.sh"

section "public/ の外はブラウザから開けない(--path-as-is で ../ もそのままサーバーに送る)"
for path in /../.env /../.env.example /../src/db.php /../src/bootstrap.php /../sql/schema.sql /../logs/app.log \
            /../.git/config /../docs/design.md /../scripts/create_admin.php /../tests/lib.sh \
            /src/db.php /.env /sql/schema.sql /logs/app.log; do
    check "$path は 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' --path-as-is "$B$path")"
done

section "応答ヘッダーとセッション Cookie"
headers=$(curl -s -D - -o /dev/null "$B/" | tr -d '\r')
check "X-Powered-By(PHP のバージョン)を出さない" 0 "$(grep -c -i '^x-powered-by' <<< "$headers")"
cookie=$(grep -i '^set-cookie: TENORISESSID=' <<< "$headers")
check_has "セッション名は TENORISESSID" "TENORISESSID=" "$cookie"
check_has "Cookie に HttpOnly" "HttpOnly" "$cookie"
check_has "Cookie に SameSite=Lax" "SameSite=Lax" "$cookie"
check "PHPSESSID は使わない" 0 "$(grep -c -i 'PHPSESSID' <<< "$headers")"
check "開発環境(http)なので Secure は付けない(.env の SESSION_COOKIE_SECURE=\"0\")" 0 "$(grep -c -i 'secure' <<< "$cookie")"

section "strict mode: サーバーが発行していないセッションIDは使わない"
fake=attackerchosenid1234567890
issued=$(curl -s -D - -o /dev/null -b "TENORISESSID=$fake" "$B/" | tr -d '\r' | grep -i '^set-cookie: TENORISESSID=' | sed 's/.*TENORISESSID=//;s/;.*//')
check "でたらめなIDを送ると、別の新しいIDが発行される" yes "$([ -n "$issued" ] && [ "$issued" != "$fake" ] && echo yes || echo no)"

section "ソースコードの確認"
check "SQL はすべて prepare() で実行(query() / exec() を使っていない)" 0 \
    "$(grep -rn -E -- '->(query|exec)\(' src public scripts | wc -l)"
check "display_errors を 0 にしている" 1 "$(grep -c "ini_set('display_errors', '0')" src/bootstrap.php)"
# 画面への出力(<?= ... ?>)は、h() か csrf_field() を通すか、固定の文字列だけを出す三項演算子に限る
# (例: <?= $soldOut ? ' is-sold-out' : '' ?> は、条件にかかわらず2つの決まった文字列のどちらかしか出さない)
unsafe=$(grep -rn -o -P '<\?=.*?\?>' public src/templates \
    | grep -v -E "<\?= (h\(|csrf_field\(\))" \
    | grep -v -E "<\?= .+ \? '[^'<>\"]*' : '[^'<>\"]*' \?>$")
check "<?= の出力はすべて h() / csrf_field() / 固定文字列だけ" "" "$unsafe"

finish
