# shellcheck shell=bash
# Throwaway containers for the local release checks: a MySQL server, HTTP probes and the cleanup.
# Source it; it must run in macOS bash 3.2 and in Linux bash. The MySQL image and the server flags
# are those of the `db` accessory in config/deploy.yml.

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

# http_status CONTAINER URL SECONDS: the status of one request made in the container, or curl's error.
# curl knows the status before the body has ended, so its exit code must be 0 too.
http_status() {
  local status code=0
  status="$(docker exec "$1" curl -s -o /dev/null --max-time "$3" -w '%{http_code}' "$2" 2>/dev/null)" || code=$?
  if [[ "$code" == 0 ]]; then echo "$status"; else echo "no complete answer (exit $code)"; fi
}

# watch_http CONTAINER URL FILE: one request a second in the background, until watched_http ends it.
watch_http() {
  # shellcheck disable=SC2016 # The variables are for the container's shell.
  docker exec "$1" sh -c 'while [ ! -e /tmp/watch-end ]; do
    curl -s -o /dev/null --max-time 10 -w "%{http_code} " "$0"; echo "exit $?"; sleep 1
  done; rm /tmp/watch-end; echo end' "$2" >"$3" 2>&1 &
  WATCH_PID=$!
}
# watched_http CONTAINER FILE: sets WATCHED to the number of complete 200 answers. It fails when there is
# none or another answer, or when the loop did not run until now (no closing record, or a failed exit).
watched_http() {
  local code=0
  # Without the file the loop never ends, so do not wait for it then.
  docker exec "$1" touch /tmp/watch-end || { code=$?; kill "$WATCH_PID" 2>/dev/null || true; }
  wait "$WATCH_PID" || code=$?
  WATCH_PID=""
  WATCHED="$(awk '
    ended || ($0 != "200 exit 0" && $0 != "end") { bad = 1 }
    $0 == "end" { ended = 1; next }
    { good++ }
    END { print good + 0; exit (bad || !ended || !good) }' "$2")" || code=$?
  [[ "$code" == 0 ]]
}

# healthy NAME, healthy_now NAME: the container $P-NAME, as Kamal waits for it: the proxy's health check for a
# web (HEALTH_URL and HEALTH_TIMEOUT, from config/deploy.yml), Docker's health status for a worker.
healthy() {
  if [[ "$1" == web* ]]; then [[ "$(http_status "$P-$1" "$HEALTH_URL" "$HEALTH_TIMEOUT")" == 200 ]]
  else [[ "$(docker inspect -f '{{.State.Health.Status}}' "$P-$1")" == healthy ]]; fi
}
# 0 healthy, 1 not yet, 2 never: Docker started the container again, or its restart count is unknown. The
# count is read after the probe, so a container that is healthy only after a restart fails too.
healthy_now() {
  local code=0
  healthy "$1" || code=1
  [[ "$(docker inspect -f '{{.RestartCount}}' "$P-$1")" == 0 ]] || return 2
  return "$code"
}

# succeeds_in_time SECONDS PAUSE COMMAND...: repeats COMMAND while it returns 1. It fails when COMMAND
# returns anything else but 0, or when its success comes after SECONDS. No attempt starts after SECONDS.
succeeds_in_time() {
  local deadline=$((SECONDS + $1)) pause="$2" code
  shift 2
  while :; do
    code=0
    "$@" || code=$?
    (( SECONDS <= deadline )) || return 1
    [[ "$code" != 0 ]] || return 0
    [[ "$code" == 1 ]] && (( SECONDS + pause <= deadline )) || return 1
    sleep "$pause"
  done
}

# clean_up STATUS PREFIX DIRECTORY: for an EXIT trap. Removes DIRECTORY and every container, volume and
# network whose name starts with PREFIX, names what is left, and returns the exit status of the
# script: STATUS, or 1 when STATUS is 0 and something is left.
clean_up() {
  local status="$1" prefix="$2" left
  {
    docker ps --all --quiet --filter "name=^$prefix" | xargs docker rm --force --volumes
    docker volume ls --quiet --filter "name=^$prefix" | xargs docker volume rm
    docker network ls --quiet --filter "name=^$prefix" | xargs docker network rm
  } >/dev/null 2>&1 || true
  rm -rf "$3" || true
  left="$(docker ps --all --filter "name=^$prefix" --format 'container {{.Names}}' &&
    docker volume ls --filter "name=^$prefix" --format 'volume {{.Name}}' &&
    docker network ls --filter "name=^$prefix" --format 'network {{.Name}}')" ||
    left="${left:+$left, }and Docker did not list everything named $prefix*"
  [[ ! -e "$3" ]] || left="${left:+$left, }directory $3"
  if [[ -n "$left" ]]; then
    echo "**CLEANUP FAILED**, still there: ${left//$'\n'/, }" >&2
    [[ "$status" != 0 ]] || status=1
  fi
  return "$status"
}
