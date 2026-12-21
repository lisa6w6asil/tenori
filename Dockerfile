# tenori 公開デモ用のコンテナ(Render の Docker で動かす。ステップ11)
#
# 公式の PHP 8.3 + Apache のイメージを使う。
# 開発で使っている簡易サーバー(php -S)は、PHP の公式ドキュメントで「公開ネットワークでは使わない」とされているため。
# 取得元を省略せずに書く(Docker Hub の公式イメージ)。podman でも取得元を迷わないため
FROM docker.io/library/php:8.3-apache

# pdo_pgsql(PDO で PostgreSQL に接続する拡張)を入れる。libpq-dev はビルドに必要
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && rm -rf /var/lib/apt/lists/*

# php.ini: 本番用の設定(php.ini-production)を土台にし、tenori 用の設定を足す
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-tenori.ini"

# Apache: 公開するのは public/ だけ。バージョンを出さない。待ち受けるポートは環境変数 PORT
COPY docker/apache-site.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache-security.conf /etc/apache2/conf-available/zz-tenori-security.conf
RUN a2enconf zz-tenori-security \
 && sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf

# Render は PORT を渡してくる。渡されないときは 10000
ENV PORT=10000
# ログはコンテナの標準エラーへ(Render の画面で見られる)
ENV LOG_DESTINATION=stderr

# アプリ本体。public/ と src/ だけを入れる(.env・tests・docs などは .dockerignore でも除外)
WORKDIR /var/www/html
COPY src/ /var/www/html/src/
COPY public/ /var/www/html/public/

EXPOSE 10000
