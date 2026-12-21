# tenori 受け入れテスト チェックリスト(第1弾)

最終実行: 2026-12-21 / 開発ステップ10 / 前提: [requirements.md](requirements.md)、[design.md](design.md)

## 実行方法と結果

```
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public   # 1つ目のターミナル
bash tests/run_all.sh                                      # 2つ目のターミナル
```

| テスト | 内容 | 結果 |
| --- | --- | --- |
| `tests/test_public.sh` | 公開範囲、応答ヘッダー、セッション Cookie、ソースコードの確認 | OK 24 / NG 0 |
| `tests/test_products.sh` | 商品一覧(ステップ11でデモの案内の確認を1件追加) | OK 29 / NG 0 |
| `tests/test_cart.sh` | ショッピングカート | OK 33 / NG 0 |
| `tests/test_order.sh` | 模擬注文(同時アクセスを含む) | OK 50 / NG 0 |
| `tests/test_login.sh` | 管理者ログイン | OK 34 / NG 0 |
| `tests/test_admin.sh` | 管理画面 | OK 58 / NG 0 |
| 合計 | | **OK 228 / NG 0** |

- テストは自分で後片付けをする。テスト中に増えた注文・商品を消し、連番・価格・在庫を元に戻し、テスト用の管理者 `test_admin` を消す。テスト前からある注文や管理者には触れない。
- `test_admin` のパスワードは実行のたびにランダムに作り、一時フォルダ(権限700)にだけ置いて、終了時に消す。curl には `password@ファイル` で渡すので、プロセス一覧(`ps`)にも出ない。
- 1回目の実行では、`test_public.sh` の「<?= の出力」の判定がテスト側の誤りで NG になった(安全な三項演算子 `<?= $m['type'] === 'error' ? 'error' : 'info' ?>` を、条件に `'` を含むために安全と判定できなかった)。判定を直し、安全でない例(`<?= $name ?>` など)はきちんと NG になることを確かめてから、全体をやり直した。

## 受け入れ基準

| # | 受け入れ基準(requirements.md) | 確認方法 | 結果 |
| --- | --- | --- | --- |
| **商品一覧** | | | |
| 1 | 販売中の商品が、商品名・価格(税込)・在庫状況・画像つきで表示される | test_products: DB の全商品について、名前・カンマ区切りの価格と「(税込)」・画像の src・画像の配信(200)を確認 | OK |
| 2 | 在庫0の商品には「売り切れ」と表示される | test_products: 「売り切れ」の札の数 = 在庫0の商品数、カートボタンの数 = 在庫ありの商品数 | OK |
| **ショッピングカート** | | | |
| 3 | ページを移動しても中身が保たれる(セッションに商品IDと数量だけ) | test_cart: 一覧に移動してからカートを開く。セッションファイルの中身が `csrf_token` と `cart|a:1:{i:1;i:1;}` だけ | OK |
| 4 | 数量の変更と削除ができる | test_cart | OK |
| 5 | 在庫数より多い数量は入れられない | test_cart: 在庫1の商品を2回入れる、数量に在庫+1を入れる | OK |
| 6 | 価格はブラウザから受け取らず、表示のたびに DB の値で計算する | test_cart: `price=1&subtotal=1&total=1` を送っても DB の価格。DB の価格を変えると次の表示から反映 | OK |
| 7 | 在庫0の商品はカートに入れられない | test_cart: ボタンを使わず POST を直接送っても断る。test_products: ボタンが出ない | OK |
| **模擬注文** | | | |
| 8 | 架空の購入者情報を入力して注文を確定できる | test_order | OK |
| 9 | 確定時に在庫が足りなければ確定せず、理由を表示する | test_order: 確認画面のあとで在庫を減らす / 5人が在庫1の商品を同時に確定 | OK |
| 10 | 確定すると注文番号が表示され、カートが空になり、在庫が減る | test_order: 6桁の注文番号、カートが空、在庫 5→3・12→11、order_items に注文時点の名前と価格 | OK |
| 11 | 確定ボタンを2回押しても注文が2件にならない | test_order: 同じトークンで POST を2本同時に送る → 注文は1件、2本とも完了画面へ | OK |
| 12 | 注文確定と在庫減算は、片方だけ成功しない | test_order: 2商品のうち2つ目が在庫不足 → 注文なし、1つ目の在庫も減らない | OK |
| 13 | 同時に注文しても在庫がマイナスにならない(設計 2章) | test_order: 5人同時 → 成功1人・在庫0。サーバーが本当に同時に処理していることも確認(2本で0.9秒未満) | OK |
| **管理者ログイン** | | | |
| 14 | 正しい ID とパスワードでのみログインできる | test_login | OK |
| 15 | ID とパスワードのどちらが違ったかは表示しない | test_login: ID違い・パスワード違い・ロック中の HTML が(入力欄とトークン以外)一致。応答時間の差も10ms未満 | OK |
| 16 | 一定回数失敗するとしばらくログインできなくなる | test_login: 5回で約15分ロック、ロック中は正しいパスワードでも失敗、切れたらログインできる | OK |
| 17 | 未ログインで管理画面の URL を開くとログイン画面に移る | test_login、test_admin(POST でも何も変わらない) | OK |
| **管理画面** | | | |
| 18 | 商品名・価格・在庫数・画像(用意済みから選択)で商品を登録できる | test_admin: 登録 → 一覧に表示 → カートに入れられる。在庫0で登録すると売り切れ | OK |
| 19 | 商品ごとに在庫数を変更できる | test_admin。表示後に在庫が変わっていたら上書きしない(楽観的ロック) | OK |
| 20 | 範囲外の値は登録されず、理由が表示される | test_admin: 価格 -1/0/1000001/abc/1.5/空、在庫 -1/10000/abc/1.5/空、商品名 空/101文字/改行、画像 `../../src/db.php` など | OK |

## セキュリティ要件

| 項目 | 確認方法 | 結果 |
| --- | --- | --- |
| SQLインジェクション | test_public: `src` `public` `scripts` に `->query(` `->exec(` が無い(すべて `prepare()`)。PDO は `EMULATE_PREPARES=false` | OK |
| XSS | test_public: `<?=` の出力はすべて `h()` / `csrf_field()` / 固定文字列だけ。test_admin・test_order: `<script>` 入りの商品名・購入者名が、管理画面・商品一覧・カート・完了画面でエスケープされる | OK |
| CSRF | test_cart・test_order・test_login・test_admin: トークンなし・違うトークン・他人のトークンは 400 で、何も変わらない | OK |
| 入力値の検証 | test_cart・test_order・test_admin: 数値・文字数・範囲・制御文字・不正な UTF-8・配列での送信 | OK |
| パスワード | ステップ8: `portfolio_admin` の `password_hash` は `$2y$10$` で始まる60文字(bcrypt)。test_login: パスワードがログに書かれない | OK |
| 認証・認可 | test_login・test_admin | OK |
| ログイン試行の制限 | test_login | OK |
| セッション管理 | test_public: Cookie に `HttpOnly`・`SameSite=Lax`、名前は `TENORISESSID`、strict mode。test_login: ログインでセッションIDが変わり、古いIDは使えない。ログアウトでセッションファイルと Cookie が消える | OK |
| エラー情報 | test_public: `display_errors` を0にしている。画面とログの実際の動き(画面は「エラーが発生しました」だけ、詳細は `logs/app.log`)は、ステップ3のテスト5で確認(エラーを起こすには一時ページが必要なため、総合テストでは再実行していない) | OK(ステップ3) |
| ファイル | test_public: `.env` `src/` `sql/` `logs/` `.git/` `docs/` `scripts/` `tests/` が、`../` を使っても 404。画像アップロードは作っていない | OK |
| 機密情報 | `git ls-files` に `.env` と `.log` が無い。`git log --all -- .env` は0件(一度もコミットされていない)。`.env.example` には値を入れていない | OK |

## 見た目(ブラウザで目で確認)

| 画面 | URL | 結果 |
| --- | --- | --- |
| 商品一覧 | http://localhost:8000/ | OK(2026-12-21、開発者がブラウザで確認) |
| カート | http://localhost:8000/cart.php | OK(2026-12-21、開発者がブラウザで確認) |
| 注文確認 | http://localhost:8000/checkout.php | OK(2026-12-21、開発者がブラウザで確認) |
| 注文完了 | http://localhost:8000/complete.php | OK(2026-12-21、開発者がブラウザで確認) |
| 管理者ログイン | http://localhost:8000/admin/login.php | OK(2026-12-21、開発者がブラウザで確認) |
| 管理画面 | http://localhost:8000/admin/ | OK(2026-12-21、開発者がブラウザで確認) |

見た目の確認で作った模擬注文2件は、確認のあとで削除した(注文した数量を在庫に足し戻し、`TRUNCATE order_items, orders RESTART IDENTITY`)。在庫は seed.sql と同じ値に戻っている。

## 公開デモの準備(ステップ11)

### 設定の読み込み(ターミナルで確認)

| 確認 | 結果 |
| --- | --- |
| `.env` があるときは、でたらめな環境変数(存在しないホスト・`DEMO_MODE=1`・`LOG_DESTINATION=stderr`)を渡しても `.env` の値で動く(`接続OK`、`demo_mode()` は false、ログは `logs/app.log`) | OK |
| `ENV_FILE` で指定したファイルを読む。ファイルがなければ止まる | OK |
| `.env` がないときは環境変数から読む。必須のキーがなければ止まる。関係のない環境変数は取り込まない | OK |
| `DB_SSLMODE=require` で接続、`verify-full` は手元の自己署名の証明書を拒否(`certificate verify failed`)。おかしな値は拒否 | OK |

### 在庫対策(`tests/test_demo.sh`)

`DEMO_MODE=1` の一時設定ファイルを `ENV_FILE` で渡した簡易サーバー(`PHP_CLI_SERVER_WORKERS=4`、ポート 8001)に対して実行した。

```
BASE_URL=http://localhost:8001 bash tests/test_demo.sh
```

| 確認 | 結果 |
| --- | --- |
| デモの案内を表示 | OK |
| 1時間より前の注文は取り消され、在庫が戻る。新しい注文は残る | OK |
| 同時に5人が商品一覧を開いても、在庫は1回しか戻らない(サーバーログで、複数のワーカーが同時に処理したことを確認) | OK |
| 在庫は上限 9,999 を超えない | OK |
| 合計 | **OK 14 / NG 0** |

### コンテナ(`tests/test_container.sh`)

**手元のPCでは未実行。** podman でイメージを作っている途中で PC が固まり、再起動が必要になったため、手元でのコンテナのテストは行わないことにした。テストのスクリプトはリポジトリに残す。

そのため、Dockerfile が正しく動くこと(ヘッダーにバージョンを出さない、`public/` の外を開けない、Cookie の `Secure`、エラーを画面に出さない)は、公開後に Render の URL に対して curl で確かめる(README「公開後の確認」)。
