#!/bin/bash
# 管理者ログイン(ステップ8)
source "$(dirname "$0")/lib.sh"
create_test_admin

FAILED_MESSAGE="error: ログインIDまたはパスワードが違うか、一時的にログインできません。"
# login_as セッション ID パスワード → "HTTPコード 移動先"(本文は $WORK/last)
login_as() {
    local t
    t=$(token "$1" /admin/login.php)
    post "$1" /admin/login.php --data-urlencode "csrf_token=$t" --data-urlencode "login_id=$2" --data-urlencode "password=$3"
}
admin_page() { curl -s -o /dev/null -b "$(jar "$1")" -c "$(jar "$1")" -w "%{http_code} %{redirect_url}" "$B/admin/"; }
row() { q "SELECT failed_count, CASE WHEN locked_until > now() THEN 'locked' ELSE 'unlocked' END FROM admins WHERE login_id = ?" "$TEST_ADMIN"; }
# ログインIDの入力欄と CSRF トークン以外の HTML を比べるため、その2つを空にする
normalize() { sed -e 's/name="login_id" value="[^"]*"/name="login_id" value=""/' -e 's/name="csrf_token" value="[^"]*"/name="csrf_token" value=""/' "$1"; }

section "未ログインで管理画面の URL を開くと、ログイン画面に移る"
check "/admin/" "303 $B/admin/login.php" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/admin/")"
check "/admin/index.php" "303 $B/admin/login.php" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/admin/index.php")"
check_has "管理画面はブラウザに保存させない" "Cache-Control: no-store" "$(curl -s -D - -o /dev/null "$B/admin/" | tr -d '\r')"

section "ID とパスワードのどちらが違ったかは表示しない"
login_as s no_such_admin wrong-password > /dev/null; cp "$WORK/last" "$WORK/bad_id"
login_as s "$TEST_ADMIN" wrong-password > /dev/null; cp "$WORK/last" "$WORK/bad_pw"
check "ID違いの文言" "$FAILED_MESSAGE" "$(messages < "$WORK/bad_id")"
check "ID違いとパスワード違いで HTML が同じ(入力欄とトークン以外)" "" "$(diff <(normalize "$WORK/bad_id") <(normalize "$WORK/bad_pw"))"
check "パスワードはログに書かない(パスワード違いの文字列がログにない)" 0 "$(grep -c 'wrong-password' logs/app.log)"

section "CSRF トークンなしのログインは 400"
check "トークンなし" 400 "$(post s /admin/login.php --data-urlencode "login_id=$TEST_ADMIN" --data-urlencode "password@$WORK/pw" | cut -d' ' -f1)"

section "正しい ID とパスワードでログインでき、セッションIDが作り直される"
q "UPDATE admins SET failed_count = 0 WHERE login_id = ?" "$TEST_ADMIN" > /dev/null
token a /admin/login.php > /dev/null
before=$(sid a)
check "ログイン → 管理画面へ" "303 $B/admin/" "$(login_test_admin a)"
after=$(sid a)
check "セッションIDが変わった" yes "$([ -n "$after" ] && [ "$before" != "$after" ] && echo yes || echo no)"
check "管理画面が開ける" "200 " "$(admin_page a)"
check "ログイン前のIDでは管理画面を開けない" "303 $B/admin/login.php" \
    "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "TENORISESSID=$before" "$B/admin/")"
check "ログイン前のセッションファイルは消えている" no "$([ -e "/var/lib/php/sessions/sess_$before" ] && echo yes || echo no)"
check "ログイン済みで login.php を開くと管理画面へ" "303 $B/admin/" \
    "$(curl -s -o /dev/null -b "$(jar a)" -w '%{http_code} %{redirect_url}' "$B/admin/login.php")"
check "成功で失敗回数が0に戻る" "0|unlocked" "$(row)"
check "パスワードはログに書かない(テスト用パスワードがログにない)" 0 "$(grep -c -F -f "$WORK/pw" logs/app.log)"

section "ログアウト(POST とトークンが必要)"
check "GET は 405" 405 "$(curl -s -o /dev/null -b "$(jar a)" -w '%{http_code}' "$B/admin/logout.php")"
check "GET の応答に Allow: POST" "Allow: POST" "$(curl -s -D - -o /dev/null -b "$(jar a)" "$B/admin/logout.php" | tr -d '\r' | grep -i '^allow')"
check "POST・トークンなしは 400" 400 "$(post a /admin/logout.php -X POST | cut -d' ' -f1)"
check "POST・違うトークンは 400" 400 "$(post a /admin/logout.php -d csrf_token=0000 | cut -d' ' -f1)"
check "まだログインしている" "200 " "$(admin_page a)"
logged_in=$(sid a)
t=$(get a /admin/ | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//')
check "POST・正しいトークンでログアウト" "303 $B/admin/login.php?logged_out=1" \
    "$(curl -s -D "$WORK/logout_headers" -o /dev/null -b "$(jar a)" -c "$(jar a)" -w '%{http_code} %{redirect_url}' "$B/admin/logout.php" --data-urlencode "csrf_token=$t")"
check_has "Cookie を削除する指示" "TENORISESSID=deleted" "$(< "$WORK/logout_headers")"
check "ログアウト後は管理画面に入れない" "303 $B/admin/login.php" "$(admin_page a)"
check "ログイン中だったIDを送っても入れない" "303 $B/admin/login.php" \
    "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "TENORISESSID=$logged_in" "$B/admin/")"
check "セッションファイルは消えている" no "$([ -e "/var/lib/php/sessions/sess_$logged_in" ] && echo yes || echo no)"

section "一定回数(5回)失敗すると、しばらく(15分)ログインできない"
for i in 1 2 3 4; do login_as l "$TEST_ADMIN" "wrong-$i" > /dev/null; done
check "4回失敗: 回数4・ロックなし" "4|unlocked" "$(row)"
login_as l "$TEST_ADMIN" wrong-5 > /dev/null
check "5回失敗: ロック(回数は0に戻す)" "0|locked" "$(row)"
check "ロック解除は約15分後" 15 "$(q "SELECT round(extract(epoch FROM locked_until - now()) / 60) FROM admins WHERE login_id = ?" "$TEST_ADMIN")"
login_test_admin l > /dev/null; cp "$WORK/last" "$WORK/locked"
check "ロック中は正しいパスワードでも失敗" "$FAILED_MESSAGE" "$(messages < "$WORK/locked")"
check "ロック中の HTML はパスワード違いと同じ" "" "$(diff <(normalize "$WORK/locked") <(normalize "$WORK/bad_pw"))"
login_as l "$TEST_ADMIN" wrong-6 > /dev/null
check "ロック中の失敗は数えない" "0|locked" "$(row)"
q "UPDATE admins SET locked_until = now() - interval '1 second' WHERE login_id = ?" "$TEST_ADMIN" > /dev/null
check "ロックが切れたらログインできる" "303 $B/admin/" "$(login_test_admin l)"
check "回数とロックが元に戻る" "0|unlocked" "$(row)"

section "応答時間: 存在しない ID とパスワード違いで差が出ない(各5回の中央値)"
median() { sort -n | awk '{a[NR] = $1} END {print a[int((NR + 1) / 2)]}'; }
for kind in no_such_admin "$TEST_ADMIN"; do
    for i in 1 2 3 4 5; do
        t=$(token tm /admin/login.php)
        curl -s -o /dev/null -b "$(jar tm)" -c "$(jar tm)" -w "%{time_total}\n" "$B/admin/login.php" \
            --data-urlencode "csrf_token=$t" --data-urlencode "login_id=$kind" -d password=wrong-timing
        q "UPDATE admins SET failed_count = 0, locked_until = NULL WHERE login_id = ?" "$TEST_ADMIN" > /dev/null
    done | median > "$WORK/time_$kind"
done
t_noid=$(< "$WORK/time_no_such_admin"); t_badpw=$(< "$WORK/time_$TEST_ADMIN")
diff_ms=$(php -r 'echo (int) round(abs($argv[1] - $argv[2]) * 1000);' -- "$t_noid" "$t_badpw")
check "差が10ms未満(存在しないID ${t_noid}秒 / パスワード違い ${t_badpw}秒 / 差 ${diff_ms}ms)" yes "$([ "$diff_ms" -lt 10 ] && echo yes || echo no)"

finish
