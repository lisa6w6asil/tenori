# tenori 基本設計書(第1弾)

最終更新: 2026-12-21 / 開発ステップ2で作成 / 前提: [requirements.md](requirements.md)

## 0. ステップ2で決めたこと

| 項目 | 決定 |
| --- | --- |
| 「販売中の商品」 | 登録されている商品はすべて販売中とみなす(販売中フラグの列は作らない) |
| 購入者情報 | 購入者名だけ |
| ログアウト | 作る(`public/admin/logout.php`) |
| `.env.example` | Git にコミットする(`.gitignore` に `!.env.example` を追加)。値はダブルクォートで囲む |
| ログインのロック | 5回失敗で15分ロック |
| 数値の範囲 | 価格 1〜1,000,000円 / 在庫 0〜9,999 / カート1商品あたりの数量 1〜99(在庫数も上限) |
| `sql/schema.sql` | ステップ2では書くだけ。DB へ流すのはステップ3 |
| 商品画像(第1弾) | 商品名と色だけの SVG の仮画像(ステップ4で決定。4章を参照) |

## 1. テーブル定義

実際の SQL は [`sql/schema.sql`](../sql/schema.sql)。

### products(商品)

| 列 | 型 | 制約 | 説明 |
| --- | --- | --- | --- |
| id | integer | 主キー、自動の連番 | 商品ID |
| name | varchar(100) | NOT NULL | 商品名 |
| price | integer | NOT NULL、1〜1,000,000 | 価格(税込・円) |
| stock | integer | NOT NULL、0〜9,999 | 在庫数 |
| image_file | varchar(100) | NOT NULL | 画像ファイル名 |
| created_at | timestamptz | NOT NULL、既定値は現在時刻 | 登録日時 |

### orders(注文)

| 列 | 型 | 制約 | 説明 |
| --- | --- | --- | --- |
| id | integer | 主キー、自動の連番 | 注文ID(注文番号として表示) |
| customer_name | varchar(50) | NOT NULL | 購入者名(架空) |
| total_amount | integer | NOT NULL、0以上 | 合計金額 |
| ordered_at | timestamptz | NOT NULL、既定値は現在時刻 | 注文日時 |

### order_items(注文明細)

| 列 | 型 | 制約 | 説明 |
| --- | --- | --- | --- |
| order_id | integer | orders.id を参照 | 注文ID |
| product_id | integer | products.id を参照 | 商品ID |
| product_name | varchar(100) | NOT NULL | 注文した時点の商品名 |
| unit_price | integer | NOT NULL | 注文した時点の価格 |
| quantity | integer | NOT NULL、1〜99 | 数量 |

主キーは (order_id, product_id) の組み合わせ。

### admins(管理者)

| 列 | 型 | 制約 | 説明 |
| --- | --- | --- | --- |
| id | integer | 主キー、自動の連番 | 管理者ID |
| login_id | varchar(50) | NOT NULL、重複不可 | ログインID |
| password_hash | varchar(255) | NOT NULL | `password_hash()` で作ったハッシュ値 |
| failed_count | integer | NOT NULL、既定値0 | 連続ログイン失敗回数 |
| locked_until | timestamptz | NULL可 | ロック解除時刻(NULL ならロックなし) |

### 設計のポイント
- **金額は整数(円)で持つ。** 小数(float)で計算すると誤差が出るため。
- **入力チェックは PHP 側と DB 側の両方で行う(多層防御)。** DB の `CHECK` 制約は、範囲外の値を DB 自身が拒否するしくみ。PHP 側のチェックに漏れがあっても、おかしな値は保存されない。
- **注文明細には、注文した時点の商品名と価格をコピーして残す。** あとで商品を変更しても、過去の注文は変わらない。

## 2. 在庫減算と二重注文の防止

### 注文確定の処理(1つのトランザクション)

トランザクションは、複数の処理を「全部成功」か「全部取り消し」のどちらかにするしくみ。注文確定は次の順で進める。

1. `BEGIN`
2. カートの商品を ID の小さい順に、次の SQL で在庫を減らす。
   `UPDATE products SET stock = stock - :qty WHERE id = :id AND stock >= :need RETURNING name, price`
   更新された行が0件なら在庫不足なので、`ROLLBACK`(取り消し)して理由を表示する。
   (本物のプリペアでは同じ名前のプレースホルダーを2回使えないため、`:qty` と `:need` に分ける。値は同じ)
3. `RETURNING` で受け取った価格で合計金額を計算し、`orders` と `order_items` に INSERT する。
   合計が確認画面に表示した金額と違えば `ROLLBACK` し、「価格が変わりました」と表示する(ステップ7で追加)。
4. `COMMIT`。途中で例外が起きたら `ROLLBACK` してから例外を投げ直す。

実装は `src/order.php` の `place_order()`(ステップ7で追加)。

- 「在庫の確認」と「在庫の減算」を1文で同時に行うので、同時に注文が来ても在庫がマイナスにならない。
- ID の順に処理するのは、2つの注文が互いのロックを待ち続ける「デッドロック」を避けるため。
- 代わりの方法として、`SELECT ... FOR UPDATE` で行をロックしてから減らすやり方もある。SQL 文が増えるので採用しない。

### 二重注文の防止
- 注文確認画面を表示するときに、使い捨ての「注文トークン」をセッションに保存する。確定時にトークンを確認し、すぐに消す。2回目の送信はトークンが無いので、注文されない。
- PHP のセッションは、同じ利用者からのリクエストを1つずつ順番に処理する(ファイルロックのため)。2回目のリクエストが1回目の処理中に割り込むことはない。
- 確定後は完了画面へリダイレクトする(PRG パターン)。完了画面で再読み込みしても、もう一度送信されない。
- 注文番号はセッション(`last_order_id`)経由で完了画面に渡し、**次の注文まで残す**(ステップ7で変更。当初は「表示したら消す」)。理由: ボタンを2回押すと、ブラウザは2回目の応答だけを表示する。2回目の送信はトークンが無いので、直前の注文の完了画面へ移動させ、同じ注文番号を見せる。番号は本人のセッションにしかないので、他人には見えない。
- 確認画面を表示したときのカートと合計金額をセッション(`checkout_snapshot`)に控え、確定時にカートが変わっていたら確定しない。

## 3. 画面とファイルの構成

```
tenori/
├── public/                ← ドキュメントルート。ブラウザから開けるのはここだけ
│   ├── index.php          商品一覧
│   ├── cart.php           カート(表示+追加・数量変更・削除のPOST)
│   ├── checkout.php       注文確認(購入者名の入力+確定のPOST)
│   ├── complete.php       注文完了(注文番号を表示)
│   ├── admin/
│   │   ├── login.php      管理者ログイン
│   │   ├── logout.php     ログアウト(POSTのみ受け付ける)
│   │   └── index.php      管理画面(商品登録+在庫変更)
│   ├── css/style.css
│   └── images/products/   商品画像
├── src/                   ← ブラウザから開けない場所
│   ├── bootstrap.php      共通の初期処理(.env読込・エラー設定・セッション開始)
│   ├── db.php             DB接続(PDO)
│   ├── security.php       h()エスケープ・CSRFトークン
│   ├── auth.php           ログイン・ロック・ログインの必須確認・ログアウト(ステップ8)
│   ├── cart.php           カートの操作
│   ├── validation.php     入力チェック
│   ├── flash.php          フラッシュメッセージ(ステップ6で追加)
│   ├── order.php          注文トークン・購入者名の検証・注文の確定(ステップ7で追加)
│   ├── admin.php          商品の登録・在庫数の変更・画像の一覧(ステップ9で追加)
│   └── templates/         header.php / footer.php
├── sql/
│   ├── schema.sql         テーブル定義
│   └── seed.sql           商品の初期データ(ステップ4)
├── scripts/
│   ├── check_db.php       DB 接続の確認(ステップ3)
│   └── create_admin.php   管理者を作るコマンド(ターミナルから実行)
├── tests/                 受け入れテスト。bash + curl(ステップ10で追加。tests/lib.sh に使い方)
├── logs/                  エラーログ(Gitには入れない)
├── .env.example           設定のひな形(コミットする)
├── README.md              概要・動かし方・セキュリティ対策の説明(ステップ10)
└── docs/                  要件・設計・テスト結果(test-checklist.md)
```

| 画面(requirements.md) | ファイル |
| --- | --- |
| 商品一覧 | public/index.php |
| カート | public/cart.php |
| 注文確認 | public/checkout.php |
| 注文完了 | public/complete.php |
| 管理者ログイン | public/admin/login.php(ログアウトは public/admin/logout.php) |
| 管理画面 | public/admin/index.php |

- **1画面=1ファイルの構成にする。** URL とファイルが1対1で対応するので、追いやすい。すべてのリクエストを1つのファイルで受けて振り分ける「フロントコントローラー」方式は、今回の規模では過剰なので採用しない。
- **ログアウトは POST だけ受け付け、CSRF トークンも確認する。** GET で受け付けると、他サイトに置いたリンクや画像で勝手にログアウトさせられるため。ログアウト時はセッションを破棄し、Cookie も消す。
- **開発用の Web サーバー:** PHP に付いている簡易サーバーを使う(`php -S localhost:8000 -t public`)。追加インストールも sudo も要らない。`-t public` を指定するので、`src/` などは URL では開けない。
- **管理者は画面からは登録しない。** `scripts/create_admin.php` をターミナルから実行して作る。

## 4. 画像ファイル名の決め方

- 形式: `英小文字の名前-2桁の番号.拡張子`(例: `knit-mitten-01.jpg`、`wood-spoon-02.jpg`)
- 使える文字: 英小文字・数字・ハイフン。拡張子は `.jpg`・`.png`・`.svg`
  (正規表現: `^[a-z0-9]+(-[a-z0-9]+)*\.(jpg|png|svg)$`)
- 推奨サイズ: 800×800px の正方形、1枚200KB以下

### SVG の扱い(ステップ4で追加)
- **SVG は第1弾の仮画像だけに使う。本物の写真に替えるとき、またはアップロード機能を作るときは、SVG を許可から外す**(拡張子のリストと正規表現から `svg` を消す)。
- 理由: SVG は画像だがテキストで書かれていて、中に JavaScript を書ける。いまは自分たちが作ったファイルだけを置き、`<img>` タグで表示する(`<img>` の中の SVG ではスクリプトが動かない)ので危険はない。しかし、外から来たファイルを受け付けるようになると XSS の入口になりうる。
- 仮画像の内容: 背景色の正方形の中央に商品名、右下に「仮画像」と書く。
- 仮画像を選んだ理由: 画像を作る PHP 拡張(GD)や変換コマンドが入っておらず、追加インストールなしで作れるため。
- 置き場所: `public/images/products/`
- 商品IDをファイル名に使わない理由: 管理画面では画像を選んでから商品を登録するので、その時点では商品IDが決まっていないため。
- 管理画面で選ばれた画像の確認: サーバー側で `public/images/products/` のファイル一覧を取り、送られたファイル名が一覧にあるときだけ受け付ける。`../` などで別の場所を指定する攻撃(パストラバーサル)を防ぐため。

## 5. 設定ファイル(.env)

- `.env.example` をコピーして `.env` を作り、値を書き換える。`.env` は Git にコミットしない。
- 読み込みは PHP 標準の `parse_ini_file($path, false, INI_SCANNER_RAW)` で行う。phpdotenv というライブラリもあるが、Composer(PHP のパッケージ管理ツール)が必要になるので使わない。
- **値は必ずダブルクォートで囲む。** 囲まないと `;` 以降がコメント扱いになり、パスワードが途中で切れる。
- **`INI_SCANNER_RAW` を指定する理由:** 指定しないと `${...}` が環境変数に置き換えられたり、`\` が特別扱いされたりして、書いた値と違う値になることがある。RAW なら、クォートの中身がそのまま値になる。
- 値の中にダブルクォート `"` は使わない。

| キー | 説明 |
| --- | --- |
| DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASSWORD | データベース接続情報 |
| SESSION_COOKIE_SECURE | セッションCookieに Secure 属性を付けるか(`"1"` / `"0"`)。開発環境は http なので `"0"` |

確認結果(ステップ2で実施): 次の内容のファイルを `parse_ini_file` で読んだ。

```
A="p@ss;w#rd!=&|~^()[]{}?*:,.<>/'%"
B=p@ss;word
C="a${HOME}b"
E="a\\b"
```

| キー | 通常モード | INI_SCANNER_RAW |
| --- | --- | --- |
| A(クォートあり) | 記号がすべてそのまま読める | 同左 |
| B(クォートなし) | `p@ss`(`;` 以降が消える) | 同左 |
| C | `a/home/bb`(`${HOME}` が置き換わる) | `a${HOME}b`(そのまま) |
| E | `a\b`(`\` が1つ消える) | `a\\b`(そのまま) |

## 6. セキュリティ要件の実現方法

| 要件 | 実現方法 |
| --- | --- |
| SQLインジェクション | PDO のプリペアドステートメントだけを使う。`PDO::ATTR_EMULATE_PREPARES=false`(本物のプリペア)、`PDO::ATTR_ERRMODE=ERRMODE_EXCEPTION`(エラー時に例外) |
| XSS | 画面に出す値はすべて `h()`(`htmlspecialchars($s, ENT_QUOTES, 'UTF-8')`)を通す |
| CSRF | セッションごとに `random_bytes(32)` でトークンを作り、状態を変える POST のたびに `hash_equals` で照合する |
| 入力値の検証 | 数値・文字数・範囲を `src/validation.php` でサーバー側で確認する。文字数は `mb_strlen` で数える |
| パスワード | `password_hash()` で保存し、`password_verify()` で確認する |
| ログイン試行の制限 | 5回失敗で15分ロック(`failed_count` / `locked_until`)。成功したら失敗回数を0に戻す |
| ログイン失敗時の表示 | ID 違い・パスワード違い・ロック中のどれでも同じ文言にする(「ログインIDまたはパスワードが違うか、一時的にログインできません」)。存在する ID かどうかを推測させないため |
| セッション | ログイン成功時に `session_regenerate_id(true)`。Cookie に `HttpOnly`・`SameSite=Lax` を付け、`session.use_strict_mode=1` にする。`Secure` は `.env` で切り替える |
| 認証・認可 | 管理画面の各ファイルの先頭で `require_admin()` を呼ぶ。未ログインならログイン画面へリダイレクトする |
| エラー情報 | `display_errors=0`。詳細は `logs/app.log` に記録し、画面には「エラーが発生しました」とだけ出す |
| ファイル | 画像アップロードは作らない。公開不要なファイルは `public/` の外に置く |
| 機密情報 | `.env` で読み込み、Git にコミットしない |

## 7. セッションとカート(ステップ6で追加)

### セッションの設定(`src/bootstrap.php`。Web からのアクセスのときだけ開始)

| 設定 | 値 | 理由 |
| --- | --- | --- |
| `session.use_strict_mode` | 1 | サーバーが発行していない ID を受け付けない(セッション固定攻撃の対策) |
| `session.use_only_cookies` | 1 | セッション ID を URL に載せない |
| セッション名 | `TENORISESSID` | 初期値の `PHPSESSID` だと PHP を使っていることが分かるため |
| Cookie の有効期限 | 0 | ブラウザを閉じたら消える |
| `HttpOnly` | 付ける | JavaScript から Cookie を読めないようにする |
| `SameSite` | Lax | 他サイトからの POST に Cookie を付けない(CSRF 対策をもう一段重ねる) |
| `Secure` | `.env` の `SESSION_COOKIE_SECURE` | 開発中は http なので `"0"` |

- Ubuntu の初期設定では、24分間操作のないセッションファイルは cron で削除される(`session.gc_maxlifetime=1440`)。変えるには php.ini の変更が必要なので、第1弾ではそのままにする。

### CSRF トークン(`src/security.php`)
- セッションごとに1つ(`random_bytes(32)` を16進数にした64文字)。ブラウザの「戻る」でフォームが使えなくならないようにするため。
- 状態を変える POST の最初に `verify_csrf()` を呼ぶ。一致しなければ 400 を返して止め、ログに記録する。

### カート
- セッションには `$_SESSION['cart'] = [商品ID => 数量]` だけを持つ。
- 商品一覧の「カートに入れる」は1回押すと1個増える。数量はカート画面で変える。
- 数量は1〜(在庫数と99の小さいほう)の整数だけ受け付ける。
- 価格・商品名は、表示のたびに DB から読み直して小計・合計を計算する。ブラウザから価格を受け取らない。
- カートに入れたあとで在庫が減っていたら、表示のときに数量を在庫数まで減らしてお知らせを出す。在庫が0になった商品はカートから外す。
- POST のあとは必ず `cart.php` に 303 でリダイレクトし(PRG パターン)、結果はフラッシュメッセージで1回だけ表示する。

## 8. 管理者ログイン(ステップ8で追加)

### 管理者の作成
- `php scripts/create_admin.php` をターミナルで実行する。パスワードは引数で渡さず、実行中に入力する(引数はシェルの履歴や `ps` に残るため)。入力した文字は画面に出さない(`stty -echo`)。
- ログインID: 英数字と `_` の3〜50文字。パスワード: 12文字以上、72バイト以内(bcrypt は先頭72バイトしか使わないため)。
- `password_hash($pw, PASSWORD_DEFAULT)` で保存する(PHP 8.3 では bcrypt、cost 10)。

### ログインの処理(`src/auth.php` の `admin_login()`)
1. ログインIDで検索する。ロック中かどうかは DB の時刻(`locked_until > now()`)で判定する。
2. IDが無いときも、ダミーのハッシュ(`DUMMY_PASSWORD_HASH`、あらかじめ作った値)で `password_verify` を実行する。
3. ロック中は、パスワードが正しくても失敗。回数は数えない。
4. 失敗したら1つの UPDATE 文で回数を増やし、5回目で `locked_until = now() + 15分`、`failed_count = 0` にする。
5. 成功したら回数とロックを解除し、`session_regenerate_id(true)`、CSRF トークンを作り直し、`$_SESSION['admin_id']` を保存する。必要なら `password_needs_rehash` でハッシュを作り直す。
6. 画面の文言は、ID違い・パスワード違い・ロック中のどれでも同じ。ログには理由とログインIDを記録する(パスワードは記録しない。IDは `json_encode` して改行による行の偽造を防ぐ)。

### 応答時間をそろえる
- ステップ8のテストで、パスワード違い(失敗回数を DB に書き込む)が、存在しないIDより約28ms遅いことが分かった(コミット時のディスク書き込み待ち。`synchronous_commit = on`)。時間差からIDの存在を推測されるおそれがある。
- 対策: ログインに失敗したときは、処理を始めてから0.5秒(`LOGIN_FAILURE_MIN_SECONDS`)たつまで待ってから応答する。成功したときは待たない。対策後はどちらも中央値 0.501 秒。

### ログイン必須の確認とログアウト
- 管理画面の先頭で `require_admin()` を呼ぶ。未ログインなら `/admin/login.php` へ 303。`Cache-Control: no-store` を付け、ログアウト後に「戻る」で管理画面が出ないようにする。
- ログアウトは POST と CSRF トークンが必要(GET は 405)。`$_SESSION` を空にし、Cookie を削除し、`session_destroy()` する。同じブラウザのカートも消える。

### 第1弾では対応しない制限
- ロックはログインIDごと。多数のIDを順に試す攻撃(パスワードスプレー)や、IPアドレスごとの制限には対応しない。
- 24分間操作がないと、ログイン状態もセッションごと消える(Ubuntu の初期設定)。

## 9. 管理画面(ステップ9で追加)

- `public/admin/index.php` 1画面に「商品の一覧と在庫数の変更」と「商品の登録」を置く。先頭で `require_admin()`、POST では次に `verify_csrf()`。
- 入力の検証(サーバー側。処理は `src/admin.php`):

| 項目 | ルール |
| --- | --- |
| 商品名 | `validate_text()`: 前後の空白(全角も)を除いて1〜100文字、制御文字は不可 |
| 価格 | `validate_int()`: 1〜1,000,000の整数 |
| 在庫数 | `validate_int()`: 0〜9,999の整数 |
| 画像 | `public/images/products/` にあり、4章の正規表現に合うファイル名と完全に一致するものだけ(`in_array(..., true)`) |

- 登録で入力エラーがあれば、リダイレクトせずに入力値を残して理由を表示する。成功したら PRG。
- 購入者名の検証(ステップ7)も同じ `validate_text()` を使う(ステップ9で共通化)。
- **在庫数の変更は楽観的ロック**: 画面に表示した在庫数(`shown_stock`)も送り、`UPDATE products SET stock = :new_stock WHERE id = :id AND stock = :shown_stock` で更新する。0件なら、その間にお客さんの注文などで在庫が変わっているので更新せず、現在の在庫数を知らせる。理由: 値をそのまま書き込むと、管理者が見ていない間の減少分を上書きしてしまうため(例: 表示5 → お客さんが1つ買って4 → 管理者が「5個入荷で10」と入力 → 本当は9)。
- 価格の変更や商品の削除は、要件にないので作らない。

## 10. 公開デモ(ステップ11で追加)

公開先は Render(Docker、無料プラン)と Neon(PostgreSQL 16)。Neon への接続・テーブル作成・管理者の作成、GitHub への push、Render の設定は開発者が行う(Claude Code は本番に接続しない)。

### 設定の読み込み(`src/bootstrap.php` の `load_config()`)
次の順で、**どこか1か所だけ**から読む(混ぜると、どの値が使われたか分かりにくくなるため)。

1. 環境変数 `ENV_FILE` があれば、そのファイル(例: `ENV_FILE=.env.neon php scripts/create_admin.php` で、手元から Neon に管理者を作る)
2. `.env` があれば `.env`(第1弾の手元の開発は、今までどおりこれ)
3. どちらもなければ環境変数(公開デモのコンテナ)。決まったキーだけを `getenv()` で読み、必須のキーがなければ止める

なくてもよいキー(ないときは第1弾と同じ動き):

| キー | 公開版の値 | 意味 |
| --- | --- | --- |
| `DB_SSLMODE` | `verify-full` | DB との通信を暗号化し、証明書で接続先(ホスト名も)が本物か確かめる。許すのは `disable` `require` `verify-ca` `verify-full` だけ |
| `DB_SSLROOTCERT` | `/etc/ssl/certs/ca-certificates.crt` | 証明書を確かめるための、信頼できる発行元の一覧。`sslrootcert=system` は libpq 16 以降が必要なので、ファイルのパスで指定する |
| `LOG_DESTINATION` | `stderr` | ログの書き先。`file`(`logs/app.log`)か `stderr`(Render の画面で見られる。コンテナのファイルは再起動で消えるため) |
| `DEMO_MODE` | `1` | 在庫対策と、デモであることの案内を有効にする |
| `DEMO_ORDER_TTL_HOURS` | `1` | 注文を取り消すまでの時間(1〜720) |

Neon へは pooler ではなく**直接接続**を使う。pooler はトランザクション単位で接続を使い回すので、本物のプリペアドステートメント(`EMULATE_PREPARES=false`)と組み合わせると問題が起きるおそれがあるため。

### コンテナ(`Dockerfile`)
- `php:8.3-apache`(公式)。開発用の `php -S` は公開ネットワーク向けではないため。php-fpm + nginx は2つのプログラムを動かす設定が要り、この規模には過剰。
- `pdo_pgsql` を追加。`php.ini-production` を土台に `expose_php=Off`、`display_errors=Off`、`log_errors=On`。
- Apache: ドキュメントルートは `public/`、`Options -Indexes`、`AllowOverride None`、`ServerTokens Prod`、`ServerSignature Off`、`TraceEnable Off`。待ち受けるポートは環境変数 `PORT`(既定 10000、Render が渡す)。
- イメージに入れるのは `public/` と `src/` だけ。`.dockerignore` で `.env`・`.env.*`・`.git`・`tests` などを送らない。
- 公開版は `SESSION_COOKIE_SECURE=1`。Render は HTTPS で受けて内側で HTTP で転送するが、`Secure` はブラウザへの指示(HTTPS のときだけ送る)なので、そのまま働く。
- セッションはコンテナの中のファイル。再起動・再デプロイ・無料プランの停止(15分アクセスがないと停止)で、カートやログイン状態は消える。

### 在庫対策(`src/demo.php`)
見に来た人の注文で在庫がなくなったままにならないよう、`DEMO_MODE=1` のときだけ、商品一覧を開いたついでに「`DEMO_ORDER_TTL_HOURS` 時間より前の注文」を取り消し、数量を在庫に足し戻す。

- 1つのトランザクションで、古い注文の `order_items` を `DELETE ... RETURNING` し、商品ごとの合計を `LEAST(stock + 合計, 9999)` で在庫に足す。そのあと明細のなくなった古い注文を消す。
- 同時に呼ばれても二重に足さない: 先に動いたほうが明細の行を消してロックし、後から動いたほうは待ったあとで行が消えていることに気づいて何もしない(READ COMMITTED)。
- 古い注文がないときは、読むだけで書き込みのトランザクションを始めない。
- テーブルの変更は不要。初期データを2か所に持たない。管理者が変えた在庫はそのまま残る。
- 利用者に隠さないよう、ヘッダーの下に「デモサイトです。注文は1時間後に取り消され、在庫が戻ります。お名前は架空のものを入れてください。」と出す。
- 選ばなかった案: GitHub Actions で定期的に初期化(Neon のパスワードを GitHub にも預ける必要がある)、管理画面から手動で戻す(気づくまで売り切れのまま)。

### テスト
- `tests/run_all.sh`: 第1弾のテスト(`.env` を使う手元の動き。`DEMO_MODE` はオフ)。
- `tests/test_container.sh`: Dockerfile からイメージを作り、手元の DB につないで、ヘッダー・`public/` の外・Cookie・エラー表示・SSL の検証を確かめ、デモモードで `tests/test_demo.sh` を実行する(podman が必要)。**開発者のPCでは未実行**(イメージを作る途中でPCが固まったため)。コンテナの動きは公開後に Render の URL に curl で確かめる(README「公開後の確認」)。
- `tests/test_demo.sh` は、`DEMO_MODE=1` の設定ファイルを `ENV_FILE` で渡した簡易サーバーに対して実行し、合格した。
