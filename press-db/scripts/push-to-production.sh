#!/usr/bin/env bash
# One-time first load (VOL-51): copy the local press-db database, with its 12-month backfill, to
# the production storage volume, so production does not repeat the research. Without --apply it
# only checks and prints the plan. It never overwrites a production database.
#   bash press-db/scripts/push-to-production.sh [--apply] [local-db]
set -euo pipefail
APPLY=0
if [ "${1:-}" = "--apply" ]; then APPLY=1; shift; fi
LOCAL_DB="${1:-$(cd "$(dirname "$0")/.." && pwd)/data/press.db}"
HOST=breezily-vps
TARGET=/app/storage/app/press-db/press.db
WORK=$(mktemp -d)
SNAPSHOT=$WORK/press.db
trap 'rm -rf "$WORK"' EXIT

# A consistent single-file copy (the WAL is folded in), checked before it leaves the machine.
sqlite3 "$LOCAL_DB" ".backup '$SNAPSHOT'"
[ "$(sqlite3 "$SNAPSHOT" 'PRAGMA integrity_check;')" = ok ] || { echo "integrity check failed" >&2; exit 1; }
sqlite3 "$SNAPSHOT" 'PRAGMA journal_mode=WAL;' >/dev/null
echo "snapshot: $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM articles') articles, $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM journalists') journalists, $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM contacts') contacts, $(du -h "$SNAPSHOT" | cut -f1)"

# Any running Voltikka web container mounts the voltikka-storage volume at /app/storage.
CONTAINER=$(ssh "$HOST" 'docker ps --format "{{.Names}}" | grep -m1 "^voltikka-web-"') || true
[ -n "$CONTAINER" ] || { echo "no voltikka-web container found (or ssh failed)" >&2; exit 1; }
# Exit 0: absent. Exit 1: present. Anything else (ssh or docker failure): stop.
set +e
ssh "$HOST" "docker exec $CONTAINER sh -c 'if [ -e $TARGET ]; then exit 1; else exit 0; fi'"
state=$?
set -e
case $state in
  0) ;;
  1) echo "refusing: $TARGET already exists in production" >&2; exit 1 ;;
  *) echo "could not check $TARGET (exit $state)" >&2; exit 1 ;;
esac

if [ "$APPLY" -ne 1 ]; then
  echo "plan: copy the snapshot to $HOST:$TARGET through container $CONTAINER. Run again with --apply."
  exit 0
fi

REMOTE_TMP=$(ssh "$HOST" 'mktemp')
scp -q "$SNAPSHOT" "$HOST:$REMOTE_TMP"
# Copy to a staging name of this run in the volume, then link it into place: `ln` fails if the
# target appeared in the meantime, so an existing database is never overwritten, and a second run
# never publishes this run's half-written file. Both roles run as root.
STAGE="$TARGET.incoming.$(date +%s).$$"
ssh "$HOST" "set -e; docker exec $CONTAINER mkdir -p $(dirname "$TARGET"); \
  docker cp $REMOTE_TMP $CONTAINER:$STAGE; rm -f $REMOTE_TMP; \
  docker exec $CONTAINER sh -c 'ln $STAGE $TARGET; s=\$?; rm -f $STAGE; [ \$s -eq 0 ] && chown root:root $TARGET && chmod 600 $TARGET && ls -l $TARGET'"
echo "copied to $HOST:$TARGET (container $CONTAINER)"
