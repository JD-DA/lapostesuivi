#!/usr/bin/env bash
#
# Install PrestaShop in Docker, install the module and run the integration tests in it.
#
#   tests/ci/run-integration.sh 8.2      # image prestashop/prestashop:8.2
#   tests/ci/run-integration.sh 9        # image prestashop/prestashop:9
#
# Needs Docker and the development tools (composer install). Environment variables:
#   LPS_DOCKER_ARGS   extra "docker run" arguments for the PrestaShop container (proxy, certificates...)
#   LPS_DOCKER_NETWORK  Docker network to use (created when missing), default lps-tests
#   LPS_KEEP=1        keep the containers at the end (debugging)
set -euo pipefail

PS_TAG="${1:?Usage: $0 <prestashop image tag, e.g. 8.2 or 9>}"
MODULE_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
NETWORK="${LPS_DOCKER_NETWORK:-lps-tests}"
SUFFIX="$(echo "$PS_TAG" | tr -c 'a-zA-Z0-9\n' '-')"
DB="lps-db-$SUFFIX"
PS="lps-ps-$SUFFIX"

cleanup() {
    if [ "${LPS_KEEP:-0}" != "1" ]; then
        docker rm -f "$PS" "$DB" >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

if [ ! -x "$MODULE_DIR/tests/vendor/bin/phpunit" ]; then
    echo "PHPUnit is missing, run: composer install" >&2
    exit 1
fi

docker network inspect "$NETWORK" >/dev/null 2>&1 || docker network create "$NETWORK" >/dev/null
docker rm -f "$PS" "$DB" >/dev/null 2>&1 || true

echo "::group::Start MariaDB and PrestaShop $PS_TAG"
docker run -d --name "$DB" --network "$NETWORK" \
    -e MYSQL_ROOT_PASSWORD=admin -e MYSQL_DATABASE=prestashop \
    mariadb:10.11 >/dev/null

# shellcheck disable=SC2086
docker run -d --name "$PS" --network "$NETWORK" \
    -e DB_SERVER="$DB" -e DB_USER=root -e DB_PASSWD=admin -e DB_NAME=prestashop \
    -e PS_INSTALL_AUTO=1 -e PS_DOMAIN=localhost -e PS_FOLDER_ADMIN=admin-dev \
    -e PS_LANGUAGE=fr -e PS_COUNTRY=FR -e PS_DEV_MODE=0 \
    -e ADMIN_MAIL=demo@prestashop.com -e ADMIN_PASSWD=prestashop_demo \
    ${LPS_DOCKER_ARGS:-} \
    "prestashop/prestashop:$PS_TAG" >/dev/null

for _ in $(seq 1 120); do
    # Read the whole log first: "docker logs | grep -q" fails with pipefail when grep stops reading early.
    LOGS="$(docker logs "$PS" 2>&1)"
    if grep -q "Almost ! Starting web server" <<<"$LOGS"; then
        break
    fi
    if ! docker ps -q -f name="^$PS\$" | grep -q .; then
        # The PrestaShop 9 image stops right after a successful install: its installer already removed the install
        # folder that the entry point then fails to remove. Started again, it sees the shop installed and goes on.
        if grep -q "Installation successful" <<<"$LOGS" && [ -z "${RESTARTED:-}" ]; then
            RESTARTED=1
            docker start "$PS" >/dev/null
            continue
        fi
        docker logs "$PS" 2>&1 | tail -50
        echo "PrestaShop container stopped" >&2
        exit 1
    fi
    sleep 5
done
docker logs "$PS" 2>&1 | tail -20
if ! docker exec "$PS" test -f /var/www/html/app/config/parameters.php; then
    echo "PrestaShop installation failed" >&2
    exit 1
fi
docker exec -u www-data "$PS" php -r 'require "/var/www/html/config/config.inc.php"; echo "PrestaShop ", _PS_VERSION_, " - PHP ", PHP_VERSION, PHP_EOL;'
echo "::endgroup::"

echo "::group::Install the module"
docker exec "$PS" mkdir -p /var/www/html/modules/lapostesuivi
tar -C "$MODULE_DIR" --exclude=.git -cf - . | docker exec -i "$PS" tar -C /var/www/html/modules/lapostesuivi -xf -
docker exec "$PS" sh -c '
    set -e
    cd /var/www/html
    # Development mode turns every deprecation into an error page, a shop runs in production mode.
    sed -i "s/define(.\x27_PS_MODE_DEV_\x27, true);/define(\x27_PS_MODE_DEV_\x27, false);/" config/defines.inc.php
    # Files created as root in var/ (cache) would make the shop fail when it writes them.
    chown -R www-data:www-data modules/lapostesuivi var
    runuser -u www-data -- php bin/console prestashop:module install lapostesuivi
'
echo "::endgroup::"

echo "::group::Integration tests"
docker exec -u www-data -w /var/www/html/modules/lapostesuivi -e PS_ROOT_DIR=/var/www/html "$PS" \
    php tests/vendor/bin/phpunit --do-not-cache-result --testsuite integration
echo "::endgroup::"
