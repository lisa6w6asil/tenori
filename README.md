# tenori

ハンドメイド商品を扱う架空のネットショップです。フレームワークを使わずに PHP で作りました。

本当の目的は、Claude Code を使った AI 駆動開発を「人間が理解し、承認しながら」進める経験を積むことです。見た目よりも、**セッション管理とセキュリティ対策を自分で説明できること**を重視しています。

- 要件: [docs/requirements.md](docs/requirements.md)
- 設計: [docs/design.md](docs/design.md)
- 受け入れテストの結果: [docs/test-checklist.md](docs/test-checklist.md)

## 第1弾で作った機能

| 利用者 | 画面 | できること |
| --- | --- | --- |
| お客さん | 商品一覧 `/` | 商品名・価格(税込)・在庫数・画像を見る。在庫0は「売り切れ」 |
| お客さん | カート `/cart.php` | 入れる・数量変更・削除。在庫数より多くは入れられない |
| お客さん | 注文確認 `/checkout.php` → 注文完了 `/complete.php` | 架空の名前で模擬注文する(在庫が減る。実際の決済・発送はない) |
| 管理者 | ログイン `/admin/login.php` | 5回失敗すると15分ロック |
| 管理者 | 管理画面 `/admin/` | 商品の登録(画像は用意済みから選ぶ)、在庫数の変更、ログアウト |

作らないもの: 実際の決済、メール送信、画像のアップロード。商品詳細・検索(第2弾)、会員登録(第3弾)。

## 使っているもの

- PHP 8.3(Ubuntu 24.04 の標準パッケージ)。フレームワーク・Composer・外部ライブラリは使っていません
- PostgreSQL 16(Ubuntu 24.04 の標準パッケージ)。PHP からは PDO(`pdo_pgsql`)で接続します
- 開発用 Web サーバーは PHP の簡易サーバー(`php -S`)

## 動かし方

### 1. パッケージ(sudo が必要)

```
sudo apt install php-cli php-pgsql php-mbstring postgresql
```

### 2. データベースとユーザーを作る(sudo が必要)

```
sudo -u postgres createuser --pwprompt tenori
sudo -u postgres createdb --owner=tenori --encoding=UTF8 tenori
```

### 3. 設定ファイル `.env` を作る

```
cp .env.example .env
chmod 600 .env
```

`.env` の `DB_PASSWORD="..."` に、2で決めたパスワードを書きます。**値は必ずダブルクォートで囲みます**(囲まないと `;` 以降が消えるため。詳しくは design.md 5章)。`.env` は Git にコミットしません。

### 4. テーブルと商品データを作る

```
psql -h 127.0.0.1 -U tenori -d tenori -v ON_ERROR_STOP=1 -1 -f sql/schema.sql
psql -h 127.0.0.1 -U tenori -d tenori -v ON_ERROR_STOP=1 -f sql/seed.sql
php scripts/check_db.php        # 「接続OK」とテーブル4個が出れば成功
```

### 5. 管理者を作る

```
php scripts/create_admin.php
```

ログインID とパスワード(12文字以上)は、実行中に入力します。パスワードは画面に表示されず、引数でも渡しません(シェルの履歴やプロセス一覧に残らないようにするため)。

### 6. 起動する

```
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public
```

ブラウザで http://localhost:8000/ を開きます。`-t public` で、`public/` の外はブラウザから開けません。

## ファイル構成

```
public/            ブラウザから開ける場所(ドキュメントルート)
  index.php        商品一覧
  cart.php         カート
  checkout.php     注文確認と確定
  complete.php     注文完了
  admin/           管理者ログイン・ログアウト・管理画面
  css/, images/    見た目と商品画像(第1弾は SVG の仮画像)
src/               ブラウザから開けない場所
  bootstrap.php    共通の初期処理(エラー設定・設定の読み込み・セッション)
  db.php           DB 接続(PDO)
  security.php     h() エスケープ・CSRF トークン・リダイレクト
  validation.php   入力チェック(整数・文字列)
  flash.php        次の画面に1回だけ出すメッセージ
  cart.php         カート
  order.php        注文の確定(トランザクション)
  auth.php         ログイン・ロック・ログアウト
  admin.php        商品の登録・在庫数の変更
  demo.php         公開デモ用: 古い注文を取り消して在庫を戻す
  templates/       共通のヘッダーとフッター
sql/               テーブル定義と商品データ
scripts/           ターミナル用(接続確認・管理者の作成)
tests/             受け入れテスト(bash + curl)
Dockerfile         公開デモ用のコンテナ(PHP 8.3 + Apache)
docker/            コンテナ用の php.ini と Apache の設定
logs/              エラーログ(Git には入れない)
docs/              要件・設計・テスト結果
```

## セキュリティ対策

要件の各項目について、「何から守るか」「どうやって守るか」をまとめます。詳しい理由は [design.md](docs/design.md) にあります。

| 対策 | 何から守るか | どうやって |
| --- | --- | --- |
| SQLインジェクション | 入力に SQL を混ぜられて、DB を勝手に操作される | すべての SQL を `prepare()` + `execute()` で実行する(入力の有無にかかわらず)。PDO は本物のプリペア(`EMULATE_PREPARES=false`)。値は SQL 文とは別に DB に送られるので、SQL として解釈されない |
| XSS | 入力に `<script>` などを混ぜられて、他人のブラウザで実行される | 画面に出す値はすべて `h()`(`htmlspecialchars` + `ENT_QUOTES` + UTF-8)を通す |
| CSRF | 別のサイトから、ログイン中の利用者のふりをして POST を送られる | セッションごとに `random_bytes(32)` のトークンを作り、状態を変える POST のたびに `hash_equals` で照合する。違えば 400。Cookie の `SameSite=Lax` でも重ねて防ぐ |
| 二重送信 | 確定ボタンの2回押しで注文が2件できる | 使い捨ての注文トークン。セッションは同じ利用者のリクエストを1つずつ処理するので、2回目はトークンが消えていることに気づける。2回目は同じ完了画面へ移動させる |
| 在庫の整合性 | 同時の注文で在庫がマイナスになる、注文と在庫減算の片方だけ成功する | `UPDATE ... SET stock = stock - :qty WHERE stock >= :need` で確認と減算を1文にし、注文の記録と同じトランザクションで行う。ID の順に処理してデッドロックを避ける |
| 価格の改ざん | ブラウザから安い価格を送られる | 価格はブラウザから受け取らない。表示のたびに DB の価格で計算する。確認画面のあとで価格が変わったら確定しない |
| 入力値の検証 | 範囲外の値・型の違う値で、おかしなデータが保存される | サーバー側で整数・範囲・文字数・制御文字・UTF-8 を確認する。DB の `CHECK` 制約でも重ねて防ぐ |
| パスワード | DB が漏れたときに、パスワードがそのまま読まれる | `password_hash()`(bcrypt)で保存し、`password_verify()` で確認する |
| ログイン試行の制限 | パスワードを総当たりで試される | 5回失敗で15分ロック(ロック中の判定は DB の時刻)。失敗の理由は画面で区別せず、存在しない ID でもダミーのハッシュで同じ処理をし、失敗時は0.5秒たつまで待って応答時間をそろえる(時間差から ID の存在を推測させない) |
| 認証・認可 | ログインしていない人に管理画面を使われる | 管理画面の先頭で `require_admin()`。未ログインならログイン画面へ。`Cache-Control: no-store` で、ログアウト後に「戻る」で見られないようにする |
| セッション管理 | セッションIDを盗まれる、攻撃者が用意した ID を使わされる(セッション固定) | ログイン時に `session_regenerate_id(true)`。`session.use_strict_mode=1`、Cookie は `HttpOnly`・`SameSite=Lax`(`Secure` は `.env` で切り替え)。ログアウトでセッションと Cookie を消す |
| エラー情報 | エラーの詳細から内部の構造を知られる | `display_errors=0`。詳細は `logs/app.log` にだけ書き、画面は「エラーが発生しました」。`X-Powered-By` ヘッダーも消す |
| ファイル | 公開不要なファイルをブラウザから読まれる | ドキュメントルートを `public/` にし、それ以外(`.env`・`src/`・`sql/`・`logs/` など)を外に置く。画像アップロードは作らず、選べる画像は規則に合い実在するファイル名と完全一致するものだけ |
| 機密情報 | DB のパスワードが Git やコンテナのイメージに入る | `.env` で読み込み、`.gitignore` と `.dockerignore` で除外する。読み込みは `parse_ini_file(..., INI_SCANNER_RAW)`。公開デモでは Render の環境変数で渡す |
| DB との通信(公開デモ) | DB との通信を盗み見られる、偽の DB につながされる | `DB_SSLMODE=verify-full`: 暗号化し、証明書とホスト名で接続先を確かめる |

## テスト

```
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public   # 1つ目のターミナル
bash tests/run_all.sh                                      # 2つ目のターミナル
```

受け入れ基準とセキュリティ要件を、bash と curl で確かめます(228項目)。テストで変えたデータは自動で元に戻ります。テスト用の管理者のパスワードは実行のたびにランダムに作り、終了時に消します。結果は [docs/test-checklist.md](docs/test-checklist.md)。

`PHP_CLI_SERVER_WORKERS=4` を付けるのは、同時アクセスのテスト(二重送信・同時注文)のためです。付けないと簡易サーバーはリクエストを1つずつしか処理せず、同時アクセスになりません。

## 分かっている制限(第1弾)

- 24分間操作がないと、セッション(カート・ログイン状態)が消えます。Ubuntu の初期設定(`session.gc_maxlifetime=1440`)で、変えるには php.ini の変更が必要です。
- ログインのロックはログイン ID ごとです。多数の ID を順に試す攻撃や、IP アドレスごとの回数制限には対応していません。
- ログアウトするとセッションを丸ごと消すので、同じブラウザのカートも空になります。
- 商品画像は SVG の仮画像です。本物の写真に替えるとき、またはアップロード機能を作るときは、SVG を許可から外します(design.md 4章)。
- 手元では開発用の簡易サーバーで動かします。公開デモは下の「公開デモ」のとおり、コンテナ(Apache)で動かします。

## 公開デモ(Render + Neon)

設計は [design.md 10章](docs/design.md) にあります。`.env` がないときは環境変数から設定を読むので、公開版ではパスワードをファイルに書きません。

### コンテナのテスト(手元)

`tests/test_container.sh` は、podman で Dockerfile からイメージを作り、手元の PostgreSQL につないで確かめるテストです。本番には接続しません。

```
bash tests/test_container.sh
```

**手元のPCでは未実行です。** イメージを作っている途中で PC が固まったため、手元でのコンテナのテストはやめました。コンテナの動きは、公開後に下の「公開後の確認」で確かめます。

在庫対策のテストは、コンテナを使わずに確かめられます(`DEMO_MODE="1"` を加えた設定ファイルを `ENV_FILE` で渡して、簡易サーバーをポート 8001 で起動してから)。

```
BASE_URL=http://localhost:8001 bash tests/test_demo.sh
```

### Neon(PostgreSQL 16)

1. PostgreSQL 16 のプロジェクトを作ります。リージョンは Render と近い場所にします。
2. 接続情報は **pooler ではない直接接続**(ホスト名に `-pooler` が付かないもの)を使います。
3. 手元に `.env.neon` を作ります(`.env.example` と同じ書き方。Git には入りません)。
   ```
   DB_HOST="(Neon のホスト名)"
   DB_PORT="5432"
   DB_NAME="(データベース名)"
   DB_USER="(ユーザー名)"
   DB_PASSWORD="(パスワード)"
   SESSION_COOKIE_SECURE="1"
   DB_SSLMODE="verify-full"
   DB_SSLROOTCERT="/etc/ssl/certs/ca-certificates.crt"
   ```
   `chmod 600 .env.neon`
4. テーブルと商品データを作ります(`psql` が接続情報を聞いてきます)。
   ```
   psql "host=(ホスト名) dbname=(データベース名) user=(ユーザー名) sslmode=verify-full sslrootcert=/etc/ssl/certs/ca-certificates.crt" -f sql/schema.sql
   psql "(同じ)" -f sql/seed.sql
   ```
5. 管理者を作ります。`ENV_FILE` で、`.env` ではなく `.env.neon` を読ませます。
   ```
   ENV_FILE=.env.neon php scripts/create_admin.php
   ```

### Render(Docker、無料プラン)

1. New → Web Service → GitHub のリポジトリ `tenori` → Runtime は Docker、プランは Free を選びます。
2. 環境変数(Environment)に次を入れます。
   ```
   DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASSWORD   (Neon の直接接続の値)
   DB_SSLMODE=verify-full
   DB_SSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
   SESSION_COOKIE_SECURE=1
   LOG_DESTINATION=stderr
   DEMO_MODE=1
   DEMO_ORDER_TTL_HOURS=1
   ```
3. デプロイします。

### 公開後の確認(curl)

`U` に Render の URL を入れてから、1行ずつ実行します。どれも読むだけ(GET・HEAD)の確認で、注文やログインはしません。

```
U=https://(Render の URL)

# 1. 動いている(200)。最初は停止から起きるので、1分ほどかかることがある
curl -s -o /dev/null -w '%{http_code}\n' --max-time 120 "$U/"

# 2. バージョンを出さない: X-Powered-By の行がなく、Server は「Apache」だけ(Render が別の Server を付ける場合はそれでもよい。PHP や Apache のバージョンが出ないこと)
curl -s -D - -o /dev/null "$U/" | grep -i -E '^(server|x-powered-by):'

# 3. Cookie: TENORISESSID に secure; HttpOnly; SameSite=Lax
curl -s -D - -o /dev/null "$U/" | grep -i '^set-cookie:'

# 4. HTTP で開くと HTTPS に移る(Render の機能。301 か 308 と Location: https://...)
curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' "http://${U#https://}/"

# 5. public/ の外は開けない: すべて 404
for p in /../src/db.php /src/db.php /.env /../.env /Dockerfile /sql/schema.sql /tests/lib.sh /.git/config; do printf '%-18s ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' --path-as-is "$U$p"; done

# 6. フォルダの中身の一覧を出さない(403)
curl -s -o /dev/null -w '%{http_code}\n' "$U/images/products/"

# 7. 存在しないページ(404)にバージョンを出さない: 0 なら OK
curl -s "$U/no-such-page.php" | grep -c -E 'Apache/|Debian|PHP/'

# 8. デモの案内と商品が表示される: 1 と 6 なら OK
curl -s "$U/" | grep -c 'class="demo-banner'
curl -s "$U/" | grep -c 'class="product-name"'

# 9. 管理画面は未ログインならログイン画面へ(303 と /admin/login.php)
curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' "$U/admin/"
```

エラーが画面に出ないことは、Render の画面の Logs で確かめます(ログに詳細、画面は「エラーが発生しました。」だけ)。ブラウザでの注文と管理者ログインは、開発者が一通り行います。

### 公開デモの制限
- 無料プランは15分アクセスがないと停止し、次のアクセスで起動するまで約1分かかります。Neon も使われないと一時停止するので、最初の表示が遅くなります。
- 停止・再デプロイでセッション(カート・ログイン状態)は消えます。
- 見に来た人の注文は1時間後に取り消され、在庫が戻ります(`DEMO_MODE=1`)。
