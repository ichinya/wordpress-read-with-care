#!/usr/bin/env bash
# Install and exercise the release in a disposable Apache/WordPress site.
set -euo pipefail
archive=${1:?Pass the built plugin ZIP}
work=$(mktemp -d)
cli="$work/wp-cli.phar"
project="read-with-care-${work##*.}"
compose=(docker compose -f tools/wordpress-ci.yml -p "${project,,}")
cleanup() {
  "${compose[@]}" down --volumes
  rm -f "$cli"
  rmdir "$work"
}
trap cleanup EXIT

curl --fail --silent --show-error --location --retry 3 \
  https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar -o "$cli"
echo "9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161  $cli" | sha256sum --check
"${compose[@]}" up --detach --wait --wait-timeout 240
run() { "${compose[@]}" exec -T wordpress "$@"; }
wp() { "${compose[@]}" exec -T --user www-data wordpress php /tmp/wp-cli.phar "$@"; }
run sh -c 'cat > /tmp/wp-cli.phar' < "$cli"
"${compose[@]}" cp "$archive" wordpress:/tmp/read-with-care.zip
run mkdir -p /tmp/read-with-care
"${compose[@]}" cp tests wordpress:/tmp/read-with-care/tests

wp core install --url=http://localhost --title='Read With Care CI' --admin_user=ci-admin \
  --admin_password="$(openssl rand -hex 24)" --admin_email=ci@example.invalid --skip-email
wp plugin install /tmp/read-with-care.zip --activate
wp plugin is-active read-with-care-content-warnings
wp rewrite structure '/%postname%/' --hard

status=0
for suite in regression security crawlers feeds; do
  run php "/tmp/read-with-care/tests/$suite.php" /var/www/html --http || status=1
done
wp language core install ru_RU
for locale in ru_RU en_US; do
  if [[ "$locale" == en_US ]]; then
    wp option delete WPLANG
  else
    wp option update WPLANG "$locale"
  fi
  run php /tmp/read-with-care/tests/localization.php /var/www/html "$locale" || status=1
done
if (( status )); then
  "${compose[@]}" logs --tail=75 wordpress
  run sh -c "test ! -f /tmp/read-with-care/artifacts/feed.txt || grep -Ei '^(HTTP/|Content-Type:)|<title>|<item>' /tmp/read-with-care/artifacts/feed.txt | head -40"
fi
exit "$status"
