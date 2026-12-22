#!/usr/bin/env bash
set -euo pipefail

if [[ $# -gt 0 ]]; then
  cat <<'USAGE'
Usage: scripts/test-mysql-release-paths.sh

Run the PHPUnit group `mysql-release-paths` on a throwaway MySQL server in the local Docker engine.
The image and the server flags are those of the `db` accessory in config/deploy.yml. The server
listens only on 127.0.0.1, holds only test data, and is removed on exit. Production is not contacted.
USAGE
  [[ "$1" == "--help" || "$1" == "-h" ]] && exit 0
  exit 2
fi

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONTAINER="vol101-u5-mysql-$$"
source "$ROOT_DIR/scripts/throwaway-mysql.sh"

trap 'docker rm --force --volumes "$CONTAINER" >/dev/null 2>&1 || true' EXIT
trap 'exit 130' INT TERM

export MYSQL_ROOT_PASSWORD="test-$RANDOM$RANDOM$RANDOM"
start_mysql "$CONTAINER" vol101_release_paths --publish 127.0.0.1::3306
PORT="$(mysql_port "$CONTAINER")"

cd "$ROOT_DIR/laravel"
echo "Migrating"
APP_ENV=testing CACHE_STORE=array QUEUE_CONNECTION=sync SENTRY_LARAVEL_DSN='' LOG_CHANNEL=stderr \
  DB_CONNECTION=mysql DB_URL='' DB_SOCKET='' DB_HOST=127.0.0.1 DB_PORT="$PORT" \
  DB_DATABASE=vol101_release_paths DB_USERNAME=root DB_PASSWORD="$MYSQL_ROOT_PASSWORD" \
  php artisan migrate --force --quiet

RELEASE_PATHS_MYSQL_PORT="$PORT" RELEASE_PATHS_MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" \
  php vendor/bin/phpunit --group mysql-release-paths --testdox --fail-on-skipped --fail-on-empty-test-suite
