#!/usr/bin/env bash
set -euo pipefail

usage() {
  cat <<'USAGE'
Usage: scripts/check-release-migrations.sh LIVE_REF RELEASE_REF

Are the pending migrations of a release safe to run while the previous version still serves?
LIVE_REF is the source commit of the version that runs now, RELEASE_REF the one to release. Web and
worker can run different versions: check each role's own range.

First, each pending migration must be a plain schema migration: only Schema and Blueprint calls and
plain control flow, in the whole file. Any other migration needs manual approval, and nothing runs.
Then the script brings a throwaway MySQL server (image and flags of the `db` accessory in
config/deploy.yml) to the migrations of LIVE_REF, runs the pending migrations of RELEASE_REF with
`php artisan migrate`, and reads from the server's general log what they really ran. It prints
Markdown with each statement, its class and the reason. Exit 0: every statement is on the allow-list.
Exit 1: at least one is not, a migration needs manual approval, or a throwaway container is left.
Exit 2: the check itself did not run.

It covers laravel/database/migrations only, not the SQLite migrations of press-db.
It is a check, not a permission to deploy. It needs a local Docker engine and `composer install` in
laravel/ (with the development packages). It never contacts production.
USAGE
}

[[ "${1:-}" == "--help" || "${1:-}" == "-h" ]] && { usage; exit 0; }
[[ $# -eq 2 ]] || { usage >&2; exit 2; }

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
source "$ROOT_DIR/scripts/throwaway-mysql.sh"
stop() { echo "$*" >&2; exit 2; }

# The refs are those of the repository that the caller is in.
LIVE="$(git rev-parse --verify --quiet "$1^{commit}")" || stop "Unknown commit: $1"
RELEASE="$(git rev-parse --verify --quiet "$2^{commit}")" || stop "Unknown commit: $2"
cd "$(git rev-parse --show-toplevel)"

echo "## Migration check"
echo
echo "Live \`${LIVE:0:12}\`, release \`${RELEASE:0:12}\`."
echo

if git diff --quiet "$LIVE" "$RELEASE" -- 'laravel/database/migrations/*.php'; then
  echo "**Result: safe.** The two commits have the same Laravel migration files, so none is pending."
  exit 0
fi
# The migrations run with the packages of this checkout, so they must be those of the release.
if ! git show "$RELEASE:laravel/composer.lock" | cmp -s - "$ROOT_DIR/laravel/composer.lock"; then
  stop "The release has another laravel/composer.lock than this checkout. Run the check from a checkout of the release, after composer install."
fi

WORK="$(mktemp -d "${TMPDIR:-/tmp}/voltikka-migrations-XXXXXX")"
CONTAINER="$(basename "$WORK")"
trap 'clean_up $? "$CONTAINER" "$WORK" || exit $?' EXIT
trap 'exit 130' INT TERM

for side in live release; do
  commit="$LIVE"; [[ "$side" == release ]] && commit="$RELEASE"
  mkdir "$WORK/$side"
  git archive "$commit" laravel/artisan laravel/composer.json laravel/app laravel/bootstrap laravel/config \
    laravel/database laravel/resources laravel/routes laravel/storage | tar -x -C "$WORK/$side" ||
    stop "The source of $commit could not be exported."
done
# Production's own settings, so that a migration that asks for the environment gets that answer.
git show "$RELEASE:config/deploy.yml" >"$WORK/deploy.yml" || stop "The release has no config/deploy.yml."
# shellcheck disable=SC2034 # deploy_config reads it.
DEPLOY_CONFIG="$WORK/deploy.yml"
deploy_config env web >"$WORK/web.env" || stop "The web settings could not be read."

export MYSQL_ROOT_PASSWORD="test-$RANDOM$RANDOM$RANDOM"
start_mysql "$CONTAINER" voltikka --publish 127.0.0.1::3306 || exit 2
status=0
php "$ROOT_DIR/scripts/check-release-migrations.php" "$WORK/live/laravel" "$WORK/release/laravel" \
  "$WORK/web.env" "$(mysql_port "$CONTAINER")" || status=$?
[[ "$status" -le 1 ]] || exit 2
exit "$status"
