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
- `build-and-push-image.sh` sends `publish <full HEAD SHA> next`, or the exact tag instead of `next` when one is supplied, over SSH to `deploy@taskbuddy-de` (`sudo -n /usr/local/sbin/voltikka-publish`). The publisher fetches main, verifies first-parent membership, requires the next number in GHCR history even for an explicit tag and builds from its own archive. The script reads no tags and no GitHub credentials; do not add a local tag lookup, because only the host lock makes the number safe. `--no-push` streams the local HEAD archive to buildx and loads `voltikka:local-<sha12>` without SSH or GHCR.
- `deploy-image.sh` deploys one pushed tag to production on `breezily-vps` with `kamal deploy --skip-push --version <TAG>` (both roles; `--role web` or `--role worker` for one), then checks that each deployed role runs this tag and digest, and `https://voltikka.fi/up`. It runs only from a checkout whose HEAD is on `origin/main` and whose `config/` and `.kamal/` have no local changes, because Kamal reads `config/deploy.yml` and `.kamal/secrets` from it. The 04:00–09:00 refusal applies when the worker role is deployed, because the worker runs the Temporal `MorningChain`; a web-only deploy (`--role web`) is not refused (see `../orchestration/AGENTS.md` for the worker drain). Railway's `railway-poll-deployment.sh` was removed on 2026-11-16 with the Railway services.
- `release-check.sh before|after` prints the read-only facts of one release as a Markdown table, one sample per call (see "Release checks" below).
- `production-reads.sh` holds what both share: the transport, the fixed server commands, and the tag, digest and migration checks. `temporal-pollers.py` runs inside the worker container (see "Release checks").

Status: production runs the GHCR image; a push to `main` does not deploy. The release flow is in the root `AGENTS.md` ("Production code deployment"). Running `deploy-image.sh` is a production mutation that needs explicit user confirmation.

Safety rules:
- Build only from the committed export. Never build the production image from the working tree: it holds `laravel/.env`, the local SQLite copy of production data, sessions, and the file cache. The root `.dockerignore` is only a second layer.
- Never push or deploy `latest`, and never overwrite a tag. Only `ghcr.io/sepsi77/voltikka:deploy-NNNNNN-<sha12>` is supported (six digits, first 12 characters of HEAD). The runner and manual builds must share the publisher’s lock across the tag selection and checks, build and push. When the publisher cannot read the tag history it refuses, also for an explicit tag. Never fall back to a direct push.
- Keep the 04:00–09:00 Helsinki refusal in `deploy-image.sh` for the worker role (it runs the Temporal `MorningChain` since the morning group moved; a web-only deploy does not stop it). `--morning-checks-passed` skips only that refusal; use it only after today's EEX import and both morning consumers have a final status (`ready` or a terminal failure, never `running` or `waiting`).
- Keep the `origin/main` and clean `config/`/`.kamal/` checks: a deploy from a feature branch would apply unreviewed Kamal settings to production. The source commit of the image must be on `origin/main` too; an older one is valid, because a rollback needs it. `source_commit` in `production-reads.sh` is the one rule for the tag form and its commit.
- `deploy-image.sh` refuses before Kamal starts, twice (first, and again just before `kamal deploy`): inside the worker window, when the GHCR tag resolves to another digest than `--digest sha256:…` (without the option: than at the first check), and when the pending migrations are not exactly the `--migrations NAME,NAME` list (without the option: none may be pending). For the worker role it also refuses when the machine has no time-zone data for Helsinki, because `date` would then use UTC for the window. Kamal pulls by tag, not by digest, so the check of the running containers after the deploy closes the remaining gap.
- Pending migrations are the files in `laravel/database/migrations/` of the tag's source commit (the `<sha12>` suffix) minus the names in the live `migrations` table (a file or ledger name outside `YYYY_MM_DD_NNNNNN_[A-Za-z0-9_]+` refuses): `docker-entrypoint.sh` applies exactly these on every web start, also on a rollback. A ledger that cannot be read refuses. `--role worker` refuses any pending migration, because the web role owns migrations.
- The publisher and the local build pass the full commit as `SOURCE_COMMIT`; the image sets it as `SENTRY_RELEASE`, so PHP and Python events carry the source commit. Keep that `ARG` at the end of the `Dockerfile`: it changes on every build.
- Keep `--pull` on the `docker buildx build` call. Without it buildx reuses a locally cached `dunglas/frankenphp:1-php8.4`; `deploy-000002` to `deploy-000004` (2026-10-23) were built from a cached 8.4.26 base and put a PHP release with two critical RCE fixes missing back into production. After a build, check the PHP version in the image (`docker run --rm --platform linux/amd64 --entrypoint php <image> -v`).

Decisions and cutover record: `../tasks/prebuilt-image-deploy/decisions.md`.

## Release checks

```bash
scripts/release-check.sh before [--role web|worker] [--migrations NAME,NAME] TAG
scripts/release-check.sh after  [--role web|worker] TAG
```

`release-check.sh` never changes anything, and it gives no permission to deploy. A check that fails or cannot be read is a `FAILED` row, and the script exits 1.

- `before`: target digest, source commit on a freshly fetched `origin/main` (a `git fetch` in this clone, no other local change), the current web and worker images, pending migrations against the list, `/up`, the newest database backup (at most 24 h) and the worker window. A current image fails when it cannot be the rollback target: a tag that `deploy-image.sh` refuses, or a tag that GHCR no longer resolves to the running digest.
- Release with a migration: `before --migrations … TAG` for both roles, deploy web, then `before --role worker TAG`. The worker check fails until the new web has applied the migration.
- Database backup: all archives share one bucket folder. The weekly files-only job adds `--filename-suffix=files` (`../laravel/routes/console.php`), and every `…-files.zip` is refused. Two limits: a manual files-only backup without that suffix counts as a database backup, and so does a files archive made before the web role runs a version with the suffix. The suffix also changes the scheduler's overlap key of this job: while an old web without it and a new web run together at Sunday 02:30, both make the archive. So deploy or roll back the web role across this change (VOL-101) outside Sunday 01:30 to Monday 03:30 Helsinki.
- Worker window: two 66-minute drains, two 20-minute starts, the 30-minute watch and 15 minutes of margin (217 min) must end before 04:00 Helsinki, judged with the time after the server reads. Between 04:00 and 09:00 it always fails. After 09:00 today's `eex_futures` must be `ready` or `failed`, and `morning_retail` and `morning_forecast` must be `failed`, or `ready` with `scheduled_complete` true (as in `MorningReadiness`: a manual run also writes `ready`, but the morning chain can still start the scheduled one). A consumer that missed the noon deadline stays `waiting`, so the check fails for the rest of that date. `deploy-image.sh` itself still checks only 04:00–09:00.
- `after`: running tag and digest per deployed role, `/up`, the worker's Temporal pollers, and the number of error lines in the last 10 minutes. The number is for a comparison with the baseline and never fails the check; a log that cannot be read to its end does, and so does an error line of laravel.log with a bracketed header that is not Laravel's default. Another format without that header (JSON, for example) is not seen: change the filter together with the log format. Log text is not printed.
- `/up` passes only with status 200 in a complete transfer (curl exit 0), here and in `deploy-image.sh`.
- Pollers: the worker's ready file proves only its first connection. `temporal-pollers.py` goes over stdin into the running worker container, so it works on older images. It asks Temporal who polls the workflow and the activity task queue, and needs a poll of this container's own hostname in the last 120 s for both. A poll more than 5 s in the future fails, because the clocks disagree. A worker whose 8 activity slots are all busy stops polling for activities, so a single failed sample during heavy work needs a second sample.

Every read on the server goes through `production_read` in `production-reads.sh`: `ssh breezily-vps` by default, or the full transport command in `VOLTIKKA_PRODUCTION_SSH`. These are all the commands, word for word. None contains input from the caller; only the poller command reads stdin, and its only valid stdin is `temporal-pollers.py`. A restricted SSH command must therefore supply that file itself (or check its hash), because stdin there is code that runs in the worker container. `ReleaseScriptsTest` compares this list with the commands that the scripts send:

<!-- production-commands -->
```
for id in $(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running); do echo "$(docker inspect -f '{{.Config.Image}}' $id) $(docker image inspect -f '{{json .RepoDigests}}' $(docker inspect -f '{{.Image}}' $id))"; done
for id in $(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running); do echo "$(docker inspect -f '{{.Config.Image}}' $id) $(docker image inspect -f '{{json .RepoDigests}}' $(docker inspect -f '{{.Image}}' $id))"; done
docker exec voltikka-db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql --batch --skip-column-names --user="$MYSQL_USER" --execute="SELECT migration FROM migrations ORDER BY id" "$MYSQL_DATABASE"'
docker exec voltikka-db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql --batch --skip-column-names --user="$MYSQL_USER" --execute="SELECT c.effective_date, c.key, c.status, JSON_EXTRACT(c.metadata, \"$.scheduled_complete\") FROM data_freshness_checkpoints c WHERE c.effective_date >= UTC_DATE() - INTERVAL 1 DAY" "$MYSQL_DATABASE"'
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" php artisan tinker --execute='$disk = Storage::disk(config("backup.backup.destination.disks.0")); foreach (array_slice(array_reverse($disk->files(config("backup.backup.name"))), 0, 10) as $file) { echo "backup ", $disk->lastModified($file), " ", $disk->size($file), " ", basename($file), PHP_EOL; }'
docker exec -i "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" /opt/orchestration/.venv/bin/python -
docker logs --since 10m --tail 2000 "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" 2>&1
docker logs --since 10m --tail 2000 "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" 2>&1
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=web --filter status=running | head -n 1)" bash -o pipefail -c 'tail -n 20000 /app/storage/logs/laravel.log | { grep -aoE "^\[[^]]{1,40}\] ([^ ]{1,40}\.)?(ERROR|CRITICAL|ALERT|EMERGENCY):?" || [ $? -eq 1 ]; } | tail -n 2000 && echo end'
docker exec "$(docker ps -q --filter label=service=voltikka --filter label=role=worker --filter status=running | head -n 1)" bash -o pipefail -c 'tail -n 20000 /app/storage/logs/laravel.log | { grep -aoE "^\[[^]]{1,40}\] ([^ ]{1,40}\.)?(ERROR|CRITICAL|ALERT|EMERGENCY):?" || [ $? -eq 1 ]; } | tail -n 2000 && echo end'
```

The other calls are not server reads: `/up` over HTTPS, the digest from GHCR with the local `docker buildx`, and git in this clone. `docker logs` output reaches the script, which prints only a count.

Tests: `../laravel/tests/Unit/ReleaseScriptsTest.php` runs both scripts with fake `ssh`, `docker`, `kamal`, `curl` and `date`; `../orchestration/tests/test_temporal_pollers.py` runs the poller script against a local Temporal server. Both scripts must run in macOS bash 3.2 and in Linux bash.

## Migration check, rehearsal and recovery (VOL-101)

These scripts are tools. None of them permits a deploy, a production migration or a data change; the approvals in the root `AGENTS.md` stay as they are. They need a local Docker engine and `composer install` in `../laravel`, use only throwaway containers, and never contact production. Containers, volumes and networks are named `voltikka-migrations-…`, `voltikka-rehearsal-…` and `voltikka-release-tests-…` with a random end. The scripts name anything that they could not remove and then fail; an earlier failure code stays.

```bash
scripts/check-release-migrations.sh LIVE_REF RELEASE_REF      # about 10 s; exit 0 safe, 1 not safe or needs manual approval, 2 did not run
scripts/rehearse-release.sh [--source REF] OLD_WEB_IMAGE OLD_WORKER_IMAGE NEW_IMAGE   # about 2.5 min
scripts/test-mysql-release-paths.sh                           # about 30 s; PHPUnit group mysql-release-paths
```

- `throwaway-mysql.sh` (sourced by all three) starts the server with the image and flags of the `db` accessory, and holds the HTTP probes and the cleanup. `deploy-config.php` reads `../config/deploy.yml` for them: images, plain settings, names of secrets, health checks, timeouts. It never reads a secret value.
- `test-mysql-release-paths.sh` runs the tests that need real MySQL: `ReleaseMigrationCheckMysqlTest` (each kind of migration below, and the container helpers with a fake `docker`) and `SellerSetIndexOperationMysqlTest`. The normal suite skips them.

### `check-release-migrations.sh`

Two proofs, both needed. Web and worker can run different versions: check the range of each. The Markdown output goes into the release proposal.

1. **The source is a plain schema migration.** One run on an empty copy cannot prove a branch that depends on rows, table statistics, settings, the environment or a called service. So the whole file, also `down()`, can use only the imports `Migration`, `Blueprint` and `Schema`, the listed `Schema` and Blueprint calls, its own methods and constants, and plain control flow. Everything else, `DB` and every function call included, gives "not a plain schema migration: needs manual approval", and nothing runs. The lists are constants in `check-release-migrations.php`. Add a call only when it cannot return data or take an SQL expression; never go back to a list of bad reads.
2. **The effect is on the allow-list.** The pending migrations run on an empty copy of the live version's schema, and each statement in the server's general log runs again on a second copy, where the schema before and after it decides. The log also shows other code of the release that runs with `artisan migrate`, such as a listener of migration events: every read that is not one of Laravel's own fails (constants `READS` and `LEDGER_READS`). The migrator reads its ledger three times before the first migration; one more read of it, even with the same SQL, or one at another moment fails, because the copy has one batch and production has many.

- Safe: a new table; a new column that is nullable or has a constant default; a new non-unique index. Every other change fails, and so does a migration that changes nothing on the copy.
- DDL on an existing table must also run on the empty copy with `ALGORITHM=INSTANT` or `ALGORITHM=INPLACE, LOCK=NONE`. The output names which. That shows only that MySQL accepts the statement with this option, not the lock, the wait or the duration of the original statement in production.
- Stricter than "new table is safe": a new table whose foreign key would refuse a delete in an existing table fails, because the old version still deletes there. Use `cascadeOnDelete()` or `nullOnDelete()`.
- A live migration that the release edits or removes fails, even for a comment.
- The packages are those of this checkout, so it refuses a release with another `composer.lock` (exit 2).
- Not proved: how long an index build lasts (it needs production-size data), and differences between production's real schema and the migration files.
- **Not covered: press-db.** Its SQLite migrations (`../press-db/src/press_db/migrations/`) run in the worker when it opens the database. This check does not read them, so a release that changes them needs manual approval.

### `rehearse-release.sh`

Runs production's images, entrypoints, plain settings and health checks on a Docker network without internet access: old web and old worker on the old schema, web release, worker release, rollback of web alone, of the worker alone, and of both. Each state serves pages, stores a vote and completes a workflow; two workflows are in flight at each worker change. Then it injects three failures: a migration in a code-only release, a migration that fails after its first change, and a unique index over duplicates.

- The commit of an image is its label `org.opencontainers.image.revision`; the tag must end in the first 12 characters of it. An image without the label is refused.
- The web counts as healthy only when the path of `proxy.healthcheck` answers 200 within its `timeout`, tried every `interval` seconds until `deploy_timeout`, as in production. A success after that time fails. Page checks allow 60 s.
- `--source REF` mounts the source of REF over an older image when the release has no image yet. It refuses when the lock files, front-end sources or anything else outside the mounts differs. It does not test the image build, so rehearse the real image before a release when it exists.
- The output ends with its limits: an almost empty database, no Kamal or kamal-proxy, one workflow type, dummy secrets.

### Recovery when a migration fails during a web deploy

MySQL commits each DDL statement at once, so a failed migration leaves its earlier statements in place and no ledger row. The rehearsal showed: the new web never gets healthy, the old web keeps answering, and Docker restarts the new container, which runs the migration again and then fails at "already exists" (1050). The first error in the log is the cause; later ones are only a result.

1. Do not start the same image again. Stop the failed new web container if Kamal has not done it: while it runs, it repeats the migration.
2. Read the facts, change nothing: the first error in the new container's log; the ledger (`SELECT migration FROM migrations ORDER BY id`, the fixed command above); the real schema of every table that the migration names (`SHOW CREATE TABLE …` on `voltikka-db`, not one of the fixed commands). Compare them with the statements in the output of `check-release-migrations.sh`: the ones before the failed statement are in place. For a migration that needed manual approval, that output has no statements: use the file.
3. Leave compatible additions (new tables, nullable columns, non-unique indexes) in place. The old version works with them.
4. Roll back the code of each role that already runs the new version, to that role's own earlier tag. The old web's `migrate --force` has nothing to do. `--migrations` stays empty: the old image has no pending file.
5. Fix forward in a new release: remove the failed file, which no ledger has, and add a migration with a new name that creates each leftover only when it is missing (`Schema::hasTable`, `hasColumn`, `hasIndex`) and then does the rest. Check it against the live version. The check starts without the leftover, so also run the migration on a throwaway copy that has it.
6. Never run `migrate:rollback` or a `down()`: it drops tables and columns that can hold new rows. Never start a full restore by itself: it loses every write since the backup, and it is always Seppo's decision.

If a leftover is not compatible (a unique index or constraint that breaks writes of the old version), the check should have refused the release. Stop and ask Seppo before removing it.
