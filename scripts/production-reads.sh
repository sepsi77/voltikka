# Read-only production facts for deploy-image.sh and release-check.sh. Source it from the
# repository root. It must run in macOS bash 3.2 and in Linux bash.
#
# Every read on the server goes through production_read with one of the fixed command strings
# below. scripts/AGENTS.md lists them word for word, because the restricted SSH command of
# taskbuddy-de will allow exactly those strings: change both together (ReleaseScriptsTest checks it).

IMAGE_REPO="ghcr.io/sepsi77/voltikka"
HEALTH_URL="https://voltikka.fi/up"

# Replaces the whole transport command, for example "ssh -i /path/key voltikka-release".
read -r -a PRODUCTION_SSH <<<"${VOLTIKKA_PRODUCTION_SSH:-ssh -o BatchMode=yes -o ConnectTimeout=10 -o ServerAliveInterval=15 breezily-vps}"

# production_read COMMAND [STDIN_FILE]
production_read() {
  "${PRODUCTION_SSH[@]}" "$1" <"${2:-/dev/null}"
}

# The running container of one role. Kamal sets both labels (config/deploy.yml `service`, role name).
running_ids() {
  echo "docker ps -q --filter label=service=voltikka --filter label=role=$1 --filter status=running"
}

# One line per running container: the image reference it was started with, and the registry digests
# of the image it really runs (by image ID, because a tag on the host can move).
containers_command() {
  echo "for id in \$($(running_ids "$1")); do echo \"\$(docker inspect -f '{{.Config.Image}}' \$id) \$(docker image inspect -f '{{json .RepoDigests}}' \$(docker inspect -f '{{.Image}}' \$id))\"; done"
}

# The password stays inside the database container.
mysql_command() {
  echo "docker exec voltikka-db sh -c 'MYSQL_PWD=\"\$MYSQL_PASSWORD\" exec mysql --batch --skip-column-names --user=\"\$MYSQL_USER\" --execute=\"$1\" \"\$MYSQL_DATABASE\"'"
}

MIGRATIONS_COMMAND="$(mysql_command 'SELECT migration FROM migrations ORDER BY id')"

# role_state web|worker: sets ROLE_TAG and ROLE_DIGESTS of the one running container, or PROBLEM.
role_state() {
  local role="$1" lines reference
  ROLE_TAG=""; ROLE_DIGESTS=""; PROBLEM=""
  if ! lines="$(production_read "$(containers_command "$role")")"; then
    PROBLEM="the ${role} container could not be read"; return 1
  fi
  if [[ -z "$lines" ]]; then
    PROBLEM="no running ${role} container"; return 1
  fi
  if [[ "$lines" == *$'\n'* ]]; then
    PROBLEM="more than one running ${role} container"; return 1
  fi
  reference="${lines%% *}"
  ROLE_DIGESTS="$(grep -oE "${IMAGE_REPO}@sha256:[0-9a-f]{64}" <<<"${lines#* }" | sed 's/.*@//' | tr '\n' ' ')"
  ROLE_DIGESTS="${ROLE_DIGESTS% }"
  if [[ "$reference" != "${IMAGE_REPO}:"* || -z "$ROLE_DIGESTS" ]]; then
    PROBLEM="the ${role} container runs an unknown image (${reference})"; return 1
  fi
  ROLE_TAG="${reference#"${IMAGE_REPO}:"}"
}

# role_runs web|worker TAG DIGEST: the role runs exactly this tag and this registry digest.
role_runs() {
  role_state "$1" || return 1
  if [[ "$ROLE_TAG" != "$2" ]]; then
    PROBLEM="the $1 container runs ${ROLE_TAG}, not $2"; return 1
  fi
  if [[ " ${ROLE_DIGESTS} " != *" $3 "* ]]; then
    PROBLEM="the $1 container runs digest ${ROLE_DIGESTS}, not $3"; return 1
  fi
}

# The registry digest that a tag resolves to now.
image_digest() {
  local digest
  digest="$(docker buildx imagetools inspect --format '{{.Manifest.Digest}}' "${IMAGE_REPO}:$1" 2>/dev/null)" || return 1
  [[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]] || return 1
  echo "$digest"
}

valid_tag() {
  [[ "$1" =~ ^deploy-[0-9]{6}-[0-9a-f]{12}$ ]]
}

# Every source check compares with this fresh origin/main.
fetch_main() {
  git fetch --quiet origin main && return 0
  PROBLEM="origin/main could not be fetched"; return 1
}

# source_commit TAG: sets COMMIT to the full source commit of deploy-NNNNNN-<sha12>, or PROBLEM. The
# commit must be on origin/main (call fetch_main first). An older one is valid: a rollback needs it.
source_commit() {
  COMMIT=""; PROBLEM=""
  if ! valid_tag "$1"; then
    PROBLEM="'$1' is not a deploy-NNNNNN-<sha12> tag"; return 1
  fi
  if ! COMMIT="$(git rev-parse --verify --quiet "${1##*-}^{commit}")" || [[ "$COMMIT" != "${1##*-}"* ]]; then
    PROBLEM="this clone does not have the source commit ${1##*-} of $1"; return 1
  fi
  if ! git merge-base --is-ancestor "$COMMIT" origin/main; then
    PROBLEM="the source commit ${1##*-} of $1 is not on origin/main"; return 1
  fi
}

# Every line is one migration name.
migration_names() {
  local LC_ALL=C name
  while IFS= read -r name; do
    [[ "$name" =~ ^[0-9]{4}(_[0-9]{2}){2}_[0-9]{6}_[A-Za-z0-9_]+$ ]] || return 1
  done <<<"$1"
}

# Sorted names, one per line, from the --migrations list a,b. Fails on anything else.
migration_list() {
  local names
  names="$(tr ',' '\n' <<<"$1" | sed '/^$/d' | LC_ALL=C sort -u)" || return 1
  [[ -z "$names" ]] || migration_names "$names" || return 1
  echo "$names"
}

# pending_migrations COMMIT: sets PENDING (sorted names, one per line) to the migration files of
# the commit that are not in the live migrations table, or PROBLEM. docker-entrypoint.sh applies
# exactly these when a web container of that image starts.
pending_migrations() {
  local files ledger
  PENDING=""; PROBLEM=""
  # Git puts a path with an unusual character in quotes, so its line ends in .php" and is refused below.
  if ! files="$(git ls-tree --name-only "$1" -- laravel/database/migrations/)" \
    || ! files="$(sed -n -e 's#^.*/##' -e '/\.php"*$/p' <<<"$files" | sed 's/\.php$//' | LC_ALL=C sort)" || [[ -z "$files" ]]; then
    PROBLEM="the migration files of commit $1 could not be read"; return 1
  fi
  if ! migration_names "$files"; then
    PROBLEM="commit $1 has a migration file with an unsupported name (YYYY_MM_DD_NNNNNN_ and then only A-Z, a-z, 0-9 and _)"; return 1
  fi
  if ! ledger="$(production_read "$MIGRATIONS_COMMAND")" || ! migration_names "$ledger" || ! ledger="$(LC_ALL=C sort -u <<<"$ledger")"; then
    PROBLEM="the live migrations table could not be read"; return 1
  fi
  if ! PENDING="$(LC_ALL=C comm -23 <(echo "$files") <(echo "$ledger"))"; then
    PROBLEM="the migration files and the live migrations table could not be compared"; return 1
  fi
}

# migrations_approved ROLE COMMIT EXPECTED: the pending set equals the approved list, or PROBLEM.
migrations_approved() {
  pending_migrations "$2" || return 1
  [[ "$PENDING" == "$3" ]] && return 0
  if [[ "$1" == worker ]]; then
    PROBLEM="the image has migrations that production lacks ($(one_line "$PENDING")); the web role owns migrations, so deploy web first"
  else
    PROBLEM="pending migrations are $(one_line "$PENDING"), but the approved list is $(one_line "$3")"
  fi
  return 1
}

one_line() {
  if [[ -z "$1" ]]; then echo "none"; else tr '\n' ',' <<<"$1" | sed 's/,$//; s/,/, /g'; fi
}

# health_status TAG: prints the HTTP status of /up. Succeeds only for 200 in a complete transfer: curl
# can print 200 and still fail when the answer breaks off.
health_status() {
  local status code=0
  status="$(curl -s --connect-timeout 10 --max-time 30 -o /dev/null -w '%{http_code}' "${HEALTH_URL}?deploy=$1")" || code=$?
  if (( code != 0 )); then
    echo "${status:-no status}, curl exit ${code}"; return 1
  fi
  echo "${status:-no status}"
  [[ "$status" == 200 ]]
}
