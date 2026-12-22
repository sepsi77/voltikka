#!/usr/bin/env bash
set -euo pipefail

usage() {
  cat <<'USAGE'
Usage: scripts/rehearse-release.sh [--source REF] OLD_WEB_IMAGE OLD_WORKER_IMAGE NEW_IMAGE

Rehearse one release and its rollback on this machine: the production images, start scripts, health
checks and settings (config/deploy.yml) on a Docker network without internet access, with an empty
MySQL, Redis and a local Temporal server. Web and worker can run different old versions. Production
is not contacted, and no Temporal Schedule is registered.

--source REF  The new version has no image yet: NEW_IMAGE runs with the source of REF mounted over it
              (Laravel app, bootstrap, config, database, resources, routes, orchestration/src and the
              two start scripts). Refused when a file that the mounts cannot replace differs.

It prints one Markdown line per step and stops at the first one that fails (exit 1). All images must
be local. Their source is the label org.opencontainers.image.revision, which must be a commit of this
clone and must match the -<sha12> at the end of the tag. It needs a local Docker engine with about 2 GB
of free memory and `composer install` in laravel/. A run takes about 2.5 minutes; more than one of them
is the 30-second wait before Temporal repeats a stopped command. A run that leaves a container, volume
or network behind names it and fails.

Example:
  scripts/rehearse-release.sh --source HEAD ghcr.io/sepsi77/voltikka:deploy-000059-61a22ecbdb38 \
    ghcr.io/sepsi77/voltikka:deploy-000062-163d6edb4170 ghcr.io/sepsi77/voltikka:deploy-000062-163d6edb4170
USAGE
}

SOURCE_REF=""
IMAGES=()
while [[ $# -gt 0 ]]; do
  case "$1" in
    --help|-h) usage; exit 0 ;;
    --source) SOURCE_REF="${2:?--source needs a git ref}"; shift 2 ;;
    -*) usage >&2; exit 2 ;;
    *) IMAGES+=("$1"); shift ;;
  esac
done
[[ ${#IMAGES[@]} -eq 3 ]] || { usage >&2; exit 2; }
OLD_WEB="${IMAGES[0]}"; OLD_WORKER="${IMAGES[1]}"; NEW="${IMAGES[2]}"

cd "$(dirname "${BASH_SOURCE[0]}")/.."
ROOT_DIR="$PWD"
source scripts/throwaway-mysql.sh

fail() { echo "- **FAILED** (${SECONDS} s): $*"; exit 1; }
ok() { echo "- ok (${SECONDS} s): $*"; }

# The build script writes the source commit into the image; the tag only repeats its first 12 characters.
image_commit() {
  local revision suffix="${1##*-}"
  revision="$(docker image inspect -f '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$1" 2>/dev/null)" ||
    fail "the image $1 is not local" >&2
  [[ "$revision" =~ ^[0-9a-f]{12,40}$ ]] ||
    fail "the image $1 has no label org.opencontainers.image.revision with a commit, so its source is unknown" >&2
  [[ "$suffix" =~ ^[0-9a-f]{12}$ && "$revision" == "$suffix"* ]] ||
    fail "the tag of $1 does not end in the first 12 characters of the image's own source commit $revision" >&2
  git rev-parse --verify --quiet "$revision^{commit}" || fail "the source commit $revision of $1 is not in this clone" >&2
}
OLD_COMMIT="$(image_commit "$OLD_WEB")"
OLD_WORKER_COMMIT="$(image_commit "$OLD_WORKER")"
NEW_COMMIT="$(image_commit "$NEW")"

# --- The source of the new version over an older image --------------------------------------------
runtime_dockerfile() {
  git show "$1:Dockerfile" | grep -vE '^(#|$|ARG SOURCE_COMMIT=|ENV SENTRY_RELEASE=)'
}
if [[ -n "$SOURCE_REF" ]]; then
  BASE_COMMIT="$NEW_COMMIT"
  NEW_COMMIT="$(git rev-parse --verify --quiet "$SOURCE_REF^{commit}")" || fail "unknown commit $SOURCE_REF"
  # Everything that the Dockerfile copies, minus what is mounted below, minus tests and context files.
  uncovered="$(git diff --name-only "$BASE_COMMIT" "$NEW_COMMIT" -- .dockerignore supervisord.conf \
    docker-entrypoint.sh docker-worker-entrypoint.sh laravel orchestration forecast press-db |
    grep -vE '^laravel/(app|bootstrap|config|database|routes|tests)/|^(orchestration|forecast|press-db)/tests/|^orchestration/src/|^docker-(worker-)?entrypoint\.sh$|\.md$' |
    grep -vE '^laravel/resources/([^cj]|c[^s]|j[^s])' || true)"
  [[ -z "$uncovered" ]] || fail "the mounts cannot cover these differences, so the new version needs its own image: $(tr '\n' ' ' <<<"$uncovered")"
  [[ "$(runtime_dockerfile "$BASE_COMMIT")" == "$(runtime_dockerfile "$NEW_COMMIT")" ]] ||
    fail "the Dockerfile differs in more than the SOURCE_COMMIT lines, so the new version needs its own image"
fi

# --- Names, cleanup and settings -------------------------------------------------------------------
WORK="$(mktemp -d "${TMPDIR:-/tmp}/voltikka-rehearsal-XXXXXX")"
P="$(basename "$WORK")"
cleanup() {
  local status=$?
  [[ -z "${WATCH_PID:-}" ]] || kill "$WATCH_PID" 2>/dev/null || true
  clean_up "$status" "$P" "$WORK" || exit $?
}
trap cleanup EXIT
trap 'exit 130' INT TERM

git show "$NEW_COMMIT:config/deploy.yml" >"$WORK/deploy.yml"
# shellcheck disable=SC2034 # deploy_config reads it.
DEPLOY_CONFIG="$WORK/deploy.yml"
export MYSQL_ROOT_PASSWORD="test-$RANDOM$RANDOM$RANDOM" MYSQL_USER=voltikka MYSQL_PASSWORD="test-$RANDOM$RANDOM$RANDOM"

# Production's plain settings. Every secret gets a dummy value; the last lines win.
for role in web worker; do
  {
    deploy_config env "$role"
    deploy_config secrets "$role" | sed 's/$/=dummy/'
    echo "APP_KEY=base64:$(head -c 32 /dev/zero | base64)"
    echo "DB_PASSWORD=$MYSQL_PASSWORD"
    echo "APP_URL=http://localhost:8000"
    echo "SENTRY_LARAVEL_DSN="
    echo "TASKBUDDY_URL=http://localhost:1"
    echo "TEMPORAL_ADDRESS=temporal:7233"
    echo "TEMPORAL_NAMESPACE=default"
    echo "TEMPORAL_API_KEY="
  } | awk -F= '{value[$1] = $0} END {for (name in value) print value[name]}' >"$WORK/$role.env"
done
WORKER_OPTIONS=()
while IFS= read -r option; do WORKER_OPTIONS+=("$option"); done < <(deploy_config options worker)
WEB_STOP="$(deploy_config get servers.web.stop_timeout)"
WORKER_STOP="$(deploy_config get servers.worker.stop_timeout)"
HEALTH_URL="http://localhost:$(deploy_config get proxy.app_port)$(deploy_config get proxy.healthcheck.path)"
HEALTH_TIMEOUT="$(deploy_config get proxy.healthcheck.timeout)"
HEALTH_INTERVAL="$(deploy_config get proxy.healthcheck.interval)"
DEPLOY_TIMEOUT="$(deploy_config get deploy_timeout)"

# NEW_MOUNTS: the source of REF, or nothing for a real image.
NEW_MOUNTS=()
if [[ -n "$SOURCE_REF" ]]; then
  mkdir "$WORK/new"
  git archive "$NEW_COMMIT" laravel/app laravel/bootstrap laravel/config laravel/database laravel/resources laravel/routes \
    orchestration/src docker-entrypoint.sh docker-worker-entrypoint.sh | tar -x -C "$WORK/new"
  chmod +x "$WORK/new/"docker-*.sh
  for directory in app bootstrap config database resources routes; do
    NEW_MOUNTS+=(--volume "$WORK/new/laravel/$directory:/app/$directory:ro")
  done
  NEW_MOUNTS+=(--tmpfs /app/bootstrap/cache --env "SENTRY_RELEASE=$NEW_COMMIT"
    --volume "$WORK/new/orchestration/src:/opt/orchestration/src:ro"
    --volume "$WORK/new/docker-entrypoint.sh:/usr/local/bin/docker-entrypoint.sh:ro"
    --volume "$WORK/new/docker-worker-entrypoint.sh:/usr/local/bin/docker-worker-entrypoint.sh:ro")
fi

# --- Building blocks -------------------------------------------------------------------------------
# start web|worker NAME IMAGE [docker run option...]: as Kamal does, on the shared storage volume.
start() {
  local role="$1" name="$2" image="$3"
  shift 3
  [[ "$role" == web ]] || set -- "${WORKER_OPTIONS[@]}" "$@"
  docker run --detach --platform linux/amd64 --name "$P-$name" --hostname "$name" --network "$P-net" \
    --restart unless-stopped --env-file "$WORK/$role.env" --volume "$P-storage:/app/storage" "$@" "$image" >/dev/null
}
# The new version, with its mounts when there is no image of it.
start_new() {
  local role="$1" name="$2"
  shift 2
  start "$role" "$name" "$NEW" ${NEW_MOUNTS[@]+"${NEW_MOUNTS[@]}"} "$@"
}
logs() { docker logs --tail "${2:-25}" "$P-$1" 2>&1 | cut -c1-400; }
page() { http_status "$P-$1" "http://localhost:8000$2" 60; }
# Kamal waits for the proxy's health check (web: path, timeout and interval of config/deploy.yml) or for
# Docker's health status (worker), and gives up after deploy_timeout.
healthy() {
  if [[ "$1" == web* ]]; then [[ "$(http_status "$P-$1" "$HEALTH_URL" "$HEALTH_TIMEOUT")" == 200 ]]
  else [[ "$(docker inspect -f '{{.State.Health.Status}}' "$P-$1")" == healthy ]]; fi
}
# 0 healthy, 1 not yet, 2 never: the container stopped and Docker started it again.
healthy_now() {
  ! healthy "$1" || return 0
  [[ "$(docker inspect -f '{{.RestartCount}}' "$P-$1")" == 0 ]] || return 2
  return 1
}
wait_healthy() {
  local pause=1
  [[ "$1" != web* ]] || pause="$HEALTH_INTERVAL"
  if ! succeeds_in_time "$DEPLOY_TIMEOUT" "$pause" healthy_now "$1"; then
    logs "$1"; fail "$1 did not become healthy: ${HEALTH_URL#http://localhost} must answer 200 within $HEALTH_TIMEOUT s (web), in the first $DEPLOY_TIMEOUT s"
  fi
}
stop_role() { # as Kamal: SIGTERM, then the role's stop_timeout
  local seconds="$WEB_STOP"
  [[ "$1" == web* ]] || seconds="$WORKER_STOP"
  docker stop --time "$seconds" "$P-$1" >/dev/null
}
sql() {
  docker exec --env MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$P-db" mysql --batch --skip-column-names --user=root --execute="$1" voltikka
}
ledger() { sql 'SELECT migration FROM migrations ORDER BY id'; }
expect() { [[ "$2" == "$3" ]] || fail "$1: expected '$3', got '$2'"; }

PAGES="/ /sahkosopimus /sahkosopimus/sahkoyhtiot /sahkosopimus/tilastot /spot-price /postinumerolotto /tietoa"
check_pages() { # WEB
  local path
  for path in $PAGES; do expect "$1 $path" "$(page "$1" "$path")" 200; done
}
# A visitor's vote: the page signs a token, and the endpoint writes a row to the existing table page_feedback.
check_write() { # WEB
  local before after token status
  before="$(sql 'SELECT COUNT(*) FROM page_feedback')"
  token="$(docker exec "$P-$1" curl -s http://localhost:8000/tietoa | sed -n 's/.*data-feedback-context="\([^"]*\)".*/\1/p' | head -n 1)"
  status="$(docker exec "$P-$1" curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H 'Accept: application/json' \
    --data "{\"event_name\":\"page_feedback\",\"event_uuid\":\"$(uuidgen)\",\"context\":\"$token\",\"attribution\":{\"source\":\"direct\",\"medium\":\"none\",\"campaign\":null,\"landing_path\":\"/tietoa\"},\"page_path\":\"/tietoa\",\"device\":\"desktop\",\"step\":\"vote\",\"vote\":\"up\"}" \
    http://localhost:8000/api/analytics/events)"
  after="$(sql 'SELECT COUNT(*) FROM page_feedback')"
  WRITE_RESULT="HTTP $status, $((after - before)) new row(s)"
}
check_web() { # WEB
  check_pages "$1"
  check_write "$1"
  expect "a vote on $1" "$WRITE_RESULT" "HTTP 204, 1 new row(s)"
}

temporal() { docker exec "$P-temporal" temporal "$@"; }
# One ArtisanJob with two read-only commands: the first waits for a file on the shared storage volume,
# the second reads the database. It covers how a worker runs, stops and takes over the steps of a job.
# The other workflow types do not run here.
start_workflow() { # ID GATE INTERRUPTIBLE
  temporal workflow start --type ArtisanJob --task-queue voltikka-main --workflow-id "$1" --input "{\"name\":\"$1\",\"steps\":[
    {\"args\":[\"tinker\",\"--execute=while (! file_exists(storage_path('$2'))) { sleep(1); clearstatcache(); }\"],\"interruptible\":$3},
    {\"args\":[\"orchestration:readiness\",\"morning\",\"--date=$(date -u +%F)\"]}]}" >/dev/null
}
open_gate() { docker run --rm --name "$P-gate" --volume "$P-storage:/s" --entrypoint touch redis:8 "/s/$1"; }
# One line per started step: "<worker>#<attempt>". Temporal records who ran each attempt that ended.
steps_of() {
  temporal workflow show --workflow-id "$1" --output json | php -r '
    $events = json_decode(stream_get_contents(STDIN), true)["events"];
    $runs = [];
    foreach ($events as $event) {
        $facts = $event["activityTaskStartedEventAttributes"] ?? null;
        if ($facts) { $runs[] = explode("@", $facts["identity"])[1]."#".($facts["attempt"] ?? 1); }
    }
    echo implode(" ", $runs);'
}
step_runs_on() { # ID: the worker that runs the first step now
  temporal workflow describe --workflow-id "$1" --output json | php -r '
    $activity = json_decode(stream_get_contents(STDIN), true)["pendingActivities"][0] ?? [];
    echo ($activity["state"] ?? "") === "PENDING_ACTIVITY_STATE_STARTED" ? explode("@", $activity["lastWorkerIdentity"] ?? "")[1] ?? "" : "";'
}
finish_workflow() {
  local timeout_at=$((SECONDS + 150))
  until [[ "$(temporal workflow describe --workflow-id "$1" --output json)" == *WORKFLOW_EXECUTION_STATUS_COMPLETED* ]]; do
    if (( SECONDS > timeout_at )); then temporal workflow show --workflow-id "$1" | tail -n 25; fail "workflow $1 did not complete"; fi
    sleep 1
  done
}
check_worker() { # WORKER ID: a whole workflow on the only running worker
  start_workflow "$2" open true
  finish_workflow "$2"
  expect "workflow $2" "$(steps_of "$2")" "$1#1 $1#1"
}
# Two workflows are in flight on FROM while COMMAND starts TO, as in a deploy.
take_over() { # FROM TO COMMAND...
  local from="$1" to="$2" id
  shift 2
  for id in "$to-stops" "$to-drains"; do
    start_workflow "$id" "$id" "$([[ "$id" == *-stops ]] && echo true || echo false)"
  done
  for id in "$to-stops" "$to-drains"; do
    for _ in $(seq 1 60); do [[ "$(step_runs_on "$id")" == "$from" ]] && break; sleep 1; done
    expect "first step of $id" "$(step_runs_on "$id")" "$from"
  done
  "$@"
  wait_healthy "$to"
  stop_role "$from" &
  local stopping=$!
  # The old worker kills the interruptible command at once; the other one keeps it in its drain.
  for _ in $(seq 1 60); do [[ -z "$(step_runs_on "$to-stops")" || "$(step_runs_on "$to-stops")" == "$to" ]] && break; sleep 1; done
  [[ "$(docker inspect -f '{{.State.Running}}' "$P-$from")" == true ]] || fail "$from stopped before its claim-based step ended"
  open_gate "$to-drains"
  open_gate "$to-stops"
  wait "$stopping" || fail "$from did not stop"
  finish_workflow "$to-drains"
  finish_workflow "$to-stops"
  expect "$to-drains" "$(steps_of "$to-drains")" "$from#1 $to#1"
  expect "$to-stops" "$(steps_of "$to-stops")" "$to#2 $to#1"
}
# Requests to a web container once a second, in the background, while something else happens.
watch_web() { watch_http "$P-$1" http://localhost:8000/tietoa "$WORK/watch"; }
watched() { # WEB: sets WATCHED
  watched_http "$P-$1" "$WORK/watch" || fail "$1 stopped answering, or the requests ended early: $(sort "$WORK/watch" | uniq -c | tr '\n' ' ')"
}
# artisan_new MIGRATIONS_DIR ARGUMENT...: one command of the new version with other migration files.
with_migrations() { echo "$1:/app/database/migrations:ro"; }
artisan_new() {
  local migrations="$1"
  shift
  docker run --rm --platform linux/amd64 --name "$P-once" --network "$P-net" --env-file "$WORK/web.env" \
    ${NEW_MOUNTS[@]+"${NEW_MOUNTS[@]}"} --volume "$(with_migrations "$migrations")" --entrypoint php "$NEW" artisan "$@" 2>&1
}
# migration_set NAME BODY: the new version's migration files plus one more, 2099_01_01_000001_NAME.
migration_set() {
  mkdir "$WORK/$1"
  cp "$WORK/migrations/"*.php "$WORK/$1/"
  injected "$2" >"$WORK/$1/2099_01_01_000001_$1.php"
}
injected() {
  cat <<PHP
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        $1
    }
};
PHP
}

# --- Services --------------------------------------------------------------------------------------
echo "## Release rehearsal"
echo
echo "Old web \`${OLD_COMMIT:0:12}\`, old worker \`${OLD_WORKER_COMMIT:0:12}\`, new \`${NEW_COMMIT:0:12}\`$([[ -z "$SOURCE_REF" ]] || echo " (its source mounted over the image of \`${BASE_COMMIT:0:12}\`)")."
echo
mkdir "$WORK/migrations" "$WORK/archive"
git archive "$NEW_COMMIT" laravel/database/migrations | tar -x -C "$WORK/archive"
cp "$WORK/archive/laravel/database/migrations/"*.php "$WORK/migrations/"

docker network create --internal "$P-net" >/dev/null
docker volume create "$P-storage" >/dev/null
redis_flags="$(deploy_config get accessories.redis.cmd)"
eval "docker run --detach --name '$P-redis' --network '$P-net' --network-alias voltikka-redis '$(deploy_config get accessories.redis.image)' $redis_flags" >/dev/null
docker run --detach --name "$P-temporal" --network "$P-net" --network-alias temporal temporalio/temporal:1.11.0 \
  server start-dev --headless --ip 0.0.0.0 >/dev/null
start_mysql "$P-db" voltikka --network "$P-net" --network-alias voltikka-db --env MYSQL_USER --env MYSQL_PASSWORD 2>/dev/null

# --- Old web and old worker on the old schema ------------------------------------------------------
start web web-old "$OLD_WEB"
start worker worker-old "$OLD_WORKER"
wait_healthy web-old
wait_healthy worker-old
OLD_LEDGER="$(ledger)"
open_gate open
for name in web-old worker-old; do
  # A name lookup, a TCP connection to an address, and an HTTPS request.
  docker exec "$P-$name" php -r '
    $open = [gethostbyname("example.com") !== "example.com", (bool) @fsockopen("1.1.1.1", 443, $n, $m, 5), (bool) @fsockopen("tcp://example.com", 443, $n, $m, 5)];
    exit(in_array(true, $open, true) ? 1 : 0);' || fail "$name can reach the internet"
done
docker run --rm --name "$P-control" --entrypoint bash redis:8 -c 'exec 3<>/dev/tcp/1.1.1.1/443' 2>/dev/null ||
  fail "the control container on the normal network has no internet access either, so the isolation test proves nothing"
ok "isolation: the containers cannot resolve a public name or connect to 1.1.1.1:443; a control container on the normal network can"
check_web web-old
check_worker worker-old before
ok "old web and old worker on the old schema ($(wc -l <<<"$OLD_LEDGER" | tr -d ' ') migrations): pages 200 ($PAGES), a vote is stored, a workflow completes"

# --- Release: web first ----------------------------------------------------------------------------
watch_web web-old
start_new web web-new
wait_healthy web-new
watched web-old
NEW_LEDGER="$(ledger)"
expect "the ledger after the new web started" "$(sort <<<"$NEW_LEDGER")" "$(for file in "$WORK/migrations/"*.php; do basename "$file" .php; done | sort)"
APPLIED="$(comm -13 <(sort <<<"$OLD_LEDGER") <(sort <<<"$NEW_LEDGER") | tr '\n' ' ')"
ok "new web started, applied: ${APPLIED:-nothing }and is healthy; the old web answered $WATCHED requests meanwhile, all 200"
check_web web-new
check_web web-old
check_worker worker-old expanded
ok "expanded schema: new web and old web both serve the pages and store a vote; a workflow completes on the old worker"
stop_role web-old
ok "old web stopped; new web runs with the old worker"

# --- Release: worker -------------------------------------------------------------------------------
take_over worker-old worker-new start_new worker worker-new
check_worker worker-new released
ok "new worker took over: the interruptible step that the old worker had in flight ran again on the new worker, the claim-based step ended in the old worker's drain, and both workflows completed on the new one"

# --- Rollback of web alone, then of the worker alone, then of both ---------------------------------
rollback_web() { # NAME REPLACES
  docker rm --force "$P-$1" >/dev/null 2>&1 || true
  start web "$1" "$OLD_WEB"
  wait_healthy "$1"
  expect "the ledger after $1 started" "$(ledger)" "$NEW_LEDGER"
  # No `grep -q` behind a pipe: it closes the pipe early, and pipefail makes that a failure.
  [[ "$(docker logs "$P-$1" 2>&1)" == *'Nothing to migrate'* ]] || fail "$1 did not say that there is nothing to migrate"
  check_web "$1"
  stop_role "$2"
}
rollback_web web-old web-new
check_worker worker-new web-rolled-back
ok "rollback of web alone: the old web's migrate had nothing to do, its pages and a write work, and a workflow completes on the new worker"

docker start "$P-web-new" >/dev/null
wait_healthy web-new
stop_role web-old
docker rm "$P-worker-old" >/dev/null
take_over worker-new worker-old start worker worker-old "$OLD_WORKER"
check_web web-new
check_worker worker-old worker-rolled-back
ok "rollback of the worker alone: the old worker finished both workflows that the new one had started; the new web serves pages and stores a vote"

rollback_web web-old web-new
check_worker worker-old both-rolled-back
ok "rollback of both: old web and old worker work on the expanded schema"

# --- Injected failure (a): a migration in a release that is declared code-only ---------------------
# A small clone whose origin/main is the new commit plus one migration. The server commands of
# deploy-image.sh run here, on this rehearsal's database, and kamal and curl are fakes.
git clone --quiet --shared --no-checkout "$ROOT_DIR" "$WORK/clone"
in_clone() { git -C "$WORK/clone" -c user.name=rehearsal -c user.email=rehearsal@invalid -c commit.gpgsign=false "$@"; }
in_clone sparse-checkout set --no-cone /config/ /.kamal/ /laravel/database/migrations/
in_clone checkout --quiet -B main "$NEW_COMMIT"
injected "Schema::create('rehearsal_code_only', fn (Blueprint \$table) => \$table->id());" >"$WORK/clone/laravel/database/migrations/2099_01_01_000001_code_only.php"
in_clone add laravel/database/migrations
in_clone commit --quiet -m 'Injected migration'
in_clone remote set-url origin "$WORK/clone"
PENDING_TAG="deploy-999999-$(in_clone rev-parse --short=12 HEAD)"

mkdir "$WORK/bin"
REAL_DOCKER="$(command -v docker)"
cat >"$WORK/bin/docker" <<FAKE
#!/bin/bash
[ "\$1" = buildx ] && { echo sha256:$(printf 'a%.0s' $(seq 1 64)); exit 0; }
exec "$REAL_DOCKER" "\$@"
FAKE
printf '#!/bin/bash\necho "$0 $*" >>"%s/forbidden"\nexit 1\n' "$WORK" | tee "$WORK/bin/kamal" "$WORK/bin/curl" >"$WORK/bin/ssh"
printf '#!/bin/bash\necho "$1" >>"%s/server"\nexec bash -c "${1//voltikka-db/%s-db}"\n' "$WORK" "$P" >"$WORK/local-server"
chmod +x "$WORK/bin/"* "$WORK/local-server"
: >"$WORK/forbidden"
deploy_check() {
  (cd "$WORK/clone" && PATH="$WORK/bin:$PATH" VOLTIKKA_PRODUCTION_SSH="$WORK/local-server" "$ROOT_DIR/scripts/deploy-image.sh" --role web "$@" "$PENDING_TAG" 2>&1 <<<"no") || true
}
REFUSED="$(deploy_check --yes)"
[[ "$REFUSED" == *'Refusing: pending migrations are'*2099_01_01_000001_code_only*'but the approved list is none.' ]] || fail "deploy-image.sh did not refuse the pending migration: $REFUSED"
CONTROL="$(deploy_check --migrations 2099_01_01_000001_code_only)"
[[ "$CONTROL" == *Cancelled.* ]] || fail "deploy-image.sh did not accept the approved migration: $CONTROL"
[[ -s "$WORK/server" && ! -s "$WORK/forbidden" ]] || fail "deploy-image.sh called: $(cat "$WORK/forbidden")"
ok "injected (a), a migration in a code-only release: deploy-image.sh read this database's ledger and refused before kamal: \"${REFUSED##*$'\n'}\". With the migration on the approved list it went on to the prompt, which was answered with \"no\""

# --- Injected failure (b): a migration that fails after its first change ---------------------------
migration_set half_done "Schema::create('rehearsal_left_over', fn (Blueprint \$table) => \$table->id());
        Schema::table('page_feedback', fn (Blueprint \$table) => \$table->index('missing_column', 'rehearsal_idx'));"
watch_web web-old
start_new web web-broken --volume "$(with_migrations "$WORK/half_done")"
for _ in $(seq 1 240); do
  [[ "$(docker inspect -f '{{.RestartCount}}' "$P-web-broken")" -ge 2 ]] && break
  healthy web-broken && fail "the web container with the broken migration became healthy"
  sleep 1
done
[[ "$(docker inspect -f '{{.RestartCount}}' "$P-web-broken")" -ge 2 ]] || fail "the web container with the broken migration did not stop"
watched web-old
BROKEN_LOG="$(docker logs "$P-web-broken" 2>&1)"
# By error number, because Laravel wraps the message over several lines.
grep -q ' 1072 ' <<<"$BROKEN_LOG" || fail "the first error is not in the log: $BROKEN_LOG"
grep -q ' 1050 ' <<<"$BROKEN_LOG" || fail "the second start did not fail at the leftover table: $BROKEN_LOG"
docker rm --force "$P-web-broken" >/dev/null
expect "the ledger after the failed migration" "$(ledger)" "$NEW_LEDGER"
expect "the leftover table" "$(sql "SHOW TABLES LIKE 'rehearsal_left_over'")" rehearsal_left_over
ok "injected (b), a migration that fails after its first change: the new web never became healthy and Docker restarted it; the first start failed at the bad statement (error 1072), the next at the table that the first had left (error 1050, already exists). The old web answered $WATCHED requests, all 200. The ledger lacks the migration, the table is there"
stop_role web-old
rollback_web web-old web-new
check_worker worker-old with-leftover
ok "injected (b), rollback with the leftover in place: the old web starts (nothing to migrate), serves pages and stores a vote; a workflow completes on the old worker"
migration_set fix_forward "if (! Schema::hasTable('rehearsal_left_over')) {
            Schema::create('rehearsal_left_over', fn (Blueprint \$table) => \$table->id());
        }
        Schema::table('page_feedback', fn (Blueprint \$table) => \$table->index('page_path', 'rehearsal_idx'));"
artisan_new "$WORK/fix_forward" migrate --force >"$WORK/output" || fail "fix forward: $(tail -n 5 "$WORK/output")"
expect "the ledger after the fix" "$(ledger | tail -n 1)" 2099_01_01_000001_fix_forward
check_web web-old
ok "injected (b), fix forward: a new migration that creates the table only when it is missing completes, and the old web still works"

# --- Injected failure (c): a unique index over duplicates ------------------------------------------
UNIQUE="Schema::table('page_feedback', fn (Blueprint \$table) => \$table->unique('page_path', 'rehearsal_unique'));"
injected "$UNIQUE" >"$WORK/clone/laravel/database/migrations/2099_01_01_000001_code_only.php"
in_clone commit --quiet -am 'Injected unique index'
CHECK_CODE=0
CHECK="$(cd "$WORK/clone" && "$ROOT_DIR/scripts/check-release-migrations.sh" "$NEW_COMMIT" HEAD 2>&1)" || CHECK_CODE=$?
[[ "$CHECK_CODE" == 1 ]] || fail "the migration check must refuse a unique index with exit 1, not $CHECK_CODE: $CHECK"
[[ "$CHECK" != *'CLEANUP FAILED'* ]] || fail "the migration check left something behind: $CHECK"
REASON="$(grep -o 'unique index: .*' <<<"$CHECK" | head -n 1)"
[[ -n "$REASON" ]] || fail "the migration check gave another reason: $CHECK"
migration_set unique_index "$UNIQUE"
DUPLICATES="$(sql 'SELECT COUNT(*) FROM page_feedback')"
if artisan_new "$WORK/unique_index" migrate --force >"$WORK/output"; then fail "MySQL accepted a unique index over duplicates"; fi
grep -q ' 1062 ' "$WORK/output" || fail "another error than a duplicate: $(tail -n 5 "$WORK/output")"
expect "the unique index" "$(sql "SHOW INDEX FROM page_feedback WHERE Key_name = 'rehearsal_unique'")" ""
expect "the ledger after the refused index" "$(ledger | tail -n 1)" 2099_01_01_000001_fix_forward
expect "the rows" "$(sql 'SELECT COUNT(*) FROM page_feedback')" "$DUPLICATES"
sql 'DELETE FROM page_feedback'
artisan_new "$WORK/unique_index" migrate --force >"$WORK/output" || fail "unique index on clean data: $(tail -n 5 "$WORK/output")"
check_write web-old; FIRST="$WRITE_RESULT"
check_write web-old
expect "the first vote" "$FIRST" "HTTP 204, 1 new row(s)"
[[ "$WRITE_RESULT" == *", 0 new row(s)" ]] || fail "the second vote was stored in spite of the unique index"
ok "injected (c), a unique index over duplicates: check-release-migrations.sh refuses it (\"$REASON\"). Run anyway over $DUPLICATES rows with one value, MySQL answers 1062 Duplicate entry and leaves no index, no ledger row and all rows. On an empty table it is accepted, and the old web's second vote then fails: $WRITE_RESULT"

SCHEDULES="$(temporal schedule list --output json | tr -d '[:space:]')"
expect "Temporal Schedules" "${SCHEDULES:-[]}" "[]"
ok "no Temporal Schedule exists"
echo
echo "**Result: every step passed in ${SECONDS} s.**"
cat <<'LIMITS'

Limits of this rehearsal:

- The database has the full schema and almost no rows, so it says nothing about lock duration, query times, or pages that need contract and price data.
- linux/amd64 images can run emulated here: start times and drain times are not production's.
- There is no kamal-proxy and no Kamal. The script starts, checks and stops the containers in the same order, but the switch of public traffic is not tested.
- One workflow type (ArtisanJob) ran, with read-only commands. Replay of the other workflow types belongs to the history tests in orchestration/tests.
- Secrets are dummies and nothing outside answers, so no external API, backup, mail or Sentry call is tested.
LIMITS
[[ -z "$SOURCE_REF" ]] || echo "- The new version is mounted source over an older image, not its own image: its image build, Composer class map and built CSS/JS are not tested."
