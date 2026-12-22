# Repository scripts

## Production-to-local database sync

Primary script:
- `sync-production-database.sh`

Run it from the repository root:

```bash
scripts/sync-production-database.sh
scripts/sync-production-database.sh --yes
```

The script reads Voltikka production MySQL on the Breezily VPS (`voltikka-db`, a Kamal accessory that only the Docker network `kamal` reaches) through an SSH tunnel to `breezily-vps`, and replaces the ignored local `laravel/database/database.sqlite` file with a fresh SQLite snapshot. It never writes to production. It replaced the Railway transport on 2026-11-16. A full run on 2026-11-16 took about 6 minutes and gave a 3.5 GB file.

Important safety rules:
- Stop local Laravel servers, queue workers, SQLite shells, and database tools for the full sync. The script checks the database and its sidecars with `lsof`, but that check is advisory.
- On the server, run only the `docker inspect` address read, the `DB_PASSWORD` read from the Kamal web role env file, and the `ssh -N -L` tunnel. Read the password only into a shell variable.
- Give the source URL (`PRODUCTION_MYSQL_URL`) to the copy child only, as a prefix assignment, never as an argument or an exported variable. Never print it, the password, or the env file.
- Close the tunnel after the copy and in the `EXIT` cleanup trap. Keep `ControlPath=none` on the tunnel so that the kill closes the forward.
- Keep every local Artisan child isolated from cached configuration and `DB_URL`. It must prove that the effective connection is the explicit temporary SQLite target before migration.
- Production reads must stay in one read-only consistent transaction.
- Do not copy authentication, cache, session, queue, social-publication, or freshness-ledger rows.
- Schema drift fails closed. The only explicit exception is the local-derived `contract_source_observations` table while production lacks it; the fresh target reconstructs it with the existing migration logic.
- Do not replace the active database until row counts, foreign keys, SQLite integrity, and the timestamped SQLite backup have passed validation.
- Preserve the same-filesystem temporary file, SQLite backup, WAL checkpoint, sidecar removal, final use check, and atomic rename sequence.

Implementation details and tests:
- `../laravel/app/Console/Commands/SyncProductionDatabase.php`
- `../laravel/app/Services/DevelopmentDatabase/AGENTS.md`
- `../laravel/tests/Feature/SyncProductionDatabaseCommandTest.php`
- `../laravel/tests/Feature/ProductionSchemaLagDatabaseSyncTest.php`
- `../laravel/tests/Unit/DevelopmentDatabaseSynchronizerTest.php`
- `../laravel/tests/Unit/ProductionDatabaseSyncScriptTest.php`
- `../laravel/tests/Unit/ProductionMySqlConnectionTest.php`

Prerequisites are PHP with `pdo_sqlite` and `pdo_mysql`, `ssh` access to `breezily-vps` (Tailscale, user `deploy`, key without a prompt because the script uses `BatchMode=yes`), `sqlite3`, and `lsof`.

## Production image build and deploy (image since 2026-10-21; Kamal on the VPS since 2026-11-15)

Primary scripts:
- `build-and-push-image.sh` builds the root `Dockerfile` for `linux/amd64` from a clean `git archive` export of HEAD and pushes `ghcr.io/sepsi77/voltikka:deploy-NNNNNN-<sha12>`. `--no-push` loads `voltikka:local-<sha12>` locally and never contacts GHCR.
- `deploy-image.sh` deploys one pushed tag to production on `breezily-vps` with `kamal deploy --skip-push --version <TAG>` (both roles; `--role web` or `--role worker` for one), then checks that each deployed role runs this tag and digest, and `https://voltikka.fi/up`. It runs only from a checkout whose HEAD is on `origin/main` and whose `config/` and `.kamal/` have no local changes, because Kamal reads `config/deploy.yml` and `.kamal/secrets` from it. The 04:00–09:00 refusal applies when the worker role is deployed, because the worker runs the Temporal `MorningChain`; a web-only deploy (`--role web`) is not refused (see `../orchestration/AGENTS.md` for the worker drain). Railway's `railway-poll-deployment.sh` was removed on 2026-11-16 with the Railway services.
- `release-check.sh before|after` prints the read-only facts of one release as a Markdown table, one sample per call (see "Release checks" below).
- `production-reads.sh` holds what both share: the transport, the fixed server commands, and the tag, digest and migration checks. `temporal-pollers.py` runs inside the worker container (see "Release checks").

Status: production runs the GHCR image; a push to `main` does not deploy. The release flow is in the root `AGENTS.md` ("Production code deployment"). Running `deploy-image.sh` is a production mutation that needs explicit user confirmation.

Safety rules:
- Build only from the committed export. Never build the production image from the working tree: it holds `laravel/.env`, the local SQLite copy of production data, sessions, and the file cache. The root `.dockerignore` is only a second layer.
- Never push or deploy `latest`, and never overwrite a tag. An explicit tag must end with `-<sha12>` of HEAD.
- Keep the 04:00–09:00 Helsinki refusal in `deploy-image.sh` for the worker role (it runs the Temporal `MorningChain` since the morning group moved; a web-only deploy does not stop it). `--morning-checks-passed` skips only that refusal; use it only after today's EEX import and both morning consumers have a final status (`ready` or a terminal failure, never `running` or `waiting`).
- Keep the `origin/main` and clean `config/`/`.kamal/` checks: a deploy from a feature branch would apply unreviewed Kamal settings to production.
- `deploy-image.sh` refuses before Kamal starts, twice (first, and again just before `kamal deploy`): when the GHCR tag resolves to another digest than `--digest sha256:…` (without the option: than at the first check), and when the pending migrations are not exactly the `--migrations NAME,NAME` list (without the option: none may be pending). It also refuses when the machine has no time-zone data for Helsinki, because `date` would then use UTC for the window. Kamal pulls by tag, not by digest, so the check of the running containers after the deploy closes the remaining gap.
- Pending migrations are the files in `laravel/database/migrations/` of the tag's source commit (the `<sha12>` suffix) minus the names in the live `migrations` table: `docker-entrypoint.sh` applies exactly these on every web start, also on a rollback. A ledger that cannot be read refuses. `--role worker` refuses any pending migration, because the web role owns migrations.
- `build-and-push-image.sh` passes the full commit as `SOURCE_COMMIT`; the image sets it as `SENTRY_RELEASE`, so PHP and Python events carry the source commit. Keep that `ARG` at the end of the `Dockerfile`: it changes on every build.
- Keep `--pull` on the `docker buildx build` call. Without it buildx reuses a locally cached `dunglas/frankenphp:1-php8.4`; `deploy-000002` to `deploy-000004` (2026-10-23) were built from a cached 8.4.26 base and put a PHP release with two critical RCE fixes missing back into production. After a build, check the PHP version in the image (`docker run --rm --platform linux/amd64 --entrypoint php <image> -v`).

Decisions and cutover record: `../tasks/prebuilt-image-deploy/decisions.md`.

## Release checks

```bash
scripts/release-check.sh before [--role web|worker] [--migrations NAME,NAME] TAG
scripts/release-check.sh after  [--role web|worker] TAG
```

`release-check.sh` never changes anything, and it gives no permission to deploy. A check that fails or cannot be read is a `FAILED` row, and the script exits 1.

- `before`: target digest and source commit, the current web and worker images, pending migrations against the list, `/up`, the newest database backup (at most 24 h) and the worker window. The weekly files-only backup is in the same bucket folder, so an archive of Sunday 02:00–02:59 Helsinki does not count as a database backup.
- Worker window: two 66-minute drains, two 20-minute starts, the 30-minute watch and 15 minutes of margin (217 min) must end before 04:00 Helsinki. Between 04:00 and 09:00 it always fails; after 09:00 today's `eex_futures`, `morning_retail` and `morning_forecast` checkpoints must be `ready`, `failed` or `incomplete`. `deploy-image.sh` itself still checks only 04:00–09:00.
- `after`: running tag and digest per deployed role, `/up`, the worker's Temporal pollers, and the number of error lines in the last 10 minutes. The number is for a comparison with the baseline and never fails the check. Log text is not printed.
- Pollers: the worker's ready file proves only its first connection. `temporal-pollers.py` goes over stdin into the running worker container, so it works on older images. It asks Temporal who polls the workflow and the activity task queue, and needs a poll of this container's own hostname in the last 120 s for both. A worker whose 8 activity slots are all busy stops polling for activities, so a single failed sample during heavy work needs a second sample.

Every read on the server goes through `production_read` in `production-reads.sh`: `ssh breezily-vps` by default, or the full transport command in `VOLTIKKA_PRODUCTION_SSH`. These are all the commands, word for word. None contains input from the caller; only the poller command reads stdin, and its only valid stdin is `temporal-pollers.py`. A restricted SSH command must therefore supply that file itself (or check its hash), because stdin there is code that runs in the worker container. `ReleaseScriptsTest` compares this list with the commands that the scripts send:

<!-- production-commands -->
```
for id in $(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running); do echo "$(docker inspect -f '{{.Config.Image}}' $id) $(docker image inspect -f '{{json .RepoDigests}}' $(docker inspect -f '{{.Image}}' $id))"; done
for id in $(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running); do echo "$(docker inspect -f '{{.Config.Image}}' $id) $(docker image inspect -f '{{json .RepoDigests}}' $(docker inspect -f '{{.Image}}' $id))"; done
docker exec voltikka-db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql --batch --skip-column-names --user="$MYSQL_USER" --execute="SELECT migration FROM migrations ORDER BY id" "$MYSQL_DATABASE"'
docker exec voltikka-db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql --batch --skip-column-names --user="$MYSQL_USER" --execute="SELECT c.effective_date, c.key, c.status FROM data_freshness_checkpoints c WHERE c.effective_date >= UTC_DATE() - INTERVAL 1 DAY" "$MYSQL_DATABASE"'
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" php artisan tinker --execute='$disk = Storage::disk(config("backup.backup.destination.disks.0")); foreach (array_slice(array_reverse($disk->files(config("backup.backup.name"))), 0, 10) as $file) { echo "backup ", $disk->lastModified($file), " ", $disk->size($file), PHP_EOL; }'
docker exec -i "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" /opt/orchestration/.venv/bin/python -
docker logs --since 10m --tail 2000 "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" 2>&1
docker logs --since 10m --tail 2000 "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" 2>&1
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" sh -c 'test -r /app/storage/logs/laravel.log || exit 1; tail -n 20000 /app/storage/logs/laravel.log | grep -aoE "^\[[0-9: -]+\] [a-z]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):" | tail -n 2000; echo end'
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" sh -c 'test -r /app/storage/logs/laravel.log || exit 1; tail -n 20000 /app/storage/logs/laravel.log | grep -aoE "^\[[0-9: -]+\] [a-z]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):" | tail -n 2000; echo end'
```

The other calls are not server reads: `/up` over HTTPS, the digest from GHCR with the local `docker buildx`, and git in this clone. `docker logs` output reaches the script, which prints only a count.

Tests: `../laravel/tests/Unit/ReleaseScriptsTest.php` runs both scripts with fake `ssh`, `docker`, `kamal`, `curl` and `date`; `../orchestration/tests/test_temporal_pollers.py` runs the poller script against a local Temporal server. Both scripts must run in macOS bash 3.2 and in Linux bash.
