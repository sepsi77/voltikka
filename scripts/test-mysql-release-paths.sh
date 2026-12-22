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

db_setting() {
  awk -v key="$1:" '/^accessories:/ {a=1; next} a && /^  db:/ {d=1; next} d && /^  [a-z]/ {exit} d && $1 == key {sub(/^ *[a-z]+: */, ""); print; exit}' \
    "$ROOT_DIR/config/deploy.yml"
}
IMAGE="$(db_setting image)"
FLAGS="$(db_setting cmd)"
if [[ "$IMAGE" != mysql:* || "$FLAGS" != --* ]]; then
  echo "Cannot read the db accessory image and cmd from config/deploy.yml." >&2
  exit 1
fi

trap 'docker rm --force --volumes "$CONTAINER" >/dev/null 2>&1 || true' EXIT
trap 'exit 130' INT TERM

export MYSQL_ROOT_PASSWORD="test-$RANDOM$RANDOM$RANDOM"
echo "Starting $IMAGE $FLAGS"
# shellcheck disable=SC2086 # The flags are separate arguments.
docker run --detach --name "$CONTAINER" --publish 127.0.0.1::3306 --tmpfs /var/lib/mysql \
  --env MYSQL_ROOT_PASSWORD --env MYSQL_DATABASE=vol101_release_paths "$IMAGE" $FLAGS >/dev/null
PORT="$(docker port "$CONTAINER" 3306/tcp | head -n 1 | sed 's/.*://')"

# The image's setup server has no TCP port, so a TCP answer means that setup has ended.
ready=0
for _ in $(seq 1 90); do
  if docker exec --env MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$CONTAINER" \
    mysql --host=127.0.0.1 --user=root --execute='SELECT 1' vol101_release_paths >/dev/null 2>&1; then
    ready=1
    break
  fi
  sleep 1
done
if [[ "$ready" != 1 ]]; then
  echo "MySQL did not start." >&2
  docker logs --tail 30 "$CONTAINER" >&2
  exit 1
fi

cd "$ROOT_DIR/laravel"
echo "Migrating"
APP_ENV=testing CACHE_STORE=array QUEUE_CONNECTION=sync SENTRY_LARAVEL_DSN='' LOG_CHANNEL=stderr \
  DB_CONNECTION=mysql DB_URL='' DB_SOCKET='' DB_HOST=127.0.0.1 DB_PORT="$PORT" \
  DB_DATABASE=vol101_release_paths DB_USERNAME=root DB_PASSWORD="$MYSQL_ROOT_PASSWORD" \
  php artisan migrate --force --quiet

RELEASE_PATHS_MYSQL_PORT="$PORT" RELEASE_PATHS_MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" \
  php vendor/bin/phpunit --group mysql-release-paths --testdox --fail-on-skipped --fail-on-empty-test-suite
