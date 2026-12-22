#!/usr/bin/env bash
set -euo pipefail

usage() {
  cat <<'USAGE'
Usage: scripts/deploy-image.sh [--yes] [--morning-checks-passed] [--role web|worker]
                               [--digest sha256:...] [--migrations NAME,NAME] TAG

Deploy one immutable GHCR image tag, which scripts/build-and-push-image.sh has already pushed,
to Voltikka production on the Breezily VPS with Kamal (config/deploy.yml). Without --role,
both roles (web and worker) get the tag. This is a PRODUCTION MUTATION: get explicit user
confirmation first.

The script:
- refuses `latest`, any other tag that is not deploy-NNNNNN-<sha12>, and a tag whose source commit
  is not on origin/main
- refuses a checkout whose HEAD is not on origin/main, or that has local changes in config/ or
  .kamal/: Kamal reads the deploy config and the secret list from this checkout
- when the worker role is deployed: refuses to run between 04:00 and 09:00 Europe/Helsinki,
  unless --morning-checks-passed is given: the Temporal MorningChain (EEX futures import, contract
  import, morning consumers) runs in the worker, and a worker deploy restarts the EEX step. Use
  the flag only after today's eex_futures, morning_retail and morning_forecast checkpoints have a
  final status (ready or a terminal failure, never running or waiting). Since the morning group
  moved to Temporal (2026-11-16), a web deploy does not stop a morning run, so the window does
  not apply to --role web.
- checks that the image exists in GHCR, and with --digest that the tag resolves to that digest
- compares the pending migrations (migration files of the tag's source commit that are not in the
  live migrations table) with --migrations, and refuses unless the two are equal. Without the
  option, none may be pending: a web container applies them on start. --role worker takes no
  --migrations: the web role owns migrations
- asks for the word "deploy" unless --yes is given
- repeats the checkout, source, digest, migration and window checks just before the deploy
- runs `kamal deploy --skip-push --version TAG` (with --roles for one role), then checks
  that each deployed role runs this tag and digest, and https://voltikka.fi/up. Kamal itself stops
  the old worker only after the new one is healthy (connected to Temporal; config/deploy.yml
  health-cmd), else it stops the new one.

Rollback is the same command with an earlier known-good tag.

Examples:
  scripts/deploy-image.sh deploy-000027-aeaaee327859
  scripts/deploy-image.sh --role worker deploy-000027-aeaaee327859
  scripts/deploy-image.sh --yes --morning-checks-passed deploy-000027-aeaaee327859
  scripts/deploy-image.sh --role web --migrations 2026_12_23_000001_create_x_table deploy-000063-0123456789ab
USAGE
}

source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/production-reads.sh"

TAG=""
ASSUME_YES=0
MORNING_CHECKS_PASSED=0
ROLE=""
DIGEST=""
MIGRATIONS=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --yes|-y) ASSUME_YES=1; shift ;;
    --morning-checks-passed) MORNING_CHECKS_PASSED=1; shift ;;
    --role)
      if [[ $# -lt 2 ]]; then echo "--role needs web or worker." >&2; exit 2; fi
      ROLE="$2"; shift 2 ;;
    --digest)
      if [[ ! "${2:-}" =~ ^sha256:[0-9a-f]{64}$ ]]; then echo "--digest needs sha256:<64 hex>." >&2; exit 2; fi
      DIGEST="$2"; shift 2 ;;
    --migrations)
      if [[ $# -lt 2 ]] || ! MIGRATIONS="$(migration_list "$2")"; then
        echo "--migrations needs migration names without .php, separated by commas." >&2; exit 2
      fi
      shift 2 ;;
    --help|-h) usage; exit 0 ;;
    -*) echo "Unknown argument: $1" >&2; usage >&2; exit 2 ;;
    *)
      if [[ -n "$TAG" ]]; then
        echo "Only one TAG is allowed." >&2
        exit 2
      fi
      TAG="$1"
      shift
      ;;
  esac
done

case "$ROLE" in
  "") ROLES_ARGS=(); WINDOW_APPLIES=1
    EFFECT="Kamal starts both new containers; kamal-proxy switches web traffic after /up answers, and the old worker stops only after the new one has connected to Temporal. A run in the old web scheduler stops; on the old worker, interruptible commands repeat on the new one and claim-based commands finish within the drain (up to 66 min)." ;;
  web) ROLES_ARGS=(--roles web); WINDOW_APPLIES=0
    EFFECT="Kamal starts the new web container; kamal-proxy switches traffic after /up answers, then the old container stops. A run in the old web scheduler stops." ;;
  worker) ROLES_ARGS=(--roles worker); WINDOW_APPLIES=1
    EFFECT="Kamal starts the new Temporal worker and stops the old one only after the new one has connected; on the old worker, interruptible commands repeat on the new one and claim-based commands finish within the drain (up to 66 min)." ;;
  *) echo "Unknown role '${ROLE}': use web or worker." >&2; exit 2 ;;
esac

if [[ "$ROLE" == worker && -n "$MIGRATIONS" ]]; then
  echo "--migrations does not apply to --role worker: the web role owns migrations." >&2
  exit 2
fi

if [[ -z "$TAG" ]]; then
  echo "Missing TAG." >&2
  usage >&2
  exit 2
fi

if ! valid_tag "$TAG"; then
  echo "Refusing tag '${TAG}': expected deploy-NNNNNN-<sha12> from scripts/build-and-push-image.sh." >&2
  exit 1
fi

cd "$(git rev-parse --show-toplevel)"
check_checkout() {
  if ! fetch_main; then
    echo "Refusing: ${PROBLEM}." >&2
    exit 1
  fi
  if ! git merge-base --is-ancestor HEAD origin/main; then
    echo "Refusing: HEAD $(git rev-parse --short=12 HEAD) is not on origin/main. Deploy from a clean checkout of main." >&2
    exit 1
  fi
  if [[ -n "$(git status --porcelain -- config .kamal)" ]]; then
    echo "Refusing: config/ or .kamal/ has local changes. Kamal must use the committed config." >&2
    exit 1
  fi
}
check_checkout

# The hard window of the worker role. It runs again as the last check before Kamal, because the reads
# and the prompt can take long.
check_window() {
  local hour
  if (( ! WINDOW_APPLIES || MORNING_CHECKS_PASSED )); then return 0; fi
  # Without time-zone data, date silently answers in UTC and the window would be hours off.
  if [[ "$(TZ=Europe/Helsinki date +%z)" != +0[23]00 ]]; then
    echo "Refusing: this machine has no time-zone data for Europe/Helsinki." >&2
    exit 1
  fi
  hour="$(TZ=Europe/Helsinki date +%H)"
  if (( 10#$hour >= 4 && 10#$hour < 9 )); then
    echo "Refusing to deploy the worker role at $(TZ=Europe/Helsinki date +%H:%M) Europe/Helsinki." >&2
    echo "The Temporal MorningChain (futures:fetch-eex from 04:00, then the contract import and the consumers) runs in the worker, and a worker deploy restarts the EEX step. See AGENTS.md 'Production code deployment'." >&2
    echo "If today's EEX import and both morning consumers have a final status, add --morning-checks-passed." >&2
    exit 1
  fi
}
check_window

IMAGE="${IMAGE_REPO}:${TAG}"

# The source is on origin/main, the registry tag still resolves to the approved digest (without
# --digest: the digest of the first check), and a web start would apply exactly the approved migrations.
check_artifact() {
  local digest
  if ! source_commit "$TAG"; then
    echo "Refusing: ${PROBLEM}." >&2
    exit 1
  fi
  if ! digest="$(image_digest "$TAG")"; then
    echo "Image ${IMAGE} is not readable in GHCR. Push it with scripts/build-and-push-image.sh first." >&2
    exit 1
  fi
  if [[ "$digest" != "${DIGEST:=$digest}" ]]; then
    echo "Refusing: ${IMAGE} resolves to ${digest}, not to ${DIGEST}." >&2
    exit 1
  fi
  if ! migrations_approved "${ROLE:-web}" "$COMMIT" "$MIGRATIONS"; then
    echo "Refusing: ${PROBLEM}." >&2
    exit 1
  fi
}
check_artifact

cat <<SUMMARY
Production deploy (Kamal, breezily-vps)
  roles:  ${ROLE:-web and worker}
  image:  ${IMAGE}
  digest: ${DIGEST}
  source: ${COMMIT}
  migrations that the web start applies: $(one_line "$PENDING")
  config: $(git rev-parse --short=12 HEAD) (on origin/main)
Effect: ${EFFECT}
SUMMARY
if (( WINDOW_APPLIES )); then
  echo "Before 12:00 Helsinki, confirm that the EEX import and both morning consumers have a final status."
fi

if (( ! ASSUME_YES )); then
  read -r -p 'Type "deploy" to continue: ' answer
  if [[ "$answer" != "deploy" ]]; then
    echo "Cancelled." >&2
    exit 1
  fi
fi

# Again after the prompt, which can wait: Kamal reads config/ and .kamal/ from this checkout.
check_checkout
check_artifact
check_window

# The ${a[@]+...} form keeps an empty array valid under set -u in macOS bash 3.2.
kamal deploy --skip-push --version "$TAG" ${ROLES_ARGS[@]+"${ROLES_ARGS[@]}"}

FAILED=0
for role in ${ROLE:-web worker}; do
  if role_runs "$role" "$TAG" "$DIGEST"; then
    echo "The ${role} role runs ${TAG} (${DIGEST})."
  else
    echo "Deploy check failed: ${PROBLEM}." >&2
    FAILED=1
  fi
done

HEALTHY=1
status="$(health_status "$TAG")" || HEALTHY=0
echo
echo "Deployed ${TAG} (${ROLE:-web and worker}). ${HEALTH_URL}: ${status}"
if (( ! HEALTHY )); then
  echo "The health check failed. Read: kamal app logs --roles web --lines 200" >&2
  FAILED=1
fi
exit "$FAILED"
