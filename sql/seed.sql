-- tenori 商品の初期データ(第1弾、ステップ4)
-- products が空のときだけ登録する。2回実行しても重複しない(2回目は INSERT 0 0)。
-- 実行: psql -h 127.0.0.1 -U tenori -d tenori -v ON_ERROR_STOP=1 -f sql/seed.sql

INSERT INTO products (name, price, stock, image_file)
SELECT v.name, v.price, v.stock, v.image_file
  FROM (VALUES
    ('手編みミトン',     2800,  5, 'knit-mitten-01.svg'),
    ('木のスプーン',     1200, 12, 'wood-spoon-01.svg'),
    ('陶器のマグカップ', 3500,  3, 'ceramic-mug-01.svg'),
    ('刺しゅうハンカチ', 1500,  0, 'embroidered-handkerchief-01.svg'),  -- 在庫0: 売り切れ表示のテスト用
    ('革のキーケース',   4800,  1, 'leather-keycase-01.svg'),           -- 在庫1: 在庫上限のテスト用
    ('布のブックカバー', 2000,  8, 'fabric-bookcover-01.svg')
  ) AS v(name, price, stock, image_file)
 WHERE NOT EXISTS (SELECT 1 FROM products);
-- glass-earring-01.svg は商品に使わない(ステップ9で管理画面から登録するときに選ぶ用)
