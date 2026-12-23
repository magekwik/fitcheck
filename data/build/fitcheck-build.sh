#!/bin/sh
# FitCheck build check: installs this store on an empty database, switches to production mode,
# compiles it, deploys static content and loads the home page, the customer login and the admin
# login. Written by `fitcheck init --build`; the CI file next to it sets the versions.
# Docs: https://github.com/magekwik/fitcheck/blob/main/docs/build.md
#
# Settings (environment):
#   DB_HOST, SEARCH_HOST   database and OpenSearch hosts (required)
#   PHP_EXTENSIONS         extensions to install first, on an official php image (optional)
#   COMPOSER_MAJOR         Composer major version to install with them (default 2)
#   COMPOSER_AUTH          repo.magento.com keys and other credentials, as Composer reads them
#   MAGENTO_DIR            the Magento project folder, when it is not the repository root
set -eu

started=$(date +%s)
step() { printf '\n== %s (%ss)\n' "$1" "$(( $(date +%s) - started ))"; }
fail() { printf '\nFitCheck build check failed: %s\n' "$1"; exit 1; }

cd "${MAGENTO_DIR:-.}"

if [ -n "${PHP_EXTENSIONS:-}" ]; then
    step "PHP extensions"
    if command -v apt-get >/dev/null 2>&1; then
        apt-get -qq update >/dev/null && apt-get -qq install -y --no-install-recommends git unzip >/dev/null
    fi
    curl -sSLf -o /usr/local/bin/install-php-extensions \
        https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions
    chmod +x /usr/local/bin/install-php-extensions
    # shellcheck disable=SC2086
    install-php-extensions $PHP_EXTENSIONS "@composer-${COMPOSER_MAJOR:-2}" >/dev/null
fi
php -v | head -1
composer --version 2>/dev/null | head -1

step "Composer install"
[ -n "${COMPOSER_AUTH:-}" ] || unset COMPOSER_AUTH
composer install --no-interaction --no-progress --prefer-dist \
    || fail "composer install did not finish. If it asks for repo.magento.com, add your keys as the COMPOSER_AUTH secret (see the docs link above)."

magento() { php -d memory_limit=-1 bin/magento "$@"; }

step "Install on an empty database"
magento setup:install --base-url=http://127.0.0.1:8080/ \
    --db-host="$DB_HOST" --db-name=magento --db-user=magento --db-password=magento \
    --admin-firstname=Build --admin-lastname=Check --admin-email=build-check@example.com \
    --admin-user=build-check --admin-password=Build-check-2026 --backend-frontname=admin \
    --language=en_US --currency=USD --timezone=UTC --use-rewrites=1 --cleanup-database \
    --search-engine=opensearch --opensearch-host="$SEARCH_HOST" --opensearch-port=9200 \
    || fail "setup:install stopped. The message above names the module or patch that failed."

step "Production mode"
magento deploy:mode:set production --skip-compilation

step "Compile (setup:di:compile)"
magento setup:di:compile || fail "setup:di:compile stopped. The class it names has a constructor or plugin problem."

step "Static content (setup:static-content:deploy)"
magento setup:static-content:deploy -f --jobs="$(nproc 2>/dev/null || echo 2)" \
    || fail "setup:static-content:deploy stopped. The theme or file it names did not build."

step "Load pages"
cat > pub/fitcheck-router.php <<'PHP'
<?php
// Serves deployed static files and sends every other request to Magento, for PHP's built-in server.
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/static/(?:version\d+/)?(.+)$#', $path, $match) === 1) {
    $file = __DIR__ . '/static/' . $match[1];
    if (!is_file($file)) {
        http_response_code(404);
        return true;
    }
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}
if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
PHP
php -d memory_limit=-1 -S 127.0.0.1:8080 -t pub pub/fitcheck-router.php >var/fitcheck-server.log 2>&1 &
server=$!
sleep 2

broken=""
for url in / /customer/account/login/ /admin/; do
    code=$(curl -s -o var/fitcheck-page.html -w '%{http_code}' "http://127.0.0.1:8080$url" || echo 000)
    echo "$url: HTTP $code"
    [ "$code" = 200 ] || broken="$broken $url"
done
curl -s -o var/fitcheck-home.html http://127.0.0.1:8080/ || true
css=$(grep -o 'http://127.0.0.1:8080/static/[^"]*\.css' var/fitcheck-home.html | head -1 || true)
if [ -n "$css" ]; then
    code=$(curl -s -o /dev/null -w '%{http_code}' "$css" || echo 000)
    echo "${css#http://127.0.0.1:8080}: HTTP $code"
    [ "$code" = 200 ] || broken="$broken (stylesheet)"
else
    echo "The home page links no stylesheet."
    broken="$broken (stylesheet)"
fi
kill "$server" 2>/dev/null || true
rm -f pub/fitcheck-router.php

if [ -n "$broken" ]; then
    for log in var/log/exception.log var/log/system.log; do
        [ -f "$log" ] && { echo "--- last lines of $log"; tail -n 20 "$log"; }
    done
    report=$(ls -t var/report 2>/dev/null | head -1 || true)
    [ -n "$report" ] && { echo "--- var/report/$report"; head -n 20 "var/report/$report"; }
    fail "these did not load:$broken"
fi
step "Done: the store installs, compiles, deploys and serves its pages"
