# shellcheck shell=bash
# A throwaway MySQL server for local release checks. Source it; it must run in macOS bash 3.2 and
# in Linux bash. The image and the server flags are those of the `db` accessory in config/deploy.yml.

SCRIPTS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# deploy_config COMMAND ARGUMENT: one read of config/deploy.yml (scripts/deploy-config.php).
deploy_config() {
  php "$SCRIPTS_DIR/deploy-config.php" "${DEPLOY_CONFIG:-$SCRIPTS_DIR/../config/deploy.yml}" "$@"
}

# start_mysql CONTAINER DATABASE [docker run option...]: starts the server on a tmpfs and waits until
# it answers. The caller exports MYSQL_ROOT_PASSWORD (and MYSQL_USER, MYSQL_PASSWORD when it wants
# production's user), and removes the container on exit.
start_mysql() {
  local container="$1" database="$2" image flags
  shift 2
  image="$(deploy_config get accessories.db.image)" || return 1
  flags="$(deploy_config get accessories.db.cmd)" || return 1
  echo "Starting $image $flags" >&2
  # shellcheck disable=SC2086 # The flags are separate arguments.
  docker run --detach --name "$container" --tmpfs /var/lib/mysql "$@" \
    --env MYSQL_ROOT_PASSWORD --env MYSQL_DATABASE="$database" "$image" $flags >/dev/null || return 1
  # The image's setup server has no TCP port, so a TCP answer means that setup has ended.
  for _ in $(seq 1 90); do
    if docker exec --env MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$container" \
      mysql --host=127.0.0.1 --user=root --execute='SELECT 1' "$database" >/dev/null 2>&1; then
      return 0
    fi
    sleep 1
  done
  echo "MySQL did not start." >&2
  docker logs --tail 30 "$container" >&2
  return 1
}

# The host port of a server started with `--publish 127.0.0.1::3306`.
mysql_port() {
  docker port "$1" 3306/tcp | head -n 1 | sed 's/.*://'
}
