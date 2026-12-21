-- tenori テーブル定義(第1弾)
-- 設計の説明は docs/design.md を参照
-- ステップ2では作成のみ。実際にデータベースへ流すのはステップ3で行う

-- 商品
CREATE TABLE products (
  id          integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,           -- 自動の連番
  name        varchar(100) NOT NULL,
  price       integer      NOT NULL CHECK (price BETWEEN 1 AND 1000000),   -- 税込・円
  stock       integer      NOT NULL CHECK (stock BETWEEN 0 AND 9999),
  image_file  varchar(100) NOT NULL,                                       -- public/images/products/ 内のファイル名
  created_at  timestamptz  NOT NULL DEFAULT now()
);

-- 注文
CREATE TABLE orders (
  id             integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,        -- 注文番号として表示する
  customer_name  varchar(50) NOT NULL,                                     -- 架空の購入者名
  total_amount   integer     NOT NULL CHECK (total_amount >= 0),
  ordered_at     timestamptz NOT NULL DEFAULT now()
);

-- 注文明細
CREATE TABLE order_items (
  order_id      integer      NOT NULL REFERENCES orders(id),
  product_id    integer      NOT NULL REFERENCES products(id),
  product_name  varchar(100) NOT NULL,                                     -- 注文した時点の商品名
  unit_price    integer      NOT NULL,                                     -- 注文した時点の価格
  quantity      integer      NOT NULL CHECK (quantity BETWEEN 1 AND 99),
  PRIMARY KEY (order_id, product_id)
);

-- 管理者
CREATE TABLE admins (
  id             integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  login_id       varchar(50)  NOT NULL UNIQUE,
  password_hash  varchar(255) NOT NULL,                                    -- password_hash() の結果
  failed_count   integer      NOT NULL DEFAULT 0,
  locked_until   timestamptz                                               -- NULL ならロックされていない
);
