#!/usr/bin/env bash
# No -e: every check reports its own row, and one failed check must not hide the others.
set -uo pipefail

usage() {
  cat <<'USAGE'
Usage: scripts/release-check.sh before [--role web|worker] [--migrations NAME,NAME] TAG
       scripts/release-check.sh after  [--role web|worker] TAG

Read-only facts about one production release, one sample per call, as a Markdown table.
A check that fails or cannot be read is a FAILED row, and the script then exits 1.

before  Current web and worker images, which must be valid rollback targets, the target image and
        its source commit on origin/main (runs git fetch), pending migrations against the approved
        list (default: none), /up, the newest database backup (at most 24 h old) and, when the
        worker role is in the release, the worker window: the deploy, a rollback and the watch must
        end before 04:00 Europe/Helsinki, never start between 04:00 and 09:00, and after 09:00 need
        final morning checkpoints of today.
after   Running tag and digest of each role of the release, /up, the Temporal pollers of the
        running worker, and the number of error lines in the logs of the last 10 minutes. Error
        lines are a number to compare with the baseline, not a failed check.

Without --role, the release has both roles.
USAGE
}

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "${SCRIPT_DIR}/production-reads.sh"

BACKUP_MAX_SECONDS=86400
# The weekly files-only backup has this name suffix (laravel/routes/console.php) and holds no database.
FILES_BACKUP_SUFFIX="-files.zip"
# Two drains (config/deploy.yml worker stop_timeout, 66 min) and two starts (deploy_timeout, 20 min):
# the deploy and its rollback. Then the 30-minute watch and 15 minutes of margin.
WORKER_BUDGET_MINUTES=$((2 * 66 + 2 * 20 + 30 + 15))

CHECKPOINTS_COMMAND="$(mysql_command 'SELECT c.effective_date, c.key, c.status, JSON_EXTRACT(c.metadata, \"$.scheduled_complete\") FROM data_freshness_checkpoints c WHERE c.effective_date >= UTC_DATE() - INTERVAL 1 DAY')"
BACKUPS_COMMAND="docker exec \"\$($(running_ids web) | head -n 1)\" php artisan tinker --execute='\$disk = Storage::disk(config(\"backup.backup.destination.disks.0\")); foreach (array_slice(array_reverse(\$disk->files(config(\"backup.backup.name\"))), 0, 10) as \$file) { echo \"backup \", \$disk->lastModified(\$file), \" \", \$disk->size(\$file), \" \", basename(\$file), PHP_EOL; }'"
POLLERS_COMMAND="docker exec -i \"\$($(running_ids worker) | head -n 1)\" /opt/orchestration/.venv/bin/python -"

container_log_command() {
  echo "docker logs --since 10m --tail 2000 \"\$($(running_ids "$1") | head -n 1)\" 2>&1"
}

# Laravel writes to one file on the volume that both roles mount. Only the header of an error line leaves
# the server. The filter is wider than Laravel's format, so that check_logs sees and refuses another one.
# `end` proves that the whole read succeeded: pipefail, and only status 1 of grep means "no match".
laravel_log_command() {
  echo "docker exec \"\$($(running_ids "$1") | head -n 1)\" bash -o pipefail -c 'tail -n 20000 /app/storage/logs/laravel.log | { grep -aoE \"^\\[[^]]{1,40}\\] ([^ ]{1,40}\\.)?(ERROR|CRITICAL|ALERT|EMERGENCY):?\" || [ \$? -eq 1 ]; } | tail -n 2000 && echo end'"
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
if ! valid_tag "$TAG"; then
  echo "TAG must be deploy-NNNNNN-<sha12>." >&2; exit 2
fi
if [[ "$ROLE" == worker && -n "$MIGRATIONS" ]]; then
  echo "--migrations does not apply to --role worker: the web role owns migrations." >&2; exit 2
fi
cd "$(git rev-parse --show-toplevel)" || exit 1

# Sets the time, and with it today's date, clock, hour, and the real minutes until the next 04:00 in
# Helsinki. A check reads the clock after its reads on the server, which can take long. zoneinfo handles
# the nights when the clock changes, and fails without time-zone data instead of falling back to UTC.
read_clock() {
  local clock
  NOW="$(date +%s)"
  if ! clock="$(python3 - "$NOW" <<'PY'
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
  read -r TODAY TIME HOUR MINUTES_TO_WINDOW <<<"$clock"
}
read_clock

FAILURES=0
ok() { echo "| $1 | OK | $2 |"; }
failed() { echo "| $1 | FAILED | $2 |"; FAILURES=$((FAILURES + 1)); }

check_health() {
  local status
  if status="$(health_status "$TAG")"; then ok "/up" "$status"; else failed "/up" "HTTP ${status}"; fi
}

check_target() {
  TARGET_DIGEST=""
  if TARGET_DIGEST="$(image_digest "$TAG")"; then
    ok "Target image" "\`${TAG}\` ${TARGET_DIGEST}"
  else
    failed "Target image" "\`${TAG}\` could not be read in GHCR"
  fi
}

# The image that a role runs now must stay deployable, because it is the rollback target.
check_current() {
  local digest
  if ! role_state "$1" || ! source_commit "$ROLE_TAG"; then
    failed "Current $1" "$PROBLEM"
  elif ! digest="$(image_digest "$ROLE_TAG")"; then
    failed "Current $1" "no rollback target: \`${ROLE_TAG}\` could not be read in GHCR"
  elif [[ " ${ROLE_DIGESTS} " != *" ${digest} "* ]]; then
    failed "Current $1" "no rollback target: \`${ROLE_TAG}\` runs ${ROLE_DIGESTS}, but resolves to ${digest} in GHCR"
  else
    ok "Current $1" "\`${ROLE_TAG}\` ${ROLE_DIGESTS}"
  fi
}

check_migrations() {
  if ! source_commit "$TAG"; then
    failed "Source commit" "$PROBLEM"
    failed "Pending migrations" "unknown without a valid source commit"
    return
  fi
  ok "Source commit" "$COMMIT"
  if migrations_approved "${ROLE:-web}" "$COMMIT" "$MIGRATIONS"; then
    ok "Pending migrations" "$(one_line "$PENDING")"
  else
    failed "Pending migrations" "$PROBLEM"
  fi
}

check_backup() {
  local lines epoch age
  if ! lines="$(production_read "$BACKUPS_COMMAND")"; then
    failed "Newest database backup" "the backup list could not be read"; return
  fi
  read_clock
  epoch="$(awk -v suffix="$FILES_BACKUP_SUFFIX" '
    $1 == "backup" && $2 ~ /^[0-9]+$/ && $3 ~ /^[0-9]+$/ && $3 > 0 && $NF ~ /\.zip$/ \
      && substr($NF, length($NF) - length(suffix) + 1) != suffix && $2 + 0 > newest { newest = $2 + 0 }
    END { if (newest) printf "%d", newest }' <<<"$lines")"
  if [[ -z "$epoch" ]]; then
    failed "Newest database backup" "no database backup found"; return
  fi
  age=$((NOW - epoch))
  if (( age < 0 )); then
    failed "Newest database backup" "its time is in the future"
  elif (( age > BACKUP_MAX_SECONDS )); then
    failed "Newest database backup" "$((age / 3600)) h $((age % 3600 / 60)) min $((age % 60)) s old (limit 24 h)"
  else
    ok "Newest database backup" "$((age / 3600)) h $((age % 3600 / 60)) min old"
  fi
}

check_window() {
  local rows key status complete final=1 facts=""
  if [[ "$ROLE" == web ]]; then
    ok "Worker window" "not applicable to a web-only release"; return
  fi
  rows="$(production_read "$CHECKPOINTS_COMMAND")" || rows=unreadable
  read_clock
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
  if [[ "$rows" == unreadable ]]; then
    failed "Morning checkpoints" "could not be read"; return
  fi
  for key in eex_futures morning_retail morning_forecast; do
    read -r status complete <<<"$(awk -v day="$TODAY" -v key="$key" '$1 == day && $2 == key { print $3, $4 }' <<<"$rows")"
    # Final: `failed`, which the morning chain never starts again, and `ready`. A manual consumer run also
    # writes `ready`; only scheduled_complete closes the scheduled lane (MorningReadiness, MorningChain).
    case "${key}:${status}:${complete}" in
      *:failed:*|eex_futures:ready:*|morning_*:ready:true) ;;
      morning_*:ready:*) final=0; status="ready without scheduled_complete" ;;
      *) final=0 ;;
    esac
    facts="${facts}${key} ${status:-missing}, "
  done
  facts="${facts%, } (${TODAY})"
  if (( final )); then ok "Morning checkpoints" "$facts"; else failed "Morning checkpoints" "NOT FINAL: ${facts}"; fi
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
  local role log count code
  for role in ${ROLE:-web worker}; do
    if ! log="$(production_read "$(container_log_command "$role")")"; then
      failed "Error lines, ${role} container" "the log could not be read"; continue
    fi
    # grep prints 0 and returns 1 for "no match". Every other pair is an error of the search itself.
    code=0
    count="$(grep -cE '(^|[^A-Za-z])(ERROR|CRITICAL|ALERT|EMERGENCY|FATAL)([^A-Za-z]|$)|PHP (Fatal|Parse) error|"level":"(error|fatal|panic)"' <<<"$log")" || code=$?
    if [[ ! "$code:$count" =~ ^(0:[1-9][0-9]*|1:0)$ ]]; then
      failed "Error lines, ${role} container" "the log could not be searched"; continue
    fi
    ok "Error lines, ${role} container" "${count} in the last 10 min (at most 2,000 lines read)"
  done
  if ! log="$(production_read "$(laravel_log_command "${ROLE:-web}")")"; then
    failed "Error lines, laravel.log" "the log could not be read"; return
  fi
  # Fails without the end marker or with a line of another format.
  read_clock
  if count="$(python3 - "$NOW" "$log" 2>/dev/null <<'PY'
import re
import sys
from datetime import datetime, timezone

*lines, end = sys.argv[2].split("\n")
if end != "end":
    sys.exit(1)
line_format = re.compile(r"\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] [a-z]+\.(?:ERROR|CRITICAL|ALERT|EMERGENCY):")
times = [datetime.fromisoformat(line_format.fullmatch(line)[1]).replace(tzinfo=timezone.utc) for line in lines]
print(sum(time.timestamp() > int(sys.argv[1]) - 600 for time in times))
PY
  )"; then
    ok "Error lines, laravel.log" "${count} in the last 10 min (both roles; last 20,000 lines read, at most 2,000 counted)"
  else
    failed "Error lines, laravel.log" "the log was cut off or has an unknown line"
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
  if ! fetch_main; then failed "origin/main" "$PROBLEM"; fi
  check_current web
  check_current worker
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
