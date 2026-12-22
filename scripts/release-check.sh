#!/usr/bin/env bash
# No -e: every check reports its own row, and one failed check must not hide the others.
set -uo pipefail

usage() {
  cat <<'USAGE'
Usage: scripts/release-check.sh before [--role web|worker] [--migrations NAME,NAME] TAG
       scripts/release-check.sh after  [--role web|worker] TAG

Read-only facts about one production release, one sample per call, as a Markdown table.
A check that fails or cannot be read is a FAILED row, and the script then exits 1.

before  Current web and worker images, the target image and its source commit, pending migrations
        against the approved list (default: none), /up, the newest database backup (at most 24 h
        old) and, when the worker role is in the release, the worker window: the deploy, a
        rollback and the watch must end before 04:00 Europe/Helsinki, never start between 04:00
        and 09:00, and after 09:00 need final morning checkpoints of today.
after   Running tag and digest of each role of the release, /up, the Temporal pollers of the
        running worker, and the number of error lines in the logs of the last 10 minutes. Error
        lines are a number to compare with the baseline, not a failed check.

Without --role, the release has both roles.
USAGE
}

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "${SCRIPT_DIR}/production-reads.sh"

BACKUP_MAX_MINUTES=1440
# Two drains (config/deploy.yml worker stop_timeout, 66 min) and two starts (deploy_timeout, 20 min):
# the deploy and its rollback. Then the 30-minute watch and 15 minutes of margin.
WORKER_BUDGET_MINUTES=$((2 * 66 + 2 * 20 + 30 + 15))

CHECKPOINTS_COMMAND="$(mysql_command 'SELECT c.effective_date, c.key, c.status FROM data_freshness_checkpoints c WHERE c.effective_date >= UTC_DATE() - INTERVAL 1 DAY')"
BACKUPS_COMMAND="docker exec \"\$($(running_ids web) | head -n 1)\" php artisan tinker --execute='\$disk = Storage::disk(config(\"backup.backup.destination.disks.0\")); foreach (array_slice(array_reverse(\$disk->files(config(\"backup.backup.name\"))), 0, 10) as \$file) { echo \"backup \", \$disk->lastModified(\$file), \" \", \$disk->size(\$file), PHP_EOL; }'"
POLLERS_COMMAND="docker exec -i \"\$($(running_ids worker) | head -n 1)\" /opt/orchestration/.venv/bin/python -"

container_log_command() {
  echo "docker logs --since 10m --tail 2000 \"\$($(running_ids "$1") | head -n 1)\" 2>&1"
}

# Laravel writes to one file on the volume that both roles mount. Only time and level leave the server.
laravel_log_command() {
  echo "docker exec \"\$($(running_ids "$1") | head -n 1)\" sh -c 'test -r /app/storage/logs/laravel.log || exit 1; tail -n 20000 /app/storage/logs/laravel.log | grep -aoE \"^\\[[0-9: -]+\\] [a-z]+\\.(ERROR|CRITICAL|ALERT|EMERGENCY):\" | tail -n 2000; echo end'"
}

MODE=""; TAG=""; ROLE=""; MIGRATIONS=""
case "${1:-}" in
  before|after) MODE="$1"; shift ;;
  --help|-h) usage; exit 0 ;;
  *) usage >&2; exit 2 ;;
esac
while [[ $# -gt 0 ]]; do
  case "$1" in
    --role)
      case "${2:-}" in web|worker) ROLE="$2"; shift 2 ;; *) echo "--role needs web or worker." >&2; exit 2 ;; esac ;;
    --migrations)
      if [[ "$MODE" != before || $# -lt 2 ]] || ! MIGRATIONS="$(migration_list "$2")"; then
        echo "--migrations needs migration names without .php, separated by commas, and the mode before." >&2; exit 2
      fi
      shift 2 ;;
    --help|-h) usage; exit 0 ;;
    -*) echo "Unknown argument: $1" >&2; exit 2 ;;
    *) if [[ -n "$TAG" ]]; then echo "Only one TAG is allowed." >&2; exit 2; fi; TAG="$1"; shift ;;
  esac
done
if [[ ! "$TAG" =~ ^deploy-[0-9]{6}-[0-9a-f]{12}$ ]]; then
  echo "TAG must be deploy-NNNNNN-<sha12>." >&2; exit 2
fi
if [[ "$ROLE" == worker && -n "$MIGRATIONS" ]]; then
  echo "--migrations does not apply to --role worker: the web role owns migrations." >&2; exit 2
fi
cd "$(git rev-parse --show-toplevel)" || exit 1

NOW="$(date +%s)"
# Today's date, clock, hour, and the real minutes until the next 04:00 in Helsinki. zoneinfo handles
# the nights when the clock changes, and fails without time-zone data instead of falling back to UTC.
if ! CLOCK="$(python3 - "$NOW" <<'PY'
import sys
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo

zone = ZoneInfo("Europe/Helsinki")
now = datetime.fromtimestamp(int(sys.argv[1]), zone)
day = now.date() + timedelta(days=0 if now.hour < 4 else 1)
window = datetime(day.year, day.month, day.day, 4, tzinfo=zone)
print(now.date(), f"{now:%H:%M}", now.hour, int(window.timestamp() - now.timestamp()) // 60)
PY
)"; then
  echo "FAILED: the Helsinki time could not be read (python3 with time-zone data)." >&2; exit 1
fi
read -r TODAY TIME HOUR MINUTES_TO_WINDOW <<<"$CLOCK"

FAILURES=0
ok() { echo "| $1 | OK | $2 |"; }
failed() { echo "| $1 | FAILED | $2 |"; FAILURES=$((FAILURES + 1)); }

check_health() {
  local status
  status="$(health_status "$TAG")"
  if [[ "$status" == 200 ]]; then ok "/up" "200"; else failed "/up" "HTTP ${status:-no answer}"; fi
}

check_target() {
  TARGET_DIGEST=""
  if TARGET_DIGEST="$(image_digest "$TAG")"; then
    ok "Target image" "\`${TAG}\` ${TARGET_DIGEST}"
  else
    failed "Target image" "\`${TAG}\` could not be read in GHCR"
  fi
}

check_migrations() {
  local commit
  if ! commit="$(source_commit "$TAG")"; then
    failed "Source commit" "this clone does not have ${TAG##*-} (git fetch origin)"
    failed "Pending migrations" "unknown without the source commit"
    return
  fi
  ok "Source commit" "$commit"
  if migrations_approved "${ROLE:-web}" "$commit" "$MIGRATIONS"; then
    ok "Pending migrations" "$(one_line "$PENDING")"
  else
    failed "Pending migrations" "$PROBLEM"
  fi
}

check_backup() {
  local lines minutes
  if ! lines="$(production_read "$BACKUPS_COMMAND")"; then
    failed "Newest database backup" "the backup list could not be read"; return
  fi
  # The weekly files-only backup (Sunday 02:30, laravel/routes/console.php) is in the same folder
  # and holds no database, so an archive of Sunday 02:00-02:59 does not count.
  if ! minutes="$(python3 - "$NOW" "$lines" 2>/dev/null <<'PY'
import re
import sys
from datetime import datetime
from zoneinfo import ZoneInfo

times = []
for epoch, size in re.findall(r"^backup (\d+) (\d+)$", sys.argv[2], re.M):
    taken = datetime.fromtimestamp(int(epoch), ZoneInfo("Europe/Helsinki"))
    if int(size) > 0 and not (taken.isoweekday() == 7 and taken.hour == 2):
        times.append(int(epoch))
print((int(sys.argv[1]) - max(times)) // 60)
PY
  )"; then
    failed "Newest database backup" "no database backup found"
  elif (( minutes < 0 || minutes > BACKUP_MAX_MINUTES )); then
    failed "Newest database backup" "$((minutes / 60)) h $((minutes % 60)) min old (limit 24 h)"
  else
    ok "Newest database backup" "$((minutes / 60)) h $((minutes % 60)) min old"
  fi
}

check_window() {
  local rows key status facts=""
  if [[ "$ROLE" == web ]]; then
    ok "Worker window" "not applicable to a web-only release"; return
  fi
  if (( HOUR >= 4 && HOUR < 9 )); then
    failed "Worker window" "${TIME} Helsinki is inside 04:00-09:00"; return
  fi
  if (( MINUTES_TO_WINDOW <= WORKER_BUDGET_MINUTES )); then
    failed "Worker window" "${MINUTES_TO_WINDOW} min until 04:00 Helsinki, but the release needs ${WORKER_BUDGET_MINUTES} min"; return
  fi
  ok "Worker window" "${MINUTES_TO_WINDOW} min until 04:00 Helsinki, the release needs ${WORKER_BUDGET_MINUTES} min"
  if (( HOUR < 9 )); then
    ok "Morning checkpoints" "today's morning run has not started"; return
  fi
  if ! rows="$(production_read "$CHECKPOINTS_COMMAND")"; then
    failed "Morning checkpoints" "could not be read"; return
  fi
  for key in eex_futures morning_retail morning_forecast; do
    status="$(awk -v day="$TODAY" -v key="$key" '$1 == day && $2 == key { print $3 }' <<<"$rows")"
    facts="${facts}${key} ${status:-missing}, "
    # Final statuses only: running, waiting, a missing row and any unknown status are not final.
    case "$status" in ready|failed|incomplete) ;; *) facts="NOT FINAL: ${facts}" ;; esac
  done
  facts="${facts%, } (${TODAY})"
  case "$facts" in "NOT FINAL"*) failed "Morning checkpoints" "$facts" ;; *) ok "Morning checkpoints" "$facts" ;; esac
}

check_pollers() {
  local ages
  if ages="$(production_read "$POLLERS_COMMAND" "${SCRIPT_DIR}/temporal-pollers.py")" \
    && [[ "$ages" =~ ^workflow=[0-9]+s\ activity=[0-9]+s$ ]]; then
    ok "Worker pollers" "this container last polled: ${ages}"
  else
    failed "Worker pollers" "the running worker is not proved to poll both task queues"
  fi
}

check_logs() {
  local role log count
  for role in ${ROLE:-web worker}; do
    if ! log="$(production_read "$(container_log_command "$role")")"; then
      failed "Error lines, ${role} container" "the log could not be read"; continue
    fi
    count="$(grep -cE '(^|[^A-Za-z])(ERROR|CRITICAL|ALERT|EMERGENCY|FATAL)([^A-Za-z]|$)|PHP (Fatal|Parse) error|"level":"(error|fatal|panic)"' <<<"$log")"
    ok "Error lines, ${role} container" "${count} in the last 10 min (at most 2,000 lines read)"
  done
  if ! log="$(production_read "$(laravel_log_command "${ROLE:-web}")")" || [[ "$log" != *end ]]; then
    failed "Error lines, laravel.log" "the log could not be read"; return
  fi
  if count="$(python3 - "$NOW" "$log" <<'PY'
import re
import sys
from datetime import datetime, timezone

times = re.findall(r"^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\]", sys.argv[2], re.M)
recent = [t for t in times if datetime.fromisoformat(t).replace(tzinfo=timezone.utc).timestamp() > int(sys.argv[1]) - 600]
print(len(recent))
PY
  )"; then
    ok "Error lines, laravel.log" "${count} in the last 10 min (both roles; last 20,000 lines read, at most 2,000 counted)"
  else
    failed "Error lines, laravel.log" "the log could not be parsed"
  fi
}

echo "## Release check \`${MODE}\` ${TAG} (${ROLE:-web and worker})"
echo
echo "Sampled ${TODAY} ${TIME} Europe/Helsinki."
echo
echo "| Check | Result | Value |"
echo "|---|---|---|"

check_target
if [[ "$MODE" == before ]]; then
  for role in web worker; do
    if role_state "$role"; then ok "Current ${role}" "\`${ROLE_TAG}\` ${ROLE_DIGESTS}"; else failed "Current ${role}" "$PROBLEM"; fi
  done
  check_migrations
  check_health
  check_backup
  check_window
else
  for role in ${ROLE:-web worker}; do
    if role_runs "$role" "$TAG" "$TARGET_DIGEST"; then ok "Running ${role}" "\`${ROLE_TAG}\` ${ROLE_DIGESTS}"; else failed "Running ${role}" "$PROBLEM"; fi
  done
  check_health
  if [[ "$ROLE" != web ]]; then check_pollers; fi
  check_logs
fi

echo
if (( FAILURES > 0 )); then
  echo "Result: FAILED (${FAILURES})"
  exit 1
fi
echo "Result: OK"
