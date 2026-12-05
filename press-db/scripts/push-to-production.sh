#!/usr/bin/env bash
# One-time first load (VOL-51): copy the local press-db database, with its 12-month backfill, to
# the production storage volume, so production does not repeat the research. Refuses to overwrite
# an existing production database. A production data change: run it only when approved.
#   bash press-db/scripts/push-to-production.sh [local-db]
set -euo pipefail
LOCAL_DB="${1:-$(cd "$(dirname "$0")/.." && pwd)/data/press.db}"
HOST=breezily-vps
TARGET=/app/storage/app/press-db/press.db
SNAPSHOT=$(mktemp -d)/press.db

# A consistent single-file copy (the WAL is folded in), checked before it leaves the machine.
sqlite3 "$LOCAL_DB" ".backup '$SNAPSHOT'"
[ "$(sqlite3 "$SNAPSHOT" 'PRAGMA integrity_check;')" = ok ] || { echo "integrity check failed" >&2; exit 1; }
sqlite3 "$SNAPSHOT" 'PRAGMA journal_mode=WAL;' >/dev/null
echo "snapshot: $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM articles') articles, $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM journalists') journalists, $(sqlite3 "$SNAPSHOT" 'SELECT COUNT(*) FROM contacts') contacts"

# Any running Voltikka container mounts the voltikka-storage volume at /app/storage.
CONTAINER=$(ssh "$HOST" 'docker ps --format "{{.Names}}" | grep -m1 "^voltikka-web-"')
[ -n "$CONTAINER" ] || { echo "no voltikka-web container running" >&2; exit 1; }
if ssh "$HOST" "docker exec $CONTAINER test -e $TARGET"; then
  echo "refusing: $TARGET already exists in production" >&2; exit 1
fi

REMOTE_TMP=$(ssh "$HOST" 'mktemp')
scp -q "$SNAPSHOT" "$HOST:$REMOTE_TMP"
ssh "$HOST" "set -e; docker exec $CONTAINER mkdir -p $(dirname "$TARGET"); \
  docker cp $REMOTE_TMP $CONTAINER:$TARGET; rm -f $REMOTE_TMP; \
  docker exec $CONTAINER sh -c 'chmod 600 $TARGET; ls -l $TARGET'"
rm -f "$SNAPSHOT"
echo "copied to $HOST:$TARGET (container $CONTAINER)"
