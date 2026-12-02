#!/usr/bin/env bash
# Run on the disposable Ubuntu Actions runner with its preinstalled MySQL server.
set -euo pipefail
archive=${1:?Pass the built plugin ZIP}
site=$(mktemp -d)
cli="$site/wp-cli.phar"
root="$site/wordpress"
url=http://localhost:8088
mkdir "$root"

curl --fail --silent --show-error --location --retry 3 \
  https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar -o "$cli"
echo "9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161  $cli" | sha256sum --check
wp() { php "$cli" --path="$root" "$@"; }

sudo systemctl start mysql
MYSQL_PWD=root mysql -u root -e 'CREATE DATABASE read_with_care_ci'
wp core download --version=7.1.5
wp config create --dbname=read_with_care_ci --dbuser=root --dbpass=root --dbhost=127.0.0.1
wp core install --url="$url" --title='Read With Care CI' --admin_user=ci-admin \
  --admin_password="$(openssl rand -hex 24)" --admin_email=ci@example.invalid --skip-email
wp plugin install "$archive" --activate
wp plugin is-active read-with-care-content-warnings
wp rewrite structure '/%postname%/'

PHP_CLI_SERVER_WORKERS=4 php "$cli" --path="$root" server --host=localhost --port=8088 > "$site/server.log" 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true' EXIT
curl --fail --silent --show-error --retry 10 --retry-connrefused "$url/" -o /dev/null
status=0
for suite in regression security; do
  php "tests/$suite.php" "$root" --http || status=1
done
exit "$status"
