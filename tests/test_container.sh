#!/bin/bash
# 公開デモ用コンテナのテスト(ステップ11)
# 手元で Dockerfile からイメージを作り、手元の PostgreSQL につないで確かめる。本番(Render・Neon)には接続しない。
#
# 使い方(プロジェクトのフォルダで):  bash tests/test_container.sh
#   注意: 開発者のPCでは、イメージを作る途中でPCが固まったため未実行(docs/test-checklist.md)
#   - podman が必要(docker を使うときは CONTAINER_RUNTIME=docker)
#   - DB の接続情報は手元の .env から読み、権限600の一時ファイルにだけ書いて --env-file で渡す。
#     画面にもコマンドの引数にも出さず、終了時に消す。
set -u
cd "$(dirname "$0")/.." || exit 2
RT=${CONTAINER_RUNTIME:-podman}
IMAGE=localhost/tenori-demo:test
WORK=$(mktemp -d)
chmod 700 "$WORK"
PASS=0
FAIL=0
CONTAINERS=()

ok() { PASS=$((PASS + 1)); echo "  OK  $1"; }
ng() { FAIL=$((FAIL + 1)); echo "  NG  $1"; }
check() { if [ "$2" == "$3" ]; then ok "$1"; else ng "$1(期待: $2 / 実際: $3)"; fi; }
check_has() { if grep -F -q -- "$2" <<< "$3"; then ok "$1"; else ng "$1(「$2」が見つからない)"; fi; }
section() { echo; echo "=== $1 ==="; }

cleanup() {
    for c in "${CONTAINERS[@]}"; do "$RT" rm -f "$c" > /dev/null 2>&1; done
    rm -rf "$WORK"
}
trap cleanup EXIT

if ! command -v "$RT" > /dev/null; then echo "$RT がありません"; exit 2; fi

# 手元の .env から DB の接続情報だけを取り出し、--env-file 用の一時ファイルに書く(値は表示しない)
php -r '
    require "src/bootstrap.php";
    foreach (["DB_HOST", "DB_PORT", "DB_NAME", "DB_USER", "DB_PASSWORD"] as $k) {
        $v = env($k);
        if (str_contains($v, "\n")) { fwrite(STDERR, "改行を含む値は渡せません\n"); exit(1); }
        echo $k, "=", $v, "\n";
    }' > "$WORK/db.env" || exit 2
chmod 600 "$WORK/db.env"

# start 名前 ポート [-e キー=値 ...] → コンテナを起動し、応答するまで待つ
start() {
    local name=$1 port=$2 i
    shift 2
    "$RT" rm -f "$name" > /dev/null 2>&1
    "$RT" run -d --name "$name" --network host --env-file "$WORK/db.env" -e "PORT=$port" "$@" "$IMAGE" > /dev/null || return 1
    CONTAINERS+=("$name")
    for i in $(seq 30); do
        curl -s -o /dev/null "http://localhost:$port/" && return 0
        sleep 1
    done
    echo "$name が起動しませんでした"; "$RT" logs "$name" | tail -5; return 1
}

section "イメージを作る"
if "$RT" build -t "$IMAGE" . > "$WORK/build.log" 2>&1; then ok "build 成功"; else ng "build 失敗"; tail -20 "$WORK/build.log"; exit 1; fi

section "イメージの中身"
check "/var/www/html にあるのは public と src だけ" "public src" "$("$RT" run --rm "$IMAGE" ls -A /var/www/html | tr '\n' ' ' | sed 's/ $//')"
check ".env という名前のファイルがどこにもない" "" "$("$RT" run --rm "$IMAGE" sh -c "find / -xdev -name '.env*' 2>/dev/null")"
check_has "PHP は 8.3" "8.3." "$("$RT" run --rm "$IMAGE" php -r 'echo PHP_VERSION;')"
check_has "pdo_pgsql が入っている" "pdo_pgsql" "$("$RT" run --rm "$IMAGE" php -m)"
check "expose_php は Off" "" "$("$RT" run --rm "$IMAGE" php -r 'echo ini_get("expose_php");')"
check "display_errors は Off" "" "$("$RT" run --rm "$IMAGE" php -r 'echo ini_get("display_errors");')"
echo "  (参考) libpq: $("$RT" run --rm "$IMAGE" sh -c "php -i | grep -i 'libpq'" | head -1)"

section "公開版の設定で起動(SESSION_COOKIE_SECURE=1、sslmode=require、ログは stderr)"
A=http://localhost:18080
start tenori-test-app 18080 -e SESSION_COOKIE_SECURE=1 -e DB_SSLMODE=require || exit 1
headers=$(curl -s -D - -o "$WORK/top.html" "$A/" | tr -d '\r')
check "商品一覧は 200" 200 "$(head -1 <<< "$headers" | awk '{print $2}')"
check_has "商品が表示される" 'class="product-name"' "$(< "$WORK/top.html")"
check "X-Powered-By(PHP のバージョン)を出さない" 0 "$(grep -c -i '^x-powered-by' <<< "$headers")"
check "Server ヘッダーは「Apache」だけ(バージョンや OS を出さない)" "Server: Apache" "$(grep -i '^server:' <<< "$headers")"
cookie=$(grep -i '^set-cookie: TENORISESSID=' <<< "$headers")
check_has "Cookie に secure" "secure" "$cookie"
check_has "Cookie に HttpOnly" "HttpOnly" "$cookie"
check_has "Cookie に SameSite=Lax" "SameSite=Lax" "$cookie"
check "デモでないので案内を出さない" 0 "$(grep -c 'demo-banner' "$WORK/top.html")"

section "public/ の外は開けない・一覧を出さない・不要なメソッドを受け付けない"
for path in /../src/db.php /../src/bootstrap.php /src/db.php /.env /../.env /Dockerfile /docker/php.ini /sql/schema.sql /tests/lib.sh /.git/config; do
    check "$path は 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' --path-as-is "$A$path")"
done
check "/images/products/ はフォルダの中身を出さない(403)" 403 "$(curl -s -o /dev/null -w '%{http_code}' "$A/images/products/")"
check "TRACE は 405" 405 "$(curl -s -o /dev/null -w '%{http_code}' -X TRACE "$A/")"
notfound=$(curl -s "$A/no-such-page.php"; curl -s "$A/no-such-file.txt")
check "404 のページにサーバーのバージョンを出さない" 0 "$(grep -c -E 'Apache/|Debian|PHP/' <<< "$notfound")"
check "画像は image/svg+xml で配信" "200 image/svg+xml" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$A/images/products/knit-mitten-01.svg")"
check_has "管理画面は未ログインならログイン画面へ" "303" "$(curl -s -o /dev/null -w '%{http_code}' "$A/admin/")"

section "エラーは画面に出さず、コンテナのログに出す(わざと違うパスワードで起動)"
start tenori-test-err 18081 -e SESSION_COOKIE_SECURE=1 -e DB_PASSWORD=wrong-on-purpose || exit 1
body=$(curl -s -w '\n%{http_code}' "http://localhost:18081/")
check "500 を返す" 500 "$(tail -1 <<< "$body")"
check_has "画面は決まった文言だけ" "<p>エラーが発生しました。</p>" "$body"
check "画面に SQLSTATE やパスを出さない" 0 "$(grep -c -E 'SQLSTATE|/var/www|password' <<< "$body")"
sleep 1
check_has "ログに詳細(パスワード認証の失敗)" "password authentication failed" "$("$RT" logs tenori-test-err 2>&1)"
check "ログにパスワードの値は出ない" 0 "$("$RT" logs tenori-test-err 2>&1 | grep -c 'wrong-on-purpose')"

section "sslmode=verify-full は証明書を検証する(手元の DB は自己署名なので、つながらないのが正しい)"
start tenori-test-tls 18083 -e SESSION_COOKIE_SECURE=1 -e DB_SSLMODE=verify-full -e DB_SSLROOTCERT=/etc/ssl/certs/ca-certificates.crt || exit 1
check "500 を返す" 500 "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:18083/")"
sleep 1
check_has "ログに証明書の検証の失敗" "certificate verify failed" "$("$RT" logs tenori-test-tls 2>&1)"

section "デモモード(DEMO_MODE=1)で起動して、在庫対策のテストを実行"
# このテストは curl で Cookie を使うので、http でも Cookie が送られるよう SESSION_COOKIE_SECURE=0 にする
start tenori-test-demo 18082 -e SESSION_COOKIE_SECURE=0 -e DEMO_MODE=1 -e DEMO_ORDER_TTL_HOURS=1 || exit 1
if BASE_URL=http://localhost:18082 bash tests/test_demo.sh; then ok "tests/test_demo.sh 合格"; else ng "tests/test_demo.sh 不合格"; fi

echo
echo "結果: OK $PASS 件 / NG $FAIL 件  (test_container.sh)"
[ "$FAIL" -eq 0 ]
