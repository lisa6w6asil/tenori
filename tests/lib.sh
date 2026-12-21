#!/bin/bash
# tenori のテスト共通の準備と関数。各テストの先頭で source する。
#
# 使い方(プロジェクトのフォルダで):
#   1. 簡易サーバーを起動する(同時アクセスのテストがあるので、ワーカーを4つにする)
#        PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public
#   2. 別のターミナルで  bash tests/run_all.sh   (1つだけなら bash tests/test_cart.sh など)
#
# 後片付け: テストで変えたデータ(テスト中の注文・テスト商品・在庫と価格・test_admin)は、
# 終了時に必ず元に戻す。テスト前からある注文や管理者には触れない。
# パスワード: test_admin のパスワードは実行のたびにランダムに作り、一時フォルダにだけ置いて最後に消す。
#             このフォルダのどのファイルにもパスワードは書かない。

set -u
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 2
B=${BASE_URL:-http://localhost:8000}
WORK=$(mktemp -d)          # このテスト専用の一時フォルダ(Cookie やパスワード。最後に消す)
chmod 700 "$WORK"
PASS=0
FAIL=0
TEST_ADMIN=test_admin
TEST_ADMIN_CREATED=0
MAX_ORDER=""

if ! curl -s -o /dev/null "$B/"; then
    echo "簡易サーバーが動いていません。先に次を実行してください:"
    echo "  PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public"
    rm -rf "$WORK"
    exit 2
fi

# ---------- 判定 ----------
ok() { PASS=$((PASS + 1)); echo "  OK  $1"; }
ng() { FAIL=$((FAIL + 1)); echo "  NG  $1"; }
# check 説明 期待する値 実際の値
check() { if [ "$2" == "$3" ]; then ok "$1"; else ng "$1(期待: $2 / 実際: $3)"; fi; }
# check_has 説明 含まれるべき文字列 調べる文字列
check_has() { if grep -F -q -- "$2" <<< "$3"; then ok "$1"; else ng "$1(「$2」が見つからない)"; fi; }
section() { echo; echo "=== $1 ==="; }
finish() {
    echo
    echo "結果: OK $PASS 件 / NG $FAIL 件  ($(basename "$0"))"
    [ "$FAIL" -eq 0 ]
}

# ---------- DB ----------
# q "SQL(値は ? で渡す)" 値1 値2 ... → 結果を1行ずつ「|」区切りで出す
q() {
    php -r 'require "src/bootstrap.php"; $s = db()->prepare($argv[1]); $s->execute(array_slice($argv, 2));
            foreach ($s->fetchAll(PDO::FETCH_NUM) as $r) echo implode("|", $r), "\n";' -- "$@"
}

# テスト前の商品(価格・在庫)と、商品・注文の最大IDを控える。終了時に restore で戻す
snapshot() {
    q "SELECT id, price, stock FROM products ORDER BY id" > "$WORK/products.before"
    MAX_PRODUCT=$(q "SELECT coalesce(max(id), 0) FROM products")
    MAX_ORDER=$(q "SELECT coalesce(max(id), 0) FROM orders")
}
restore() {
    php -r '
        require "src/bootstrap.php";
        [$file, $maxProduct, $maxOrder] = [$argv[1], (int) $argv[2], (int) $argv[3]];
        $pdo = db();
        $pdo->beginTransaction();
        // テスト中に増えた注文・商品だけを消す
        foreach (["DELETE FROM order_items WHERE order_id > ?" => $maxOrder,
                  "DELETE FROM orders WHERE id > ?" => $maxOrder,
                  "DELETE FROM products WHERE id > ?" => $maxProduct] as $sql => $max) {
            $s = $pdo->prepare($sql); $s->execute([$max]);
        }
        // 連番を戻す(次の番号がテスト前と同じになるように)
        foreach (["orders" => $maxOrder, "products" => $maxProduct] as $table => $max) {
            $s = $pdo->prepare("SELECT setval(pg_get_serial_sequence(?, \x27id\x27), ?, ?)");
            $s->execute([$table, max($max, 1), $max > 0 ? "true" : "false"]);
        }
        // 価格と在庫を戻す
        $u = $pdo->prepare("UPDATE products SET price = ?, stock = ? WHERE id = ?");
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
            [$id, $price, $stock] = explode("|", $line);
            $u->execute([$price, $stock, $id]);
        }
        $pdo->commit();
    ' -- "$WORK/products.before" "$MAX_PRODUCT" "$MAX_ORDER"
}

# ---------- テスト用の管理者 ----------
create_test_admin() {
    if [ -n "$(q "SELECT 1 FROM admins WHERE login_id = ?" "$TEST_ADMIN")" ]; then
        echo "$TEST_ADMIN がすでにあります。前回のテストが途中で止まっていないか確認してください。"
        exit 2
    fi
    # パスワードは実行のたびにランダムに作り、一時フォルダにだけ置く(終了時に消える)
    php -r 'echo bin2hex(random_bytes(16));' > "$WORK/pw"
    # printf は bash の組み込みコマンドなので、パスワードがプロセス一覧(ps)に出ない
    printf '%s\n%s\n%s\n' "$TEST_ADMIN" "$(< "$WORK/pw")" "$(< "$WORK/pw")" \
        | php scripts/create_admin.php > /dev/null || { echo "$TEST_ADMIN を作れませんでした"; exit 2; }
    TEST_ADMIN_CREATED=1
}

cleanup() {
    if [ "$TEST_ADMIN_CREATED" = 1 ]; then
        q "DELETE FROM admins WHERE login_id = ?" "$TEST_ADMIN" > /dev/null
    fi
    if [ -n "$MAX_ORDER" ]; then
        restore
    fi
    rm -rf "$WORK"
}
trap cleanup EXIT

# ---------- HTTP(セッションごとに Cookie を分ける) ----------
jar() { echo "$WORK/jar_$1"; }
# get セッション名 パス → HTML
get() { curl -s -b "$(jar "$1")" -c "$(jar "$1")" "$B$2"; }
# token セッション名 [パス] → そのセッションの CSRF トークン
token() { get "$1" "${2:-/}" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
# post セッション名 パス [curl の引数...] → "HTTPコード 移動先"(応答の本文は $WORK/last)
post() {
    local s=$1 path=$2
    shift 2
    curl -s -o "$WORK/last" -b "$(jar "$s")" -c "$(jar "$s")" -w "%{http_code} %{redirect_url}" "$B$path" "$@"
}
# 標準入力の HTML から、メッセージを「種類: 文」で取り出す
messages() { grep -o -E 'class="message message-[a-z]+">[^<]*' | sed -E 's/class="message message-([a-z]+)">/\1: /'; }
# セッションの Cookie の値(セッションID)
sid() { grep TENORISESSID "$(jar "$1")" | awk '{print $7}'; }

# test_admin でログインする(パスワードはファイルから curl に渡す。ps に出ない)
login_test_admin() {
    local t
    t=$(token "$1" /admin/login.php)
    post "$1" /admin/login.php --data-urlencode "csrf_token=$t" --data-urlencode "login_id=$TEST_ADMIN" \
        --data-urlencode "password@$WORK/pw"
}
