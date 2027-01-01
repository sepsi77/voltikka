# AGENTS.md

Run `tb context` at the start of a session. It prints the rules and the skill and document index for this repo's Space from Task Buddy.

This file provides guidance to AI coding agents when working with code in this repository.

## Autonomy

Agents follow the Task Buddy rule `rules/autonomy.md` (`tb context` prints it): technical decisions and routine steps (branches, pushes, PRs, merges after a clean review, design inside an approved plan, review triage, reviewer disagreements) are the agent's call, recorded as agent decisions in the plan or the build log. Where a line in this repository's `AGENTS.md` files reads as an approval step for such a matter, the rule wins.

- **Production actions stay with the user until the release guard is configured for Voltikka (TB-63).** Deploys, migrations against production, production data applies (`--apply` and any other command that writes production data), production Temporal Schedule and config changes, restores and backups, and secrets need the user's explicit confirmation, as `### Production code deployment` and `### Safe-operation rules for agents` say. The nested `AGENTS.md` files name the same gates for their commands.
- Voltikka additions: publishing third-party data whose terms need the owner's permission (EEX, JAO, NVE; see the nested `AGENTS.md` files) is the user's decision, and so is a change that moves published prices, rankings or statistics beyond the approved plan.

## Mandatory implementation principles

- **Use the simplest solution that satisfies all constraints and fully solves the problem.** Prefer direct, small changes over new abstractions, layers, services, feature flags, dependencies, or configuration.
- Do not over-engineer for hypothetical future needs. Add complexity only when a current requirement makes it necessary, and document the reason.
- Reuse an existing pattern when it is suitable. Do not create a parallel system for the same responsibility.
- **History follows the current method.** When the annual-cost calculation method changes, recalculate the stored statistics history with the new method in as-of mode, so that the public series is as complete and continuous as possible. A method change without a history rebuild plan is incomplete work. Only a documented real evidence gap (for example, no FI futures before 2026-04-08) can leave a method transition. No later seller facts/prices, current peers, or future curve evidence are allowed. v3 reconstruction selects the latest validated interpretation of the EXACT covering source, independent of completion relative to the target. Full stored-profile validation uses the exact payload and target date; unsupported date assumptions stay unresolved. Completion and retrospective use remain explicit provenance. The earlier timely/first-later preference was a processing seam defect, not seller evidence; missing exact-source output remains unresolved. Observed evidence and retained earlier method rows are never rewritten, and a production apply is a production data change (see `## Autonomy`). Explicit v3 uses shared Current calculation semantics with dated anchors and exact-date supplier/reset premiums, not current pointers; Historical v3 uses replacement links whose `replaced_by_linked_on` date is on or before the target; dated V5 rule validation remains unsupported. Production uses `annual_cost_as_of_v3` (rollout record: `tasks/annual-statistics-history-continuity/production-rollout.md`). No automatic rebuild is permitted. Code defaults: the configuration fallback is `annual_cost_legacy_v1`, while rebuild/current factory defaults are v2. See `laravel/app/Services/ContractStatistics/AGENTS.md`.

## Git workflow: branches and pull requests

User decision 2026-11-08: Voltikka uses a branch and pull-request workflow. CodeRabbit and Greptile are installed on `sepsi77/voltikka`.

- **Every change goes through a branch and a GitHub PR to `main`.** Do not commit to `main` or push `main` directly, unless the user explicitly asks for a direct commit. An urgent production fix also uses a PR; the user can then ask to merge before the review loop is clean.
- **One branch per task.** Name it with a short slug for the Task Buddy task (`<slug>`), and put the task key (`VOL-…`) in the commit message and PR body. For small work without a task, use `fix/<slug>` or `chore/<slug>`. Start from the current `origin/main` (`git fetch origin` first).
- **Shared checkout.** Several agent sessions can use `/Users/seppo/code/voltikka` at the same time. Before `git switch`, read `git status --short`. Never switch branches, stash, reset, or check out files while another session's uncommitted changes are in the tree. Use a worktree instead: `git worktree add ../voltikka-<slug> -b <slug> origin/main`. A new worktree needs a copy of `laravel/.env` with its `DB_DATABASE` line removed (`sed -i '' '/^DB_DATABASE=/d' laravel/.env`, before `composer install`), `composer install` and `npm install` in `laravel/`, and `uv sync` in `orchestration/` or `forecast/` when Python changes. The main `.env` holds an absolute path to the main checkout's database; without the line, the worktree uses its own `laravel/database/database.sqlite` (the config default). In the local environment Laravel refuses to start while a SQLite `DB_DATABASE` resolves outside its own `laravel/` directory (`App\Support\LocalSqliteDatabaseGuard`, VOL-57). Laravel tests use in-memory SQLite, so tests need no database file. Copy the local SQLite database to the worktree's `laravel/database/database.sqlite` only when the app must run, and never run migrations on the database file of another checkout. Remove the worktree after the merge (`git worktree remove`).
- **Commit with pathspecs of your own files only.** Push the branch with `git push -u origin <branch>`. A push does not deploy.
- **Review.** Run the `code-review` skill on the branch before the PR (see `## Code review workflow`), then open the PR and run its external review loop with the `pr-review` skill. A PR with zero reviewable files skips the code-review round and the Greptile request: confirm CodeRabbit reports the files as skipped, then merge (`review/config.md`). Every push starts a CodeRabbit review, so push once per round.
- **Keep the branch current** by merging `origin/main` into it. Never force-push or rewrite pushed history.
- **Merge when the review loop is clean** (`review/config.md` of Space `voltikka` says merge `auto`: `gh pr merge <pr> --merge`, then delete the remote branch, the worktree and the local branch). A merge does not deploy. A production deploy builds only from a commit on `origin/main` (see `### Production code deployment`) and needs its own explicit confirmation. Production data operations (`--apply` runs, production migrations, server changes) are never part of a PR; they keep their separate approvals.

## Project Overview

Voltikka is a Finnish electricity contract comparison platform built with **Laravel 13 and Livewire 4**. The site helps consumers find and compare electricity contracts, view real-time spot prices, and calculate solar panel production estimates. It is Seppo Puusa's hobby project, operated by his company Breezily OÜ (Estonia); the site names both since 2026-10-31 (see `laravel/AGENTS.md`, "Long-read pages").

Every real public HTML page renders the shared Preferred Sources action strip directly after its hero or primary editorial header. The Blade page templates own this explicit placement. The component owns the Google action, fallbacks, one-time script load, and the global `post_hero` analytics placement. Since round 3 (2026-10-16) it is the first element after the painted hero on every page (contract and company pages included): a low strip (about 84px): a small notice-board picture (season art `noticeboard`, desktop only), a display title with the reason, and an inked fox-deep text action, with no boxed button (`laravel/resources/views/components/page-action-strip.blade.php`). User decision 2026-10-23 (round 4, Paper page "Round 4 · Listing, calm top", strip option A): the strip and its placement stay; it must not compete with the page's main content but keeps some brand impact.

## Writing rules for public copy

User decisions 2026-11-06; they apply to all writing on the site (pages, articles, reviews, media material), not only the monthly market review.

- **Writer: Gemini 4 Neon** (user decision 2026-12-27; it replaces the earlier rule that Claude writes Finnish copy). Neon writes all Finnish public copy: page text, articles, SEO titles and descriptions, UI states, market reviews, media material and journalist outreach. Neon also writes every change to that copy, including fixes from code review and PR review. Use the global `writing` skill in Task Buddy with Neon as the model. Other agents (Claude, GPT) brief Neon, check facts, figures and grammar, review the text and place Neon's approved text in the code word for word. They send changes back to Neon and do not write or edit the Finnish text themselves. If Neon is unavailable, stop and tell the user; do not fall back to another model.

- **Take clear expert stances.** State the expected cause ("winter will be expensive because X, Y and Z") and give a clear recommendation where the reader has a choice. Keep assumptions and method in one method note, not as caveats in every sentence. Do not drop a useful causal explanation only because it is not formally proved. The stakes are low (consumer advice, journalists, no large investment decisions), and the site has to be opinionated to be useful. Sound like a credible expert, not a consultant who hedges every statement.
- **Facts stay exact.** Figures, dates and sources must be correct. Mark a real data problem for the user (⟦TARKISTA⟧ in drafts), not with a disclaimer in the public text.
- **Short and focused.** Give the most space to the readers with the most at stake. Leave out self-evident items and detail for its own sake (lists of extremes or counts). Show a price anomaly only with its explanation. Do not repeat the same figure in two places of one piece.
- **Spot vs fixed:** frame the choice as cost against certainty. While futures expect spot to stay below fixed prices, say that spot is cheaper over the long run; give how much more spot costs over the coming winter (and in a cold winter), and say that fixed gives certainty over the winter but costs more over the summer and other periods. Compare a long fixed contract with spot over its full contract period, not only over the winter or its first 12 months: a 24–36-month contract looks cheap over its first 12 months because its flat price includes the cheaper later years (user decision 2026-11-06).
- **Words:** say quarterly contracts (kvartaalisopimukset), not "periodically changing" contracts, when quarterly resets are meant.
- Specific documented copy rules still apply, for example the fixed-term forecast page wording (rise/fall/unchanged, never lock/wait), no Energiavirasto mention in public copy, and the Finnish grammar checks.

## Production site

- Production site URL https://voltikka.fi/
- Hosting (since 2026-11-15 19:35 Helsinki): the Breezily VPS (`breezily-vps`, Hostinger, Debian 13), shared with other Breezily apps. Runbook and server setup: `~/code/breezily-infra` (README). Kamal 2 deploys the GHCR image (`config/deploy.yml`, `.kamal/secrets`). Cloudflare Tunnel carries `voltikka.fi` (CNAME to the tunnel, proxied) to kamal-proxy. Cut-over record: `tasks/vps-migration/` (`cutover-plan.md`, `decisions.md`).
- The Railway project is retired: its deployments were removed on 2026-11-16 (see `## Retired Railway project`).
- GCP checks (secret names and versions, IAM policies, backup lists, registry images): use the read-only service account `ops-agent` and give the account and the project on every command: `gcloud <command> --account ops-agent@breezily-infra.iam.gserviceaccount.com --project breezily-infra`. The active gcloud configuration on the Mac has no account and no project: do not set them. `ops-agent` cannot read secret values or change anything. Secret rotation, new secrets and access grants use the user's personal login: ask the user. Details: breezily-infra README, "Agent access".

## Production operations (Breezily VPS)

| Part | Name | Notes |
|------|------|-------|
| Kamal role `web` | `voltikka-web-<version>` | FrankenPHP, `schedule:work` and `queue:work` under supervisord; volume `voltikka-storage` on `/app/storage`; proxy host `voltikka.fi`; `stop_timeout` 60 s; `TEMPORAL_SCHEDULE_GROUPS: collectors,maintenance,spot,morning`, so its scheduler keeps only the web-volume jobs (weekly files backup, `logos:download`) |
| Kamal role `worker` | `voltikka-worker-<version>` | Temporal worker (`docker-worker-entrypoint.sh`) on namespace `voltikka-prod-vps.lw6f1`; same volume; `stop_timeout` 3960 s, above the 65-minute worker drain; Docker health check "connected to Temporal", so Kamal stops the old worker only after the new one has connected |
| Accessory `db` | `voltikka-db` | MySQL 9.7, schema `voltikka`; not published on the host, only `voltikka-db:3306` on the Kamal network |
| Accessory `redis` | `voltikka-redis` | shared cache (`CACHE_STORE=redis` on both roles); append-only persistence on, so keys survive a restart |
| Secrets | GCP Secret Manager, project `breezily-infra` | `.kamal/secrets` reads them with the service account `vps-deploy` (key `~/.config/breezily/vps-deploy.json`), never with a personal login |

Journalist outreach (VOL-58, press-db in the worker role, group `press-db`): it sends mail only for a Task Buddy task that Seppo labelled `approved`. Mailbox `seppo.puusa@voltikka.fi`, its secrets, OAuth client, Task Buddy runner token and DMARC handling: `press-db/AGENTS.md` ("Outreach mailbox"); release steps: "Production" there.

The server installs updates by itself and reboots at 02:00 Helsinki when an update needs it. `breezily-app-containers.service` (breezily-infra `server/app-stop-order.sh`) stops the app containers before Docker at shutdown and starts them again at boot, and `docker-entrypoint.sh` waits up to 60 s for MySQL and Redis before `migrate`. Before these fixes (2026-11-16), every reboot left a scheduler overlap lock in Redis for about 33 minutes.

### Production code deployment

Production runs one immutable GHCR image, `ghcr.io/sepsi77/voltikka:<tag>` (private package). A push to `origin/main` does **not** deploy. Tags are `deploy-NNNNNN-<sha12>`: the number orders deployments and `<sha12>` is the exact source commit. Never deploy `latest` and never overwrite a tag. The deployed version is the container name (`docker ps` on `breezily-vps`) and `kamal app version`.

1. Run the relevant tests and production asset build. Check `git diff --check` and `git status --short`.
2. Deploy only a commit that is on `origin/main`: the change reaches `main` through a merged PR (see `## Git workflow: branches and pull requests`), so the image source and the Kamal config stay traceable. Build and deploy from a clean checkout of that `main` commit (a worktree is fine), not from a feature branch.
3. Build and push the image from the repository root: `scripts/build-and-push-image.sh`. It refuses tracked changes and sends only the HEAD commit and `next` (or an explicit tag) to the runner’s shared publisher on `taskbuddy-de`. The publisher selects the next tag number under its host lock, verifies the commit against main’s first-parent history, builds `linux/amd64` from its own `git archive` and returns `IMAGE_TAG=...` and `DIGEST=...`. Never push directly, even if the publisher is unavailable. If the publisher cannot read the GHCR tag history, it refuses every push, also with an explicit tag: repair its access, there is no manual override. The Mac needs no GitHub credentials for a build. An explicit tag must use the exact next deployment number and the first 12 characters of HEAD. `--no-push` builds a local `voltikka:local-<sha12>` image to validate Dockerfile changes.
4. Deploy with `scripts/deploy-image.sh <IMAGE_TAG>` (both roles; `--role web` or `--role worker` for one). It refuses `latest`, unknown images, an image whose source commit is not on `origin/main`, a checkout that is not on `origin/main` or has local changes in `config/` or `.kamal/`, and, when the worker role is included, the 04:00–09:00 Helsinki window (`--morning-checks-passed` overrides only the window, see below). With `--digest sha256:…` it refuses a tag that resolves to another digest. It refuses when the pending migrations of the image (its migration files that the live `migrations` table lacks) are not exactly the `--migrations NAME,NAME` list; without the option none may be pending. It refuses a worker-only deploy of an image with migrations that production lacks, because the web role owns migrations. It runs `kamal deploy --skip-push --version <TAG>` and then checks that each deployed role runs this tag and digest, and `https://voltikka.fi/up`. `scripts/release-check.sh before|after` prints the read-only facts of a release (`scripts/AGENTS.md`, "Release checks").
   - `scripts/check-release-migrations.sh LIVE_REF RELEASE_REF` checks locally that the pending migrations are safe while the previous version still serves (`scripts/AGENTS.md`, "Migration check, rehearsal and recovery").
   - `scripts/rehearse-release.sh OLD_WEB_IMAGE OLD_WORKER_IMAGE NEW_IMAGE` rehearses a release and its rollback with local containers; the same section has the recovery steps for a failed migration.
5. Verify the relevant production page or asset. For a failure, read the bounded container logs (`kamal app logs --roles web --lines 200`) before taking further action.

Rollback: `scripts/deploy-image.sh <earlier known-good tag>`. Earlier tags are in the GHCR package versions and in `kamal app containers`.

A web deploy has no outage: Kamal starts the new container, kamal-proxy switches to it after `/up` answers, and only then does Kamal stop the old one. The new container first runs `docker-entrypoint.sh` (`migrate`, config cache, `contracts:warm-cache`), so the switch waits for it. Keep that script fast anyway: the volume holds the file cache, so never walk it at start (a recursive `chmod -R`/`chown -R` took about 2 min 20 s on Railway in October 2026, and even a read-only `find` took about 70 s). For some seconds both web containers run `schedule:work`; the scheduler's overlap and one-server locks are in the shared Redis.

The image is never rebuilt by itself. A PHP, FrankenPHP or OS security fix reaches production only through a new build and deploy: check `php -v` in the pulled `dunglas/frankenphp:1-php8.4` base first. Both the publisher and the local build pull the base on every build (`--pull`), because `deploy-000002` to `deploy-000004` were built from a stale cached 8.4.26 base; check `php -v` in the built image too. The first tag, `deploy-000001-5ff86c292587`, was built on 2026-10-21 for the PHP 8.4.27 security release (CVE-2026-109618, CVE-2026-109619) on a locally built FrankenPHP base, because the upstream image was not yet published; see `tasks/prebuilt-image-deploy/decisions.md`.

Do not deploy the worker role between 04:00 and about 09:00 Europe/Helsinki. Since 2026-11-16 the Temporal `MorningChain` in the worker runs the morning: `futures:fetch-eex` from 04:00 (throttled to about 15 s per EEX call; a clean run finished at 05:43 on 2026-11-02, a run with retries lasts longer), the contract import from 06:00 and its completion, then the two morning consumers as soon as both producers have ended. A worker deploy restarts the interruptible EEX step from the start (the claim-based import, completion and consumer steps finish within the drain). On 2026-10-02 a deploy at about 04:18 stopped the EEX run in the old web container: its checkpoint stayed `running`, and trade dates 2026-10-01 and 2026-10-02 arrived only with the next day's run. The window protects these runs; it is not a rule of its own (user decision 2026-10-30). When today's `eex_futures`, `morning_retail` and `morning_forecast` checkpoints all have a final status (`ready` or a terminal failure, never `running` or `waiting`), a worker deploy before 09:00 is permitted with `scripts/deploy-image.sh --morning-checks-passed <TAG>`. Read the checkpoints immediately before the deploy. A web-only deploy (`--role web`) does not stop a morning run, so the window does not apply to it once the morning group is live on Temporal (cut-over record in `tasks/vps-migration/decisions.md`); before that, the morning still runs in the web scheduler, so deploy web only outside 04:00–09:00. Recovery of a missed or failed morning: first read today's `morning-chain` workflow and its children (`eex-futures-<date>`, `contract-import-<date>`). While it runs, let it run: it waits for 06:00, retries lost attempts and ticks the consumers until noon. A new chain uses the same child workflow IDs, so it fails while an old child is open. Only when the old chain and each child either does not exist (for example, the 04:00 run never started) or is closed (status Completed, Failed, Terminated or Timed out in the Temporal UI, or `temporal workflow describe`; terminate only while no claim-based step runs, with the user's approval) start a new `MorningChain` for today's Helsinki date (`MorningInput(date=...)`, new workflow ID). It runs EEX, the import, its completion and the consumer ticks. Start it early enough that both producers end before 12:00 Helsinki: EEX alone took 1 h 42 min on a clean run (2026-11-02), so start by about 10:00. The consumers' scheduled runs end at noon; when the producers end later, both consumers stay incomplete for that date, and only a separately approved run can fill them. It does not repair a `failed` consumer claim (`morning_retail`, `morning_forecast`): that needs inspection of the claim and a separately approved rerun, as before. A morning import whose store step failed (EEX or contracts; the `failed` checkpoint metadata holds the payload `path` and `sha256`) is not fetched again: after the fix, and with the user's approval, start `ImportReplay` with that reference on the same Helsinki date; for `contracts:fetch` it then runs the completion loop (`orchestration/AGENTS.md`, "Staged imports"). `ImportReplay` repairs only the producer: when it succeeds after the morning chain has closed (after noon), the retail and forecast consumers do not run for that date; do not start another `MorningChain` (it would fetch again), and fill the consumers only with a separately approved run. Do not run `contracts:fetch` by hand: with the morning group on Temporal, no scheduler runs `contracts:complete-import` for a hand-started import, so its `pending_completion` stays and the consumers stay closed (review finding PLT-001, `tasks/vps-migration/decisions.md`).

`scripts/deploy-image.sh` is a production mutation because it starts a deployment. State the image tag, the roles and the expected effect, and get explicit user confirmation before running it. Building and pushing an image, pushing a branch, or merging a PR to `main` does not change production.

### Safe-operation rules for agents

- **Never run destructive or production-mutating commands on `breezily-vps` without explicit user confirmation.** This includes deploys, `kamal app stop`/`boot`, container restarts, accessory changes, database writes, migrations, `php artisan` commands that write, queue restarts, Temporal Schedule changes, file changes on the `voltikka-storage` volume, and any command that could affect production traffic or data.
- Read-only commands are allowed for investigation: `docker ps`, `docker inspect`, bounded `docker logs` and `kamal app logs`, read-only `php artisan tinker` queries, `schedule:list`, checkpoint reads, Temporal status reads, `df`, `free`.
- Never print secrets: no `printenv`, `env`, `docker inspect` of the environment, `~/.kamal/apps/voltikka/env/` contents or connection strings in chat or logs. Pipe a needed value straight to its consumer.
- Server changes (systemd units, Docker settings, firewall, SSH) belong to `~/code/breezily-infra` and follow its `AGENTS.md`.

### Local production database snapshot

Run `scripts/sync-production-database.sh` from the repository root (`--yes` skips the prompt) to replace the ignored local SQLite database with current production application data. Since 2026-11-16 it reads the VPS database `voltikka-db` through an SSH tunnel to `breezily-vps` (the database is reachable only on the Kamal network). On the server it only reads the container address and `DB_PASSWORD` and holds the tunnel; the password reaches only the copy child environment. Safety rules: production read-only, one read-only consistent transaction, isolated Laravel config, validation before an atomic replacement, and no copy of authentication, runtime and ledger rows. Stop local Laravel, queue and database processes for the full run. Prerequisites: PHP `pdo_sqlite` and `pdo_mysql`, `ssh` access to `breezily-vps`, `sqlite3`, `lsof`. See `scripts/AGENTS.md` and `laravel/app/Services/DevelopmentDatabase/AGENTS.md`.

### Production backups and disaster recovery

- **Application backups (spatie/laravel-backup):** database-only to the GCS bucket `breezily-voltikka-backups` (project `breezily-infra`, europe-north1, 30-day soft delete, public access prevention enforced) through its S3 API (`BACKUP_DISK=s3`, `AWS_ENDPOINT=https://storage.googleapis.com`, path style). The HMAC key of the service account `voltikka-backup` (object admin on that bucket only) and the archive password are in Secret Manager (`voltikka-backup-hmac-access-id`, `voltikka-backup-hmac-secret`, `voltikka-backup-archive-password`). The bucket has uniform bucket-level access **off**: Flysystem sends an object ACL on every upload, and GCS refuses it under uniform access.
- **Server backup (restic):** the nightly breezily-infra backup at 01:30 also dumps `voltikka-db` to `gs://breezily-infra-backups`.
- Schedules (Europe/Helsinki): with the maintenance group on Temporal, the Schedule `backup-nightly` (`orchestration/src/voltikka_orchestration/schedules.py`) runs `backup:run --only-db` at 03:00, then `backup:clean` and `backup:monitor` in the same job (also after a failed backup, so the monitor reports it). The web scheduler (`laravel/routes/console.php`) keeps only `backup:run --only-files --filename-suffix=files`, weekly on Sunday at 02:30, for `storage/app/public` on the web volume. Before the maintenance cut-over, `console.php` ran all four (clean 03:30, monitor 03:45).
- Archives are AES-256 zips. A restore needs the archive password, which `ops-agent` cannot read: run a restore or drill on the server, with the password from the container environment, never printed. Drill of 2026-11-15: an archive from GCS restored into a throwaway `mysql:9.7` container (`--network none`) in 300 s, 60 of 60 tables (`tasks/vps-migration/decisions.md`).
- Archives made on Railway (before 2026-11-15 19:35 Helsinki, so including that day's 03:00 backup) stay in the Railway bucket `voltikka-backups` until the Railway project is deleted. They open with the Railway variables: archives made before 2026-10-22 08:10 UTC with `BACKUP_ARCHIVE_PASSWORD_UNTIL_2026_10_22`, later ones with `BACKUP_ARCHIVE_PASSWORD`. Read them before the project is deleted if they must stay restorable.
- Any restore, backup deletion, credential change or manual production backup run is production-mutating and requires explicit user confirmation.

## Retired Railway project

Voltikka ran on Railway until 2026-11-15 19:35 Helsinki. On 2026-11-16 08:31 the deployments of `voltikka`, `voltikka-worker` and `MySQL` were removed (user approval); the project, the MySQL volume and the buckets are kept, so a rollback is still possible (`tasks/vps-migration/cutover-plan.md`, "Rollback": redeploy MySQL and `deploy-000026-b147c81b13b1`, and dump the VPS data back first). Railway's Temporal namespace `voltikka-prod` has its S Schedules paused. Every Railway change is a production change that needs explicit user confirmation; use explicit IDs and prefix CLI calls with `RAILWAY_CALLER=skill:use-railway@1.2.2`.

| Resource | Name | ID |
|----------|------|----|
| Workspace | Breezily | `3382ff24-215b-4936-9726-abb79ace7744` |
| Project | Voltikka | `6d8cae01-1006-409f-8108-1d51f1abc676` |
| Environment | production | `9245cef8-41d0-486e-862f-193726511dba` |
| App service | voltikka | `700d0624-fa96-4266-876c-e37640d220ea` |
| Database service | MySQL | `beb2ba12-4a7b-416b-b4b1-596434dc3215` |
| Backup bucket | voltikka-backups | `460e1b25-73fc-45e3-a43a-0473d2d2b86d` |
| Forecast archive bucket (old S model files; private) | voltikka-forecast | `c03e6eed-e49a-4a73-a4e6-00e7a8d44818` |
| Temporal worker service | voltikka-worker | `73a37ca9-6280-4695-856a-7674e548e74c` |

## Visual redesign implementation

The picture-book redesign in `design/` is being built into Laravel; see `tasks/redesign-implementation/` (spec, decisions, shared agent brief). Foundation: `laravel/resources/css/tokens.css` (copy of `design/voltikka-tokens.css`; keep identical), `laravel/resources/css/redesign*.css`, Blade `x-ink.*` (sparkle, wave, hairline, category glyph) and `x-site.*` (hero, top bar, footer, …), `App\Support\Season` (current Europe/Helsinki season, art URLs, hero text tone). Art is built from `design/` PNG files by `scripts/build-design-art.sh` into `laravel/public/images/art/<name>-<season>[-<width>].webp`. A page with a painted hero passes `heroTone` to the layout outside any prepared-data cache. Take exact values from the Paper file with `get_jsx`, never from screenshots. Every public page now has its redesign (2026-10-16); each page area owns a `redesign-<area>.css` file and an art fragment `scripts/design-art/<area>.sh` (`scripts/build-design-art.sh <area>` builds one). Chart legends use `x-ink.series-line`, which mirrors the label colour rules of `inkSeriesStyle()` in `laravel/resources/js/contract-price-statistics.js`. `resources/views/errors/404.blade.php` is the redesigned 404 page.

## Browser based testing

You can use agent browser skill to access a browser and do browser-based testing or access websites.

## Form input processing

- A field in which a visitor enters a value must normally sync to Livewire only on blur. Use `wire:model.live.blur` (Livewire 4 sends no request for a plain `wire:model.blur`, and `.blur.live` sends on each keystroke); do not use live, input, or change processing while the visitor edits text, numbers, email, telephone, URL, dates, times, or a textarea.
- Search and autocomplete fields are the deliberate exception. Mark them with `data-search-input` and use `wire:model.live.debounce.Nms` so results update while the visitor types without one request per keystroke.
- Checkboxes, radio buttons, selects, range sliders, file inputs, preset buttons, and other complete discrete choices can process immediately. They do not have an unfinished typing state.
- If Enter must commit a typed value, make Enter blur the field so blur remains the one processing boundary.
- Numeric fields use a non-negative HTML `min` unless the domain is legitimately signed. HTML is not authoritative: normalize or reject invalid values in the Livewire component before calculation, and show an accessible notice when a value is corrected. Mark a genuinely signed field with `data-allow-negative` and document why.
- `laravel/tests/Unit/FormInputBlurPolicyTest.php` enforces the binding and numeric-minimum rules over all Laravel Blade templates. Update that test only when the interaction policy itself changes, not to allow one form to bypass it.

## Task tracking

Track work in **Task Buddy** (user decision 2026-12-01): Space `voltikka`, task keys `VOL-…`, through the `task-buddy` MCP tools or the `tb` CLI. Before starting, attach a session (`sessions_attach`) and read the Space context (`context_get`). Then create or pick up the task, keep its status current, and record its scope, "done" checks, decisions and findings in the task body, comments or task documents, not in local files.

**The local `tasks/` folder is legacy.** Do not create new task folders. Existing folders stay as historical records: many context files cite their `decisions.md` and evidence files, and those links remain valid. `tasks/AGENTS.md` describes the old format for reading them.

**A task is not a reminder.** Nobody reads an old task. Anything that must happen at a future date belongs in the section below, and ideally in a scheduled command that surfaces itself. See `## Dated follow-ups`.

## Code review workflow

Skills and reviewer roles live in Task Buddy, Space `voltikka`: `tb context` lists the skills, `tb skill <name>` prints one, and `tb docs --space voltikka --prefix roles/` lists the roles. A feature goes through `feature-planning`, `feature-build`, `code-review` (the Space's reviewer roles against the plan, before the PR) and `pr-review` (CodeRabbit on every push, one Greptile review per PR, then the merge). Model routing is in each role's frontmatter and in Space voltikka's `review/config.md`, which also holds the Greptile tier patterns and Voltikka's review rules. Gemini 4 Neon writes all Finnish public copy, including review fixes (see `## Writing rules for public copy`).

Shared external review standards live in `.greptile/` (`rules.md`, scoped rules in `config.json`); `.coderabbit.yaml` points at them, and the ignore lists in `.greptile/config.json`, `.coderabbit.yaml` and `GREPTILE_IGNORED` in `review/config.md` stay equal. Non-code content is excluded from external review (`tasks/`, `media/`, `research/`, `market-review/editions/`, `design/`, `videos/`, `remotion/`, `.autoclaude/`, built images, lockfiles); a PR with only such changes skips code-review and Greptile, and merges once CodeRabbit reports the files as skipped. `market-review/tools/` and `laravel/` stay in review.

## Dated follow-ups

Time-triggered work that is not yet possible. Check this list when the date has passed. Each item says what unblocks it and where the detail lives. **Remove an item once it is done**, and do not add anything here that a scheduled command already surfaces on its own.

### After 2026-11-30 — delete the Voltikka Railway project

Production runs on the VPS since 2026-11-15 19:35 Helsinki. The Railway services `voltikka`, `voltikka-worker` and `MySQL` have no deployment since 2026-11-16 08:31 (volumes and buckets kept), so a rollback is still possible (`tasks/vps-migration/cutover-plan.md`, "Rollback"). Decision 8 keeps the project for at least two weeks. After 2026-11-30, and only with the user's approval, delete the project (it holds the MySQL volume and the old buckets `voltikka-backups` and `voltikka-forecast`). See `tasks/vps-migration/decisions.md`.

### Before 2028-11-07 — rotate the VPS Temporal API key

The Temporal Cloud API key of namespace `voltikka-prod-vps.lw6f1` (GCP Secret Manager project `breezily-infra`, secret `voltikka-temporal-api-key`) expires on 2028-11-07. After the expiry, the VPS worker cannot connect and no Temporal Schedule runs. About one month before, make a new key in Temporal Cloud, add it as a new secret version, redeploy the worker role, then delete the old key. If the namespace has changed after the cut-over, update this item. See `tasks/vps-migration/decisions.md`.

### After 2026-11-15 — score the falling-market forecast holdout

The old fixed-term forecast (`fixed_term_futures_adjusted_v1`) said `rising` for every term on every day from 2026-09-14, while medians fell, because its expanding drift term dominated. On 2026-10-16 the drift-free model M2 (`fixed_term_futures_only_v1`) replaced it as an interim fix. A pre-declared study froze eight candidate models and a decision rule on 2026-10-16; its 30-day holdout targets end on 2026-11-14 and decide whether M2 stays or a refinement replaces it.

1. Run `scripts/sync-production-database.sh`, then `export.py` into a new `export-YYYYMMDD/` and `harness.py <new export> --frozen export-20261016` in `tasks/forecast-falling-market-study/`.
2. Check that holdout predictions equal the frozen `results-20261016.json` (or explain listed revisions), then apply the spec's decision rule.
3. Recommend the result to the user. A production model change needs separate approval.

Interim 7/14-day holdout outcomes exist after 2026-10-22/2026-10-29, but they are secondary and do not replace the 30-day decision. See `tasks/forecast-falling-market-study/spec.md`.

### After 2026-10-01 — calibrate the market-reset pricing coefficient

Live pricing currently annualises monthly/quarterly market-reset contracts with **one global pass-through coefficient, `beta = 1.0`** (`RESET_FORWARD_SHIFT_ENABLED`, enabled in production since 2026-07-25). That value is measured only for the **monthly** cadence: `retail-premiums:calibrate` on 2026-07-25 gives a gated monthly figure of **0.81** (VAT incl.) / **0.94** (VAT excl.) from the two companies with at least 3 pass-through pairs, which is within the 0.25 review threshold of the configured 1.0. The **27 quarterly lineages use it as an unverified prior** — quarterly products reprice four times a year, and the FI futures curve only exists from 2026-04-08, so each quarterly lineage had just one usable period.

The **1 October 2026** resets give every quarterly lineage a second period, so roughly 24 lineages contribute a pass-through step at once. At that point:

1. Run `php artisan retail-premiums:calibrate` (it is also scheduled monthly and logs to `storage/logs/retail-premium-calibration.log`).
2. Compare the measured per-company/per-cadence coefficient against the global 1.0.
3. If quarterly pass-through differs materially, either retune `RESET_FORWARD_SHIFT_BETA` or implement per-company parameters as specified in `laravel/app/Services/CanonicalPricing/MarketReset/AGENTS.md`.

This moves real published prices for named companies, so treat a retune as a reviewed change and not a config tweak. Full measurements, and several explicitly retracted earlier conclusions, are in `tasks/market-reset-annualised-pricing/decisions.md`.

## Repository Structure

```
voltikka/
├── laravel/                 # Main Laravel 13 application
│   ├── app/
│   │   ├── Livewire/        # Livewire components
│   │   ├── Models/          # Eloquent models
│   │   ├── Services/        # Business logic and external API integrations
│   │   └── Console/Commands/ # Artisan commands
│   ├── resources/views/     # Blade templates
│   ├── database/migrations/ # Database migrations
│   └── data-investigation/  # API structure documentation
├── design/                  # Visual redesign: brand guide, design spec, art, Paper link; see design/AGENTS.md
├── orchestration/           # Temporal workflows and Python worker; see orchestration/AGENTS.md
├── forecast/                # Own spot price forecast models (S model s_v1, Python package); see forecast/AGENTS.md
├── market-review/           # Monthly electricity market review: tools and one folder per edition; see market-review/AGENTS.md
├── media/                   # Dated media story pitches and press material built from Voltikka data
├── videos/                  # Code-rendered marketing video (HTML scenes → Playwright → ffmpeg); see videos/AGENTS.md
├── press-db/                # Electricity news archive and journalist database for PR (Python, SQLite, personal data kept out of the site DB; Temporal jobs: news daily, journalists weekly; read-only Filament pages "Toimittajat" and "Uutiset"); see press-db/AGENTS.md
│                            #   Journalist outreach (VOL-58): Task Buddy task per conversation, mail from a voltikka.fi mailbox only after Seppo's `approved`
├── legacy/                  # Deprecated code (not in active use)
│   ├── python/              # Old Python services
│   └── voltikka/            # Old SvelteKit frontend
└── tasks/                   # Legacy agent task folders (historical records); new work is tracked in Task Buddy
```

## Build and Run Commands

### Laravel Application
```bash
cd laravel
composer install
npm install && npm run build   # Vite build for CSS/JS
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link       # Expose storage/app/public logos and other public files
php artisan serve              # Runs on http://127.0.0.1:8000
```

### Key Artisan Commands
```bash
# Contract data
php artisan contracts:fetch                # Fetch contracts from Azure API and auto-link high-confidence replacements
php artisan contracts:detect-replacements  # Report likely replacements for inactive contracts
php artisan contracts:link-replacements    # Persist high-confidence replacement links
php artisan contracts:republish-gated-pricing  # Re-run the relational price publication gate over already-published interpretations and refill the days they lost (dry run without --apply)
php artisan contracts:backfill-historical-interpretations  # Plan isolated historical interpretation episodes; read-only unless an exact plan hash is applied
php artisan contracts:repair-statistics-date --date=YYYY-MM-DD  # Add snapshots the current writer missed on a past date, from dated evidence; dry run unless --apply
php artisan contracts:withdraw-conflicting-statistics --from=YYYY-MM-DD --to=YYYY-MM-DD  # Remove past statistics rows priced from a conflicting source and rebuild their aggregates; dry run unless --apply
php artisan contracts:backfill-seller-set-energy-price-index --date=YYYY-MM-DD  # Preview the seller-set index of one date; reversible: --apply --operation=UUID --digest=…, then --undo=UUID [--apply]

# Spot prices
php artisan spot:fetch               # Fetch current spot prices from ENTSO-E; retries transient server/connection timeouts
php artisan spot:check-freshness     # Read-only check that FI data covers the current Helsinki hour
php artisan spot:fetch-forecast      # Fetch third-party spot-price forecasts from nordpool-predict-fi
php artisan spot:backfill            # Backfill historical spot prices; retries transient server/connection timeouts per chunk
php artisan spot:averages            # Calculate spot price averages
php artisan spot:fetch-neighbours    # Fetch SE1/SE3/EE/DE-LU day-ahead prices, Helsinki yesterday onward (market reviews; region-coded, VAT 0; DE-LU gaps from SMARD via Energy-Charts)
php artisan spot:backfill --region=SE1  # Backfill one neighbour zone

# Market review system data
php artisan fingrid:fetch            # Fetch Fingrid open data as hourly values (daily window, or --from/--to backfill)
php artisan fingrid:fetch-forecast-vintages  # Append-only Fingrid 245 wind forecast vintages (own models)
php artisan fmi:fetch                # FMI station observations, radiation and forecast vintages (own models)
php artisan syke:fetch               # Syke areal precipitation and snow water equivalent (own models)

# Electricity futures
php artisan futures:fetch-eex        # Fetch EEX futures EOD settlement prices for configured Nordic month/quarter/year instruments
php artisan futures:backfill-eex     # Fetch all EEX futures history available from the public API (~45 days)

# Fixed-term price forecasts
php artisan forecasting:run-fixed-contracts       # Calculate and persist fixed-term contract price forecasts
php artisan forecasting:evaluate-fixed-contracts  # Compare matured stored forecasts with realized retail prices

# Retail premium dataset (private; spread over wholesale, never called margin or profit)
php artisan retail-premiums:collect               # Collect per-contract retail premium observations
php artisan retail-premiums:cross-check           # Read-only: compare fixed-term premiums with stored legacy gap diagnostics
php artisan retail-premiums:calibrate             # Read-only: measure market-reset pass-through (beta) per company and cadence

# Content management (VOL-62, in progress; JSON on stdin and stdout, see laravel/app/Services/Cms/AGENTS.md)
echo '{}' | php artisan cms:schema                # Operations, document types, blocks and limits; also cms:list|show|save|history|compare|restore|preview|impact|publish|unpublish and cms:media-upload|list|show|update|download, cms:review-import|review-list (a private write stores only with --apply)

# Utilities
php artisan logos:optimize           # Optimize company logos to WebP
php artisan sitemap:generate         # Write a copy to storage/app/sitemap.xml and clear the cached /sitemap.xml

# Testing
php artisan test
php artisan test --filter="ContractsFilterTest"
```

## Expired file cache disk reclamation

`cache:reclaim-expired-files` is dry-run by default. The per-instance minute schedule uses `--apply --scheduled` to reclaim expired array/object payload bytes from the default FileStore with rotating hash shards and a 30-second budget. Non-file stores are no-ops. Locked truncation keeps file inodes for waiting writers; it does not restore broad import cache flushing or change tracked generation retirement. See `laravel/app/Services/Caching/AGENTS.md` for safety limits and manual full-scan catch-up. A manual production apply is a production data change (see `## Autonomy`).

## Price-cache conflict recovery

Verified source-evidence or generation conflicts permit at most two cold-read attempts or two full private refresh candidates. Each retry clears request-local pricing state; failed candidates require durable retirement. Persistent HTTP conflicts return a plain Finnish, non-cacheable 503 instead of an automatic exception Issue. Proven complete full contract imports can defer post-import completion on exhaustion; other required failures send one safe class/reason aggregate. The approved retained-cache policy now records interpretation/EEX/manual refresh demand without replacing the active pointer. Strict current-source checks remain at new-build and promotion boundaries; retained public prices can be slightly old until replacement. Pure GET/HEAD must not calculate missing prices. Exception (user decision 2026-12-02): ContractDetail prices its own active contract at a non-preset `?kulutus=` on GET and on later Livewire updates of the same page, one contract only (3–123 ms locally, against about 5 s for a market build); rank and alternatives stay on the cached nearest preset. See `laravel/app/Services/Caching/AGENTS.md` and `laravel/app/Support/AGENTS.md`.

## Deferred contract import completion

`contracts:complete-import` checks proven pending full imports each minute, without refetching Azure or dispatching interpretation work. Existing checkpoint JSON holds exact source/target proof, run ownership, and bounded claims (60 checks, two hours, current Helsinki date only). Required statistics fence ownership under the checkpoint row lock inside their existing date transaction; cache builds stay outside it and retain two-attempt atomic promotion. Pending facts keep morning consumers closed. Exact failed targets with nonempty validation errors are settled even when active, not published. A complete full import also defers instead of failing when its initial statistics fence sees a changed active set (`evidence_changed`, for example month-start activations on 2026-10-01); that pending row has no statistics times until a completion tick calculates them. Scoped/partial imports and other statistics errors stay terminal. Completion can finish while existing cache and current-statistics guards exclude their unsafe old prices; scoped morning publication gates remain strict. Completion proof is checked at its write boundary; later morning readers retain scoped interpretation checks and publication-only forecast statistics recovery, not a permanent all-market cache UUID gate. Scoped imports never create global readiness checkpoints. Old failed stage-only records cannot resume. See `laravel/app/Services/ContractImport/AGENTS.md`. Releasing this new scheduled production writer and running a fresh full import require separate explicit approval; no automatic import retry or historical repair is added.

## Bounded morning consumers

Retail collection and forecast generation use independent five-minute background `--scheduled` runs from 07:15 and 07:30 through 12:00 Helsinki (the Laravel cron window sets the start; the command itself has no lower clock bound since phase 2, so the Temporal `MorningChain` can start it when EEX and the contract import have ended, after the morning cut-over). All freshness requirements remain. Existing checkpoints hold per-consumer/date ownership, completed outcomes and one deadline alert; waiting is quiet, and failed or interrupted writers require inspection rather than automatic retry. Manual writers share exclusion, dry runs stay read-only, and forecast publication-order recovery remains. Full EEX and contract imports now record `running` at start; final checkpoints compare run ownership. Evaluation and producer retry policy are unchanged. See `laravel/app/Services/MorningFreshness/AGENTS.md` and `tasks/bounded-morning-consumers/`.

## Staged external API imports

Every scheduled command that reads an external API and writes the database runs in two steps (user decision 2026-11-19, `tasks/staged-api-imports/`): **fetch** saves the raw responses in one gzip NDJSON payload file (`storage/app/import-payloads/<source>/<YYYY-MM-DD>/<run-id>.ndjson.gz` plus `.sha256`, no secrets, kept 14 days, not backed up), and **store** parses that file and writes the database in one transaction (two exceptions: a multi-chunk backfill commits per chunk, and `contracts:fetch` commits its import before the post-import stages, so a failed post-import stage leaves the import rows). Each command has three modes: default (both, in one process), `--fetch-only` and `--from-payload=<path>` (no API call); the last stdout line is one JSON result with a closed error key, and a store `QueryException` names SQLSTATE, driver code and table, never values. Data-meaning times come from the payload header, not the clock. In Temporal each step is two activities (fetch, then store with only the path and SHA-256); a failed store never refetches, and `ImportReplay` stores the newest same-day payload of a command again after a fix (an older payload is refused as `superseded` when a newer usable one exists). **Every new external import must follow this pattern.** See `laravel/app/Services/ImportPayload/AGENTS.md` and `orchestration/AGENTS.md`.

## Import failure Issues

`futures:fetch-eex` retries only its failed discovery tenors and EOD requests after the main pass (at most 2 passes after a 60 s pause, and only when at most 25 units failed). Recovered failures do not alert. A full run is `ready` only when this run extracted prior-date FI Base month, quarter and year rows for its latest FI trade date; the morning gate rejects a quarter/year-only run (2026-10-07: a failed month probe lost that day's forecast and retail collection). See `laravel/app/Services/ElectricityFutures/AGENTS.md`.

`spot:fetch`, `futures:fetch-eex`, and `contracts:fetch` send one explicit Sentry Issue and one safe aggregate Laravel log for a failed or incomplete invocation; the scheduler's duplicate exit-code exception for them is not reported. ENTSO-E requests retry every failed attempt, because ENTSO-E sometimes answers a stalled request with a non-5xx error. Repeated failures group by import. Recovered retries and normal empty EEX maturities do not alert. Optional interpretation/logo failures do not create import Issues. `spot:fetch --no-failure-issue` (used by the Temporal `spot-hourly` job, which retries a failed fetch and sends the one Issue itself) writes only the log line for a failed exit. Sentry Logs are separate from Issues; scheduler listeners remain unchanged. See `laravel/AGENTS.md` for the outcome, severity, and privacy rules.

## Key Features

### 1. Contract Comparison (Main Feature)
- **Location**: `app/Livewire/ContractsList.php`, `SahkosopimusIndex.php`
- **Route**: `/`, `/sahkosopimus`
- Filters by pricing model, contract type, energy source, housing type
- Listings fail closed to proven national availability until a valid exact Finnish postcode is selected; then they add only contracts linked to that postcode. The browser preference is reused without making shared cached HTML visitor-specific
- **Pricing-type filter** `?hintatyyppi=porssisahko,kiintea` (multi-select include semantics over the four `PricingBucket` cases: `porssisahko` / `paivittyva` / `kulutusvaikutus` / `kiintea`). It filters in SQL through the shared `PricingCategoryResolver::scopeBucket()`, so the bucket that listed a contract always agrees with its card band. Legacy `?pricingModelFilter=Spot|FixedPrice|Hybrid` links are mapped onto it once at mount; see `laravel/app/Livewire/AGENTS.md`
- It is the first trigger of the disclosure row above the list ("Hinnoittelu: kaikki" plus the four small category glyphs; the label states the selection), and its panel holds four inked checkbox choices with their category glyphs (`resources/views/partials/pricing-bucket-pills.blade.php`; the file name is historical). The "always visible" rule was removed (user, 2026-10-23) because the controls above the list were too crowded. The reason it was made visible still applies: ranking makes page 1 spot-heavy, so a visitor who wants price certainty needs an easy way to find the filter. A selected choice shows a filled checkbox in the category colour. A collapsed availability disclosure follows it; its trigger states the current availability (koko Suomi or the selected postcode) while the postcode form stays hidden until opened. The accordion keeps duration and energy source; its old "Hinnoittelumalli" section was removed
- Calculates annual costs based on user consumption
- SEO-optimized filter links with dual behavior (see SEO section)
- Low-prominence market-insight pills on comparison heroes reuse cached precomputed price statistics/forecasts; they are informational only and do not affect ranking. The broad pill uses a consumption-independent seller-set energy-price index of national direct General rates: Spot, Time, Season, packages, and Hybrid are outside the overall value; one supplier observation per fixed-term/open-ended/market-reset family prevents duplicate offers from dominating; fixed launch weights combine the families; and its 30-day change requires the exact prior date. Exact 6, 12, and 24 month fixed-term SEO listings keep their matching offered-energy-price statistic segment and eligible forecast duration
- **Contract cards state one of three pricing categories** (`Kiinteä hinta` / `Markkinahinta` / `Kulutusvaikutus`) as a kicker with the category glyph at the top of a ledger entry (the redesign has no card frame, tint or pill), followed by itemised receipt rows, the €/kk price, and warning lines in price-high red plus quiet fact tags. An estimated 12-month total carries one `Arvio` popover that explains the estimate and links to `/tietoa#menetelma`. All of it is derived server-side by `laravel/app/Services/ContractCard/ContractCardPresenter`, shared by the normal and featured cards; see `laravel/app/Services/ContractCard/AGENTS.md`
- Individual contract detail meta descriptions are generated from Voltikka ranking/pricing data instead of provider marketing descriptions

### 1a. First-party seller-click analytics
- **Location**: `laravel/app/Services/Analytics/`, `laravel/resources/js/attribution.js`, `laravel/resources/js/first-party-analytics.js`
- Both seller CTAs on ContractDetail send one signed `contract_order_click` event to the stateless `POST /api/analytics/events` endpoint without delaying or replacing the direct seller link. The independent analytics event (GTM data layer, forwarded to Plausible) remains
- Attribution uses `voltikka_attribution_v1` in `localStorage`, a strict 30-minute inactivity rule, first touch, and no visitor or session ID. Only source, medium, campaign, and landing pathname reach durable storage
- Server-signed facts use the displayed annual total and selected consumption plus the live rank, live universe size, and separate rank-consumption basis. Missing price and rank facts stay null
- Typed `contract_order_clicks` rows have indefinite retention at the initial release. There is no cleanup job. Rows do not contain IP addresses, user agents, full referrers, query strings, full URLs, visitor IDs, or session IDs
- Filament 5 provides a private read-only `/admin` resource with an administrator-only CSV download of all stored click rows and columns. Existing users need `is_admin=true`; valid credentials alone are insufficient, and there is no public registration or deployment-time user creation
- Filament requires PHP `ext-intl`; the production Docker image installs `libicu-dev` and compiles `intl`. Keep this extension when changing the base image
- See `laravel/app/Services/Analytics/AGENTS.md` and `laravel/app/Filament/AGENTS.md`

### 1a2. Page feedback ("Löysitkö etsimäsi?")
- **Location**: `laravel/app/Services/Analytics/PageFeedback*`, `laravel/resources/views/components/page-feedback.blade.php`, `laravel/resources/js/page-feedback.js`
- Every public page except the legal pages asks "Löysitkö etsimäsi?" (👍/👎) in a page-tailored place (listings: ledger slot 5; calculators: after a result; 404: goal question only). After "En" a page-specific reason; then a goal question, which also follows "Kyllä". Options are shuffled ("Jokin muu" last) and none is pre-selected
- `page_feedback` rows go through the existing first-party endpoint as `page_feedback`; the GTM data layer (forwarded to Plausible) gets `Feedback Vote` / `Feedback Reason` / `Feedback Goal` with codes only. Free text is deleted after 12 months (`feedback:purge-text`). Read-only Filament resource with CSV download. See `laravel/app/Services/Analytics/AGENTS.md` and `tasks/site-feedback/`

### 1b. Company pages (`/sahkosopimus/sahkoyhtiot/{slug}`)
- **Location**: `app/Livewire/CompanyDetail.php`, `app/Services/CompanyStatistics/`
- The page is household-first. Household facts and the main cards use active `Household`, `Both`, and legacy null targets. A separate section at the bottom shows active `Company` and `Both` contracts. Thus, a `Both` contract appears in both audience sections.
- The HTML title is `{company}: sähkön hinta verrattuna markkinaan | Voltikka`. The H1 stays `{company}: sähkön hinta ja sähkösopimukset`. The page also answers three related clusters with generated sections: **`{yhtiö} tarjoukset`**, **`{yhtiö}: sähkön hinta`**, and **`{yhtiö} pörssisähkö`**. All three headings always render. Their empty states do not invent offers, prices, market metrics, or Spot products. These sections use household contracts only.
- The page shows the later of the newest `last_observed_at` from active contracts' pointed source-observation episodes and the newest stored price date among active legacy contracts with no source-observation pointer as `Päivitetty`. The company contact address is labelled as contact data, not as a delivery area. Company pages have no delivery-area or FAQ section. Their annual-consumption selector uses the same compact preset rail and direct-input pattern as the main comparison page.
- The comparison reads `contract_price_daily_statistics` plus method-compatible seller rows, never a live price calculation, and uses the `annual_cost` metric because `energy_price` prices spot at that day's spot average and is not comparable with fixed contracts. Legacy seller totals come from `contract_price_snapshots`; AsOf totals come only from `contract_price_annual_costs`, with snapshots joined for company identity and the historical observed-rate guard. It prefers an internally consistent current canonical market+company date; when none exists, it can show only the latest internally consistent observed date as an explicitly historical fallback, never as today's canonical price. See `laravel/app/Services/CompanyStatistics/AGENTS.md`

### 2. Contract Price Statistics
- **Location**: `app/Livewire/ContractPriceStatistics.php`, `app/Services/ContractStatistics/ContractPriceStatisticsService.php`
- **Route**: `/sahkosopimus/tilastot`
- Tracks daily contract-price trends from imported contract prices
- Versioned annual-cost persistence uses separate `contract_price_annual_costs` rows so legacy and as-of methods can coexist without rewriting observed unit-price evidence. Historical AsOf calculations use the union of exact-date snapshot and component identities, strict interpretation chronology, exact-target as-of Spot, and supplier-episode calculation. A component-only identity yields three typed `missing_historical_snapshot_identity` exclusions under `unclassified`; snapshot-only canonical evidence stays eligible. Stored rolling-365 Spot levels require the exact target date, finite values, and valid positive hours; an older stored level is never carried forward. New local-window evidence keeps the exact 365-Helsinki-date identity. At least 98% verified coverage permits day/night shape offsets; sparse or legacy evidence can remain a level fallback but not verified local shape. A complete futures strip stays usable with zero offsets at lower confidence, retaining missing/partial historical provenance. Raw timestamps must be exact UTC hours without duplicates or non-finite values. Current canonical daily collection reuses the exact public canonical outcomes and selects v3 only for explicit active-v3 configuration (otherwise v2), then batch-loads current-pointer provenance without querying `price_components`. Historical v2 uses canonical reset estimates and date-safe supplier seasonal inputs. The old v1 hold branches remain diagnostic, not a reproduction of frozen original mathematics. Both methods use one version-aware AsOf writer, which rejects empty or incomplete apply identity sets before deletion and counts only available contributors in aggregate basis fields. The shared stored compatibility identity is method version + calculation basis + estimate method + estimate basis, without pricing basis, and stays strict for audit. Public aggregate median charts include the actual annual method version in the display key and derive a presentation regime from the dominant estimate-method family in valid AsOf basis counts (own-reference and premium forward variants are one family since 2026-10-16); minority-method changes do not split a line, while dominant transitions still do. Weekly/monthly statistics series append the latest daily median at its exact date and show point markers. Daily charts keep the dense lines clean but mark each series' latest non-null point, so a current value after a method gap cannot be invisible. The current write stays inside the required date transaction; feature-off and historical observed runs stay legacy-only. Every public annual reader filters by the configured active method. Production selects `annual_cost_as_of_v3` (rollout records: `tasks/annual-statistics-v2-rollout/apply-results.md`, `tasks/annual-statistics-history-continuity/`, `tasks/annual-v3-history-parity/`). V1 stays retained at 2026-09-11 for a dated rollback, with its snapshot joins preserved; switching back selects dated retained v1, not new current v1 calculations. Annual-method rebuilds preserve historical snapshots and price components; the separately approved conflicting-source withdrawal can remove selected historical snapshots, and `contracts:backfill-price-statistics` can replace historical snapshots (all of a date's snapshots with `--overwrite`; by default the other basis and the rebuilt contracts). V2 writes preserve stored v1 financial rows byte for byte. The annual table has no compatibility-snapshot foreign key, but same-day snapshot replacement can leave provenance IDs stale and remove company date/contract joins. Avoid overwriting the last retained v1 date. Historical correction apply defaults to v2 and also permits an explicit method-scoped v3 target. Today's snapshot/unit-statistics refresh preserves retained v2 financial rows, not their old current-day provenance snapshot IDs. Apply compares the stored baseline before writing and never runs automatically on deployment. A rebuild is nevertheless a required, planned step of each annual method change ("History follows the current method"). Historical v3 trusts a replacement link only from `electricity_contracts.replaced_by_linked_on` (Helsinki date; user decision 2026-10-16). The linker writes it for new links; migration 2026_10_16_000001 derived existing dates as max(successor first seen, predecessor last seen) + 1 day; a null date is not trusted in history. 2026-10-01 has no v3 history: the date has no stored snapshot identities, so the rebuild finds no available results (the late EEX import of 2026-10-03 affected only 2026-10-02's amounts). A production apply or an active-method switch needs a verified full database backup first and is a production data change (see `## Autonomy` and `tasks/annual-statistics-correction/rollout.md`).
- Historical backfill infers availability from `price_components.price_date`
- Spot contract totals use stored spot-price history plus supplier margin
- Forward/current snapshots use typed canonical outcomes for annual totals, unit rates, fees, Spot facts, packages, and measured offer state without reading `price_components`; historical backfill remains observed seller evidence. Both snapshot and aggregate rows carry `pricing_basis`. Current consumers select the latest date for the basis expected by the canonical flag, while older observed rows remain historical evidence. One basis owns each newly calculated date, including stale canonical exclusions. Canonical quarterly resets keep the familiar `quarterly` (`Kvartaalisähkö`) statistics segment. Monthly, seasonal, and other resets use `market_reset` (`Jaksoittain vaihtuva hinta`). Observed history keeps its original text-based keys, with no row rewrite or backward projection. The public page/CSV explain the distinction
- Contract-type energy-price table, deep-dive spot chart, and top spot callout display spot as trailing-12-month realized daily average + typical margin, with p20–p80 daily variation where applicable. These are historical unit-price views. Current canonical annual-cost ranking uses the separate forward-looking Spot estimate described below
- Commands: `contracts:calculate-price-statistics`, `contracts:backfill-price-statistics`, `contracts:warm-price-statistics-cache`
- Daily import calculates these statistics before optional percentile badge recalculation so this page keeps updating even if badge metrics fail
- Page requests serve cached prepared view data per period + consumption; cache keys include the configured active annual method and auto-bust when active statistics/snapshot/source Spot fingerprints change. Shadow annual rows do not enter the public fingerprint
- Contract and spot-price update commands queue background warming for the default `/sahkosopimus/tilastot?kulutus=5000` page state so low-traffic first visitors do not pay the expensive cache-miss rebuild

### Automated Contract Interpretation
- **Location**: `laravel/app/Services/ContractInterpretation/`, `laravel/app/Jobs/AnalyzeContractSourceSnapshot.php`
- Every distinct upstream contract payload is stored during the authoritative `contracts:fetch` database transaction as immutable evidence. Separate `contract_source_observations` episodes preserve A→B→A chronology, and `electricity_contracts.current_source_observation_id` is the only source-currentness rule
- `app/Services/ContractImport/` owns that transaction and the typed post-import workflow. Partial postcode acquisition imports available contracts with `complete=false`, preserves active rows absent from the partial response, and skips replacement linking; required statistics or cache-invalidation failures make the command fail
- Production import-time interpretation is enabled: each observed pointed episode from `contracts:fetch` visits the fingerprint-idempotent post-commit dispatcher in its own failure boundary. An unchanged episode extends; a payload transition creates a point episode. When an earlier payload recurs, stored published/superseded output is revalidated at the recurrent episode date. Still-valid output rematerializes without an LLM job; date-sensitive invalid output gets one date-scoped fallback analysis
- Valid latest interpretations automatically publish compatible classifications and current canonical pricing JSON to `electricity_contracts`; invalid or stale results do not publish
- New contracts stay inactive until first validation; changed prices for interpreted contracts wait for the new version before relational publication
- Versioned interpretation JSON is the validated pricing history
- Relational price imports resolve duplicate null-UUID component-key collisions before upsert, so zero consumption-effect placeholders cannot overwrite a real energy price
- The safe-publication gate trusts the structured API data as the baseline and blocks only on a **named reason** to doubt it: a detected deception, `conflicting` structured pricing, same-type source rows at different prices (`SourcePriceConflicts`, deterministic, whatever the model says), or an issue code not classified as harmless (unknown codes block). Conflicting or ambiguous prices are never resolved by choosing one (user decision 2026-12-01): the validator requires `conflicting`, the calculator excludes a phase with two different rates of one energy type, and each withheld contract becomes one Sentry Issue for review (`contract-pricing-withheld-conflicting`, see `laravel/app/Services/ContractInterpretation/AGENTS.md`). It never blocks merely because no 12-month total is derivable. Conflating the two closed the gate permanently on all 49 Hybrid contracts on 2026-07-24 — a Hybrid's consumption effect is never quantified by the seller — and blanked the `hybrid`/Joustosähkö line on `/sahkosopimus/tilastot`
- `relational_pricing_published` is decided once at publication and read by every later import, so relaxing that gate reaches already-published contracts only through `php artisan contracts:republish-gated-pricing`
- Commands: `php artisan contracts:interpret`, `php artisan contracts:republish-gated-pricing`
- Historical reconstruction uses dedicated episode and interpretation tables. `contracts:backfill-historical-interpretations` is read-only by default. It streams deterministic 25-contract discovery chunks into a compact exact-manifest/action plan, verifies the plan hash before any apply write, and repeats discovery in one transaction to persist full audit payloads. Semantic LLM reuse still ignores storage row IDs, while a separate manifest fingerprint binds every target date, snapshot ID, component composite ID, and normalized economic digest. Backcast prose can recover stable classification/mechanism facts, but versioned deterministic validation binds each numeric billed/package fact to one cited exact structured component by canonical type, source unit, amount role, and scoped discount timing. It also requires null recurring-period dates and consumption-effect numbers and forbids `detected` backcast deception. Historical model calls use a 300-second, one-HTTP-attempt policy. One initial call plus two repair calls fits the 1,000-second historical job timeout. The shared Supervisor worker runs `php -d memory_limit=512M artisan queue:work --queue=default,historical-interpretation --timeout=1020 --tries=3 --max-time=3600 --memory=256`, and database queue `retry_after` has a code-enforced minimum of 1,050 seconds. Laravel checks the maximum time between jobs, so the current job finishes before Supervisor starts a fresh worker. A lower environment value cannot release the job while it still runs. The versioned AsOf resolver can use one exact-current-fingerprint validated result only when immutable source chronology has no covering observation; older dedicated analyses are ignored and all other source-path failures stay closed. Eligible pre-cutoff episodes can align semantic methods across the rollout, but component-only dates and real evidence/method transitions remain unavailable or chart gaps. The 2026-07-22 cutoff is deliberate because later dates use immutable source chronology. There is no schedule. The public method is `annual_cost_as_of_v3` as of 2026-09-22 (v2 was activated on 2026-09-12); v1 remains dated rollback evidence at 2026-09-11 with snapshot joins preserved. See `tasks/annual-statistics-v2-rollout/apply-results.md`

### Canonical phase-aware pricing (deceptive-pricing fix)
- **Annualized comparison policy (user decision 2026-09-15):** the primary metric is a comparable annualized contract price, not a next-12-month bill promise. Always annualize the six-month term, regardless of continuation or Hybrid classification. Preserve known non-fixed-term prices, then project unknown months with current FI futures and a defensible retail premium from own lineage → comparable company → comparable market evidence. Incomplete promotions must not improve ranking; use one trusted lineage resolver and separate fee changes from energy repricing. Monthly future projections remain accepted estimates. The authoritative [approved annualized comparison policy](laravel/app/Services/CanonicalPricing/AGENTS.md#approved-annualized-comparison-policy-2026-09-15) governs intended future changes where the older estimator/ranking notes below conflict. See [source-backed financial and public behavior](laravel/app/Services/CanonicalPricing/AGENTS.md#source-backed-financial-and-public-behavior) before treating any target rule as implemented. It does not redesign ordinary fully known 12/24-month first-year pricing, imply deployment, or authorize production mutations. Existing billing, VAT, data, cache, and historical-evidence safeguards remain.
- **Implemented stages:** shared lineage, six-month annualization, promotion guards, unchanged-energy/fee-only handling, current reset premium fallback, and mandatory base-effect Hybrid support (reusing the unchanged-energy supplier and known-period reset paths). Source-backed actual/normal energy plans, proof-bound current parser use, normal evidence/premium integration and strict public transport are implemented, including `energy_price_guaranteed`. Actual certainty and estimated normal savings remain separate. Five materially limited sources remain Unknown. A later announced 11 holds 11 without a valid new reference, never old 9. See `tasks/source-validated-energy-rules/current-integration-plan.md`, `service-integration.md`, `public-output.md` and `source-language-completion.md`. Producer activation is a separate, coordinated five-key profile switch; the defaults remain V4/v19/v17/parser-v1 (`tasks/source-validated-energy-rules/release-plan.md`: the profile switch and its compatible rollback limits).
- **Canonical pricing is the intended source of truth for every price Voltikka publishes.** The raw Azure API structured price is a seller-controlled input and is subject to manipulative presentation — a promo rate in the priced fields with the increase disclosed only in prose is the recurring case. The interpretation pipeline exists to detect exactly that, so where canonical pricing and the relational components disagree, canonical wins. A surface that silently falls back to relational rows, or drops a contract because it has none, is a bug: it re-exposes the manipulation the pipeline caught. Standard/featured cards and ContractDetail current receipt, title/meta price text, and Product JSON-LD are canonical-only when the flag is on; missing values are omitted, excluded outcomes have no unit offer, and historical charts/timelines remain relational observed evidence. The company-directory counts, averages, lowest prices, and price rankings accept only listed canonical metrics; canonical-only contracts work and excluded or missing outcomes cannot become zero. Company offer sections, the SEO offer listing/JSON-LD, and weekly-offers generated data/API/prompt use only canonical measured benefits and exact typed offer terms in canonical mode; controlled Finnish copy comes from component type, actual/normal amount, and resolved timing, never seller text or raw phase labels. Short fixed terms show the real-term benefit, while packages, excluded outcomes, unsafe integrity states, zero-benefit rows, and offers without a supported typed term are absent. Weekly offers rank by the measured 5,000 kWh customer benefit, then the canonical total, and batch all three consumption evaluations without loading relational rows. The public contract list/show API omits relational component rows in canonical mode and returns typed `current_pricing` plus the canonical `calculated_cost` when consumption is requested; feature-off responses retain the legacy component resources. Canonical batch pricing now stays in `ContractPricingViewData` / `CanonicalContractMetric` through card, company, ranking, weekly-offer, and API preparation, with arrays limited to Laravel cache, Eloquent presentation, and HTTP transport boundaries. All three bill-comparison surfaces also use one typed canonical period outcome with realized hourly Spot history, phase/mechanism timing, package allowances, and fail-closed unavailable reasons; feature-off keeps legacy component period pricing. Broader consumer migration remains in `tasks/canonical-pricing-source-of-truth-completion/`
- **Location**: `laravel/app/Services/CanonicalPricing/`
- `PricingMode` is one immutable request/command snapshot for canonical state, reset-shift state, expected statistics basis, and cache markers. `CalculatedCostPayloadSchema::VERSION` is the one calculated-cost cache schema; list, company, ranking, and prepared-page caches keep separate outer versions but all include this shared dependency. Current shared schema v20 invalidates calculated-cost semantics without rewriting stored historical statistics or interpretations or switching the stored annual method. Shared annual prices retain the last active generation across midnight and beyond 48 hours. Complete imports with successful required statistics build all eight presets and the default company totals privately, verify every payload, then atomically activate one generation. Approved retained-cache policy: interpretation/EEX/manual updates record durable refresh demand, retain active prices, and use a per-instance background producer for verified replacement. Public GET/HEAD reads must use cached annual metrics, including local cards and reference tiers; they never build market prices. Exception (user decision 2026-12-02): ContractDetail prices its own active contract at a non-preset `?kulutus=` on GET and on later Livewire updates of the same page, one contract only (3–123 ms locally, against about 5 s for a market build); rank and alternatives stay on the cached nearest preset. Current availability and compatible classification remain guarded, but a newer source/publication pointer alone does not remove a previously verified price. Strict current-source checks remain for new builds. Exact custom calculation is permitted after an explicit user action; the consumption calculator's Compare action must prepare its exact profile before redirecting to a cache-only GET. Missing compatible prices are unavailable, never zero or an approximated preset. See `tasks/sentry-contract-detail-timeout-150596689/cache-policy-spec.md`. Relational publication permission never gates canonical listability. Retired tracked payloads receive one hour of reader grace, then a bounded scheduled cleanup physically deletes exact owned keys with durable retry state. This is not a database snapshot. See `laravel/app/Services/Caching/AGENTS.md`
- Consumes the validated `canonical_pricing`/`canonical_source_consistency`/`canonical_calculation` JSON to calculate accurate 12-month prices across pricing phases, so a cheap promotional price that later increases (disclosed only in the description) no longer flatters a contract in rankings
- Monthly included-energy packages are phase-level canonical pricing: one monthly fee includes one monthly kWh allowance, unused allowance does not carry over, and only that calendar month's excess uses the c/kWh rate. Package terms are not promotions. Package phases contain no duplicate billed fee/rate components, and malformed or unsupported package data fails closed
- Active structured `UntilDate` and first-N-month discounts must survive interpretation as exact scoped discounted phases plus their known normal-price continuation. Deterministic validation rejects missing, wrong-scope, wrong-amount, or unsafe discount timelines; expired and `has_discount=false` metadata do not create phases. Spot margin discounts map to `spot_margin` from every source tariff slot
- Assigns a deterministic comparability verdict deciding list inclusion and sort key. Known prices stay exact; unknown annual segments use an explicit latest applicable price or disclosed normal continuation. A later known phase always wins. No gap becomes free energy or extended promo savings. Unknown future prices alone do not exclude a contract; unidentifiable or conflicting pricing does. Short fixed terms use real-term costs (including explicit in-term assumptions) annualized for comparison; Hybrids keep every disclosed base phase and exclude the consumption effect. Typed facts generate warnings, never LLM summary prose
- Annual consumption defaults to the same flat calendar-month profile across tariffs; explicit heating/cooling retains its shape. Relative dates, ordinary fee proration, and monthly output use no-overflow contract anniversaries; package fees/allowances stay calendar-month scoped. Inherited one-time fees apply once. Annual equivalent rates reconcile with billed energy and costed consumption
- Canonical VAT convention: Household/Both/legacy-null prices include VAT; Company prices exclude it. Explicit component VAT is normalized in calculation copies; unknown VAT assumes the target basis. Shared inclusive market curves and Spot values convert once for Company, not again after offsets. Source interpretations and stored historical evidence are not rewritten
- Adds a tiered deterministic deceptive-pricing label: a short warning line on the ledger entry ("Hinta nousee 1.8.2026") and a detailed detail-page notice with both prices, the change date, and the first-year € impact. Only `misleading_first_12_months = detected` contracts get a label; UI copy is generated from typed fields, never the raw LLM summary
- **Gated behind `CANONICAL_PRICING_ENABLED` (default off)**; when off, the legacy `ContractPriceCalculator` behavior is unchanged. Staged with `php artisan contracts:compare-canonical-pricing` (diffs legacy vs canonical totals and lists exclusions/labels)
- **Current estimator scope:** v1/v2 retain their separate Historical identity/reference rules. Explicit annual v3 uses shared Current semantics with dated anchors across trusted replacement lineage and exact-date premiums, not current pointers; a replacement link counts only when its `replaced_by_linked_on` date is on or before the target. Remaining differences require date safety or missing evidence; this is not full-store amount parity. Current guards finite prior-vintage evidence, reports effective hold beta 0, uses the selected full-profile seasonal anchor and discloses only actually billed model floors. Ambiguous known-short duration ranges fail closed; fee-only short terms require in-term energy proof. `RESET_FORWARD_SHIFT_ENABLED` remains reset-only, and legitimate negative Spot remains allowed. See the closest estimator contexts for details.
- **Market-reset annualised pricing** (`laravel/app/Services/CanonicalPricing/MarketReset/`): market-reset products (monthly/quarterly/seasonal/other repricing, e.g. Kokkolan Tyyni, Helen Markkinahintasähkö, kvartaalisähkö, Lumme Perussähkö) used to be annualised by holding the **current period's seasonal price** flat for twelve months, which understated them badly in summer and overstated them in winter across roughly 32 lineages. They are now annualised with an FI forward-curve shift, `P_m = P_current + beta * (F_m - F_reference)`: the current period stays exact and only the tail is repriced. Cadence `other` stays an estimate and uses the quarterly calendar and reference proxy because the seller does not publish exact reset boundaries. **Two vintages on purpose** — `F_m` reads today's curve because the coming year's level is what the customer pays, while `F_reference` reads the **pricing** vintage (latest `trade_date` before the current period started) because that is the forward the seller priced from; reading it at today's vintage inflates the implied spread by pure front-month convergence (measured 1.58 c/kWh, about +79 €/yr at 5000 kWh). Current ladder: forward curve with a valid own reference, or comparable premium fallback when that reference is missing → multi-year spot seasonal index (lower confidence) → hold flat. V1/v2 Historical retain their old reference/fallback rules. Explicit annual v3 uses the Current ladder with dated reset premiums and never reads current peers; see `MarketReset/AGENTS.md` for the bounded integration. **Gated behind its own `RESET_FORWARD_SHIFT_ENABLED` (default off)** because `CANONICAL_PRICING_ENABLED` is already true in production; the flag varies the list/ranking/page cache keys. Staged with `php artisan contracts:compare-canonical-pricing --resets`. Cards and detail pages show the known current-period price and the estimated 12-month equivalent as two separate figures; there is deliberately **no** deceptive-pricing label, because a published reset mechanism is not hidden promotional text
- **Supplier-adjusted open-ended annual pricing** (`laravel/app/Services/CanonicalPricing/SupplierAdjusted/`): the current local path shares unchanged-energy `General`/`Time`/`Season` extraction across redundant phases and fully disclosed fee-only changes for eligible `OpenEnded` contracts. It supports ordinary `FixedPrice` and mandatory base-effect Hybrid contracts, with separate comparable premium families and the effect excluded. V1/v2 Historical keep the strict one-phase ordinary path; explicit annual v3 uses Current candidate semantics on dated evidence. Source-proved energy-changing promotion/future plans now use the paired rule path and existing estimators; see `tasks/source-validated-energy-rules/service-integration.md`. Packages, Spot margins and recurring resets do not enter this supplier path. See `SupplierAdjusted/AGENTS.md` for exact eligibility and evidence limits. The current calendar-month remainder stays at the published rate. Later months use an FI forward shift anchored to the start of the current observed seller-price episode, then fall back to a Spot seasonal index and hold-current. Time and Season tariffs apply the same additive monthly shift to each exact current rate. Statistics snapshot weights serve episode matching only; the displayed 12-month equivalent uses billed energy and costed consumption. Episode matching follows date-ordered evidence across bases, with observed precedence only on the same date; gaps, unknowns, conflicts, and a newer rate change break the run. All rungs remain typed estimates in `supplier_adjusted_estimate`; exact bill-period pricing stays factual. Multiple monthly-fee variants use the calculator's existing conservative maximum rule; this covers both Sulaketariffi's five identical €4.20 components and fuse-size fee variants without changing the exact current fee used for ranking. Cards and ContractDetail separate published current rates from the estimated annual equivalent and show the shared Arvio popover for every fallback rung, without claiming a reset cadence. Ordinary contracts retain Kiinteä hinta; Hybrid copy also states that the consumption effect is excluded
- **Forward-looking Spot annual pricing** (`laravel/app/Services/CanonicalPricing/SpotForward/`): canonical Spot rankings use the FI Base forward curve normalized to the audience VAT basis for every month touched by the coming 12-month window. The in-delivery month uses its last pre-delivery curve; later months use the latest curve before the comparison date. The rolling-365 overall/day/night evidence supplies only an additive intraday load-shape adjustment. The exact contract margin, fees, phases, and measured discounts are then applied. Missing, stale, or incomplete curve evidence falls back as one typed `rolling_365_fallback` when historical levels exist; it never mixes forward and historical months. A complete curve with insufficient historical shape stays available at lower confidence with explicit zero day/night offsets. New `rolling_30d_local` / `rolling_365d_local` records use Helsinki date windows and explicit UTC-hour parsing; readers accept legacy types, prefer local on same-date ties, and retain legacy/coverage provenance without rewriting old records. `spot_estimate` records both curve vintages, monthly prices, shape evidence, confidence, and fallback flags. Exact-period bill comparison still uses realized hourly Spot prices and never the annual projection
- **TO BE IMPLEMENTED IN THE FUTURE**: per-company calibration of that estimate (the reference period each seller prices from, and the pass-through coefficient). Blocked on data that cannot be bought back — the FI futures curve only exists from 2026-04-08 and EEX serves an approximately 45-day rolling window, so earlier vintages are permanently gone. Becomes possible for quarterly products after the **1 October 2026** resets. The first rollout therefore uses one global coefficient (`beta = 1.0`)
- See `laravel/app/Services/CanonicalPricing/AGENTS.md` and `laravel/app/Services/CanonicalPricing/MarketReset/AGENTS.md`

### Retail premium dataset (private, no public UI)
- **Location**: `laravel/app/Services/RetailPremium/`, `retail_premium_observations`
- Records per contract-lineage price period how far a retail price sits above the wholesale price the seller could have hedged at, against every candidate futures reference at the vintage the price was set. Call it **retail premium** or **spread over wholesale**, never margin or profit — it also pays for hedging, load shape, imbalance, credit risk, acquisition, billing, and service
- Immediate purpose is calibrating the market-reset estimate above; longer term it supports pass-through asymmetry analysis and seller value profiling
- Rows are immutable by default and `method_version` is part of row identity, so a method change inserts new rows beside the old ones. **Any analysis must filter to the current `method_version` pair**
- Command `retail-premiums:collect` (bounded five-minute background ticks from 07:15 through 12:00 Europe/Helsinki); the scheduled form uses `--scheduled` and defers unless the same-day full contract and EEX checkpoints, exactly one pointed source-observation episode and current publication for every active contract (a contract whose current interpretation failed validation is skipped and recorded on the checkpoint, so one failure no longer stops the whole collection), current-run prior-date FI Base proof, and recent FI Base database data are ready. Historical/manual collection remains opt-in and compatible. Read-only diagnostic: `retail-premiums:cross-check`
- Scheduled collection failed on every ready day from 2026-09-21 to 2026-10-16 because a same-payload reinterpretation rewrote phase labels and evidence text; the compatibility check now ignores only that text when the episode, snapshot and price signature are the same
- See `laravel/app/Services/RetailPremium/AGENTS.md`

### 3. Fixed-term Price Forecasting
- **Location**: `app/Services/PriceForecasting/`, `app/Models/FixedContractPriceForecast.php`, `app/Livewire/FixedContractPriceForecast.php`
- **Route**: `/sahkosopimus/sahkon-hintaennuste`
- **Commands**: generation, evaluation, and read-only `forecasting:report-fixed-contracts`.
- The generation model is `fixed_term_futures_only_v1` (2026-10-16): current price plus only the seven-calendar-day fixed-delivery-basket FI Base futures feature with fixed ridge 1. Fit term 6/12/24, p20/median/p80 and horizon independently. Default horizon 30; full and feature cohorts each need max(20, configured minimum) unique starts with targets strictly before issue. Missing futures omits the forecast. The previous `fixed_term_futures_adjusted_v1` also added the expanding mean of past retail changes; that drift said `rising` every day from 2026-09-14 while prices fell, so it was removed. Fitted slopes are near zero, so most forecasts are about unchanged. Do not restore a drift term. See `tasks/forecast-falling-market-study/`.
- Current input is exact-date unit_statistics_v1 in PricingMode's basis. History uses observed prefix before term-specific canonical presence and canonical continuation after it; both pair endpoints must have the same basis. Latest ID owns a day before finite validation. Invalid presence establishes the boundary; missing/invalid canonical dates never permit observed fallback. Annual methods do not gate this unit history. Zero and negative finite values are valid.
- Confidence uses accepted current-basis full pairs only, at unchanged 120/365 thresholds. It describes history coverage, not accuracy. Legacy financial/futures columns stay null; real fixed-basket diagnostics and fitted parameters are saved as feature metadata. No new migration is required. Old forecasts and completed evaluations remain intact and evaluable from saved provenance. Forecast freshness again requires current EEX checkpoint/current-run prior-FI proof and recent prior-date FI Base data; retail-premium checks and statistics recovery rules stay unchanged.
- Public saved-direction outlooks say rise/fall/approximately unchanged, never lock/wait. Dates/horizon and visible uncertainty qualify them; unknown, incomplete and mixed remain distinct. Independently fitted quantiles can cross: the page warns without sorting, and the article keeps its ordered-distribution guard. Median teasers stay independent. p20/p80 are not uncertainty bounds. The offered-price history is separate and must not be truncated by a model switch.
- Evaluation uses saved basis/method/threshold on exact targets. New outcomes are correct/wrong_way/missed_move/false_move. The read-only median report separates compatibility groups and shows valid n, unique issue days and unchanged-direction baseline. Completed rows are not rewritten. Dry run is read-only.
- **Schedule:** the Laravel scheduler fallback runs five-minute background generation ticks with `--scheduled` from 07:30 through 12:00 Europe/Helsinki; in production the Temporal `MorningChain` starts generation after the producers finish, subject to the same noon deadline. The fallback evaluates at 07:45; in production the Temporal `ContractImport` workflow runs the evaluation right after the import and its completion checks. Publication-order-only recovery can overwrite current statistics and recheck the full gate on a non-dry run; missing EEX readiness blocks recovery. No deployment-time generation is added.
- Every other generation model pin is rejected before recovery writes. Model/horizon cache identities isolate the new rows. Switching hides old public forecasts until new generation. Switching the generation model is a production data change: the next scheduled `MorningChain` run writes the new model's forecasts. So the approval comes before the deploy, and the request carries a dry run for the target date. Until TB-63 configures Voltikka's release guard, that approval is the user's.
- Isolated replay matches 123 frozen primary median predictions and all nine September 13 lanes against an independent formula. Quantile arithmetic verification is not measured quantile accuracy. Production has January 21 onward retail history; the export begins April 8, so exact production values differ. See `laravel/app/Services/PriceForecasting/AGENTS.md` and `tasks/futures-adjusted-forecast-release/` for policy, replay and release plan.

### 4. Spot Price Display
- **Location**: `app/Livewire/SpotPrice.php`, `HeaderSpotPrice.php`
- **Route**: `/spot-price`
- **Data source**: ENTSO-E API via `EntsoeService` for official actual prices; optional third-party forecast feed from `vividfog/nordpool-predict-fi` for hours after official prices end
- **Import safety**: ENTSO-E requests default to a 5-second connection timeout and 30-second total timeout. The hourly Europe/Helsinki import runs on one server and expires its overlap mutex after 60 minutes. An independent read-only freshness check runs at minute 10 without an overlap mutex. It writes a Laravel error log when the latest official FI row does not cover the current Helsinki hour.
- Features:
  - Hourly and 15-minute price granularity
  - Third-party forecast section clearly separated from official prices with source citation
  - Real-time current price in the header, loaded by one shared retrying/60-second refresh loop; zero and negative values are valid prices
  - Household appliance cost calculators (sauna, laundry, dishwasher, water heater)
  - Historical comparisons (daily, weekly, monthly, year-over-year)
  - Price charts with signed zero baselines so negative hourly and 15-minute prices extend in the opposite direction from positive prices
  - CSV export

### Monthly market review data
- The review is a monthly product with its own top-level folder `market-review/` (user decision 2026-11-06; see `market-review/AGENTS.md`): spec, `data-inventory.md` (every needed source, its frequency and its gap), decisions, `tools/` (scripts) and `editions/<YYYY-MM>/` (one folder per month)
- Collected for the review, not yet read by any public page: neighbour-zone day-ahead prices (`spot:fetch-neighbours`, in the spot tables with their own region), Fingrid hourly system data (`fingrid:fetch`, `fingrid_hourly_values`, see `laravel/app/Services/Fingrid/AGENTS.md`), and append-only third-party spot-forecast vintages (`spot_price_forecast_runs`)
- ENTSO-E A03 curves are expanded since 2026-11-01. Stored FI spot history before that date has missing hours, some hourly means from 3 of 4 quarters, and in 2022–2024 every second month holds only one day. `php artisan spot:repair-history --from=YYYY-MM --to=YYYY-MM [--apply]` repairs it (dry run by default); a production apply needs explicit approval (see `laravel/app/Services/SpotPriceImport/AGENTS.md`)
- A published monthly figure must be frozen in its own snapshot; live Fingrid rows are corrected later
- First edition: October 2026, published 6.11.2026 with its YouTube video (draft and figures: `market-review/editions/2026-10/`). Two layers on one page: consumers on top, "Tarkemmat tiedot" (mainly for journalists; the public heading does not name them) below
- Public page (2026-11-06): `/markkinakatsaus` always shows the latest review and `/markkinakatsaus/YYYY-MM` one review; both are self-canonical (user decision). October and November 2026 are frozen Blade views with their own charts and CSV, listed in `laravel/config/market_reviews.php` (`draft => true` returns 404 outside local). From December 2026 a review is a CMS document with an imported data bundle, published without a deploy (VOL-62; commands in `market-review/AGENTS.md`). See `laravel/AGENTS.md` ("Monthly market review page")

- Writing: the site-wide rules in `## Writing rules for public copy` apply. Review-specific structure: the consumer layer gives the most space to the two house types (Datahub BE02 electrically heated, BE03 without electric heating) and a few sentences to the apartment (BE01). In the journalist layer the key-figures table holds outcome figures only, the factor table has factor, effect (raised/lowered/small) and explanation, and predictions have their own section after the contract market. Details and reasons: `market-review/decisions.md` (2026-11-06 sections)

### Temporal orchestration
- Task `tasks/temporal-orchestration/` (phase 0 approved 2026-11-07: Temporal Cloud, Python as the only Temporal SDK, PHP work as `php artisan` activities, one image with a separate `voltikka-worker` service). Pilot: the own S forecast (`SDailyForecast`, `SWeeklyRefit`). Code: `orchestration/` (see its AGENTS.md); readiness facts: `php artisan orchestration:readiness` (`laravel/app/Services/Orchestration/`). Production (since 2026-11-15): Temporal Cloud namespace `voltikka-prod-vps.lw6f1` (AWS eu-central-1, API-key auth; secret `voltikka-temporal-api-key`) and the Kamal role `worker`, deployed with `scripts/deploy-image.sh` (both roles) or `--role worker` (same image as the web role; the 04:00–09:00 refusal applies when the worker role is deployed, because the morning chain runs in it). The S pilot is a live test with no public output. The old Railway namespace `voltikka-prod` has its Schedules paused. `SDailyForecast` waits on one gate per input: each gate re-checks its readiness key and fetches again every 10 minutes until the input is ready or its deadline passes, and an acquisition failure of a daily collector job is retried every 10 minutes for 2 hours (`tasks/s-forecast-gates/`). The hourly FI `spot:fetch` (`spot-hourly`) retries a failed fetch every 10 minutes until minute 45, because ENTSO-E fails for hours at a time and the day-ahead gate, `/spot-price` and the social post wait for FI D+1 (`orchestration/AGENTS.md`).
- Phase 2 (user decisions 2026-11-08, `tasks/temporal-orchestration/phase2-plan.md`; collectors live since 2026-11-09; maintenance, spot and morning listed on 2026-11-16, live from their cut-over recorded in `tasks/vps-migration/decisions.md`; only the web-volume jobs stay in `console.php`): scheduled jobs move to Temporal Schedules (`orchestration/src/voltikka_orchestration/schedules.py`, `jobs.py`) one group at a time: collectors, maintenance, spot, morning (event-chained `MorningChain`). A group's Temporal Schedules and its `laravel/routes/console.php` entries never both run: `TEMPORAL_SCHEDULE_GROUPS` (config `orchestration.temporal_schedule_groups`) lists the groups that Temporal runs, and `console.php` skips them (an unknown name stops the scheduler). User decision 2026-11-09: phase 2 goes live only on the VPS (`tasks/vps-migration/`); production sets `TEMPORAL_SCHEDULE_GROUPS: collectors,maintenance,spot,morning` on the web role. Move the next group only with the runbook in `tasks/vps-migration/decisions.md` (deploy web, check `schedule:list`, then apply the group's Schedules). When the morning group is listed, the web scheduler adds `logos:download` (the Temporal import uses `--skip-logos`). `WebSchedulerTest` and `orchestration/tests/test_console_groups.py` keep the groups of both sides equal. The VPS uses a shared Redis cache (`CACHE_STORE=redis` on every role) from the start, because maintenance, spot and morning jobs write the cache. Both Kamal roles get the shared `env` of `config/deploy.yml`, so the pricing flags (part of the cache keys) are equal on web and worker. Temporal retries lost attempts. Workflows can repeat failed acquisitions for selected collectors, hourly spot imports, S forecast gates and partial weekly refit downloads. On a worker deploy, interruptible commands stop and repeat on the new worker; claim-based commands finish in the drain (Kamal `stop_timeout: 3960` on the worker, above the 65-minute `GRACEFUL_SHUTDOWN`).

### Own spot price forecast models
- Task: `tasks/own-forecast-model-data/` (spec, decisions). Two models: short term (hourly D+1..D+7) and medium term (2–3 months, weekly/monthly with ranges). They are not a copy of nordpool-predict-fi; it is a baseline to beat. No public UI in this task
- Phase 1 inputs: FMI (`fmi:fetch`, `app/Services/Fmi/`), Syke (`syke:fetch`), Fingrid 245 vintages, Open-Meteo hourly neighbour wind and solar forecast (only where FMI/Syke/Fingrid have no data; user rule), `App\Support\FinnishHolidays`. Exception (user decision 2026-11-06): the frozen S model `s_v1` reads all its weather from the Open-Meteo sources it was trained on: the Single Runs API (`weather:fetch --only=ecmwf_00z`) and, for its 7-day southern temperature, Previous Runs lead-1 values (`--only=ecmwf_prev_day1`); FMI's ECMWF copy stays collected for a comparison. Contract with the Temporal pilot: `tasks/own-forecast-model-data/s-model-freeze.md`; production code in `forecast/` (package `voltikka_forecast.s`, local). Forecast vintages are append-only in `hourly_forecast_runs`; a model must use only the vintage that existed at its issue time

### Daily spot social publication
- `spot:fetch` has no social side effects. It only persists Spot data, calculates averages, and warms caches.
- `social:publish-daily-spot` has no schedule since 2026-11-26 (user decision: the Remotion videos are no longer used); since the same day the production image has no Remotion project and no Chromium, so the command renders only from a local checkout, and `social:weekly-offers-video` likewise. A manual publication waits for complete hourly data for the Helsinki content date and next date.
- External posting defaults off through `SPOT_SOCIAL_PUBLISHING_ENABLED=false`. A unique Helsinki `content_date` ledger prevents repeated normal publication.
- Failed or active processing attempts never retry automatically. An operator can use `--retry --date=YYYY-MM-DD` only after inspecting PostFast; provider timeouts can be uncertain because external posts can exist even when Voltikka records failure.
- See `laravel/app/Services/SpotSocial/AGENTS.md` for claim, retry, and partial-success rules.

### 5. Solar Panel Calculator
- **Location**: `app/Livewire/SolarCalculator.php`
- **Route**: `/aurinkopaneelit/laskuri`
- **Services**:
  - `DigitransitGeocodingService` - Finnish address geocoding
  - `PvgisService` - EU PVGIS API for solar production estimates
  - `SolarCalculatorService` - Orchestration layer
- Features:
  - Address autocomplete with geocoding
  - System size and shading configuration
  - Monthly production estimates
  - Savings calculation based on self-consumption

### 6. Electricity Consumption Calculator
- **Location**: `app/Livewire/ConsumptionCalculator.php`
- **Route**: `/sahkosopimus/laskuri`
- Estimates annual consumption based on housing type and heating

### 7. Bill Comparison ("Maksatko liikaa?")
- **Location**: `app/Livewire/BillComparison.php`, `app/Services/BillComparison/BillComparisonService.php`
- **Route**: `/maksatko-liikaa`
- Visitor enters one electricity bill's date range, consumption (kWh) and total paid (energy-contract portion, excl. siirto); the tool computes what each active market contract would have cost for the same period+consumption and ranks the user's bill alongside them
- The bill total is the anchor — the user's pricing model / day-night split / margin are never modelled. Optional energy-price/base-fee inputs are explanatory only
- Leads with monthly + annualized savings (seasonal-adjusted via a heating toggle); spot contracts use actual historical hourly spot prices for the period
- No new models / DB writes; pure compute, ephemeral. See `laravel/app/Services/BillComparison/AGENTS.md`
- The same comparison is also available **in-listing** on the contract comparison pages (`/sahkosopimus` and all household SEO listing pages + cheapest): an optional, collapsed bill entry reranks the listed contracts by their exact billing-period cost and shows EUR savings vs the user's current contract directly on the cards, without leaving the listing. Period basis only (facts); gated behind `ContractsList::$showBillComparison` (on by default for `SeoContractsList`/`SahkosopimusIndex`, off on the homepage and on business pages). Listing cards deep-link the visitor's consumption to the contract detail page via `?kulutus=` (clean self-canonical keeps it non-indexable). Comparison pages use a compact layout (slim hero, consumption chip row, collapsed bill/calculator disclosures) so contracts sit high on the page. See `laravel/app/Livewire/AGENTS.md`
- A third surface is the **contract detail page** module "Vertaa nykyiseen sähkölaskuusi" (`ContractDetail`, always open, the first section under the header, drawn as the torn-paper bill of `/maksatko-liikaa`): the same bill priced against that one contract through `BillComparisonService::periodRowsForContracts()`, with the save/pay-more delta and honest unavailability states. Period basis only, per-user compute, never cached. The two period-basis surfaces share their inputs (`app/Livewire/Concerns/BillComparisonInputs.php`) and their form (`resources/views/partials/bill-comparison-form.blade.php`) so they cannot drift

### 8. Sähkön postinumerolotto (default supply by network area, VOL-77)
- **Routes**: `/postinumerolotto` (plain GET controller `DefaultSupplyController`, no Livewire, no session; optional `?postinumero=` lookup; any non-empty raw query string, even `?&&`, renders `noindex,follow`), `/postinumerolotto.csv` (`DefaultSupplyCsvController`)
- What a household pays on the toimitusvelvollinen (default-supply) contract of each network area, and its **torkkumaksu**: the annual cost above the cheapest nationally sold fixed-term contract of at least 12 months. Also a card on city listing pages, page 1 (`partials/default-supply-city-card.blade.php`)
- Data: the frozen repo file `laravel/resources/default-supply/areas.php`, read and validated by `App\Support\DefaultSupplyAreas`; one projection (`DefaultSupplyTable`) for the page, CSV and card. Published seller prices only (VAT included), never Voltikka's annualised estimate; the comparator is a dated snapshot in the same file, not live. Update procedure (one PR per tariff release): `laravel/resources/default-supply/AGENTS.md`
- One block per network area (no wide table; user decision 2026-12-12); a matched postcode narrows the list to its areas. Linked as "Postinumerolotto" from the top bar's Sähködata dropdown and the footer's "Data ja selvitykset", as "Sähkön postinumerolotto" from the SEO listing pages' "Muut palvelut", and from the city card

## Laravel Architecture

### Key Models (`app/Models/`)

| Model | Description |
|-------|-------------|
| `ElectricityContract` | Contract with pricing_model, target_group, metering |
| `Company` | Electricity provider (primary key: name) |
| `PriceComponent` | Pricing components (Monthly, General, DayTime, NightTime, SeasonalWinter, SeasonalOther) |
| `ElectricitySource` | Energy mix (renewable, fossil, nuclear percentages) |
| `SpotPriceHour` | Hourly spot prices |
| `SpotPriceQuarter` | 15-minute spot prices |
| `SpotPriceAverage` | Calculated averages (daily, monthly, yearly, rolling) |
| `SpotPriceForecast` | Third-party hourly spot-price forecasts, stored separately from official actual prices |
| `FixedContractPriceForecast` | Stored fixed-term price forecasts plus realized actual/error metrics |
| `ContractOrderClick` | Durable typed seller-CTA event with signed price/rank facts and indefinite retention |
| `Postcode` | Finnish postcodes with municipality data |

### Key Livewire Components (`app/Livewire/`)

| Component | Description |
|-----------|-------------|
| `ContractsList` | Main contracts listing with filters |
| `SahkosopimusIndex` | SEO landing page for /sahkosopimus |
| `ContractDetail` | Single contract view |
| `CompanyDetail` | Company profile with their contracts, offers, market comparison and FAQ |
| `CompanyList` | List of all electricity companies |
| `SpotPrice` | Spot price page with analytics |
| `HeaderSpotPrice` | Compact spot price in header |
| `SolarCalculator` | Solar panel production calculator |
| `SeoContractsList` | SEO-optimized filtered contract lists |
| `CheapestContracts` | Cheapest contracts ranking |
| `LocationsList` | Browse by municipality |

### Key Services (`app/Services/`)

| Service | Description |
|---------|-------------|
| `ContractPriceCalculator` | Calculates annual contract costs |
| `ContractCard/ContractCardPresenter` | One server-side view model for both contract-card templates: pricing category, type-band copy, receipt rows, estimate explanation, footer warnings/facts |
| `EntsoeService` | Fetches official spot prices from ENTSO-E API |
| `SpotForecasts/NordpoolPredictFiService` | Fetches the public nordpool-predict-fi forecast feed for display as an attributed third-party forecast |
| `SpotPriceAverageService` | Calculates spot price statistics |
| `PvgisService` | Fetches solar production data from EU PVGIS |
| `DigitransitGeocodingService` | Finnish address geocoding |
| `SolarCalculatorService` | Solar calculator orchestration |
| `CompanyLogoService` | Handles company logo URLs with WebP optimization |
| `AzureConsumerApiClient` | Fetches contracts from Azure API |
| `PriceForecasting/FixedTermPriceForecastService` | Adds a fitted futures-change adjustment (no drift term) to current prices, separately by term and quantile |

### Important Fields

#### ElectricityContract
| Field | Values | Description |
|-------|--------|-------------|
| `pricing_model` | Spot, FixedPrice, Hybrid | **Use this for filtering spot contracts** |
| `target_group` | Household, Company, Both | Consumer vs business |
| `contract_type` | OpenEnded, FixedTerm | Contract duration type |
| `metering` | General, Time, Season | Tariff structure |
| `fixed_time_range` | Below6, Fixed6, Between711, Fixed12, Between1323, Fixed24, Over24, Other | Fixed-term duration bucket |
| `replaced_by_contract_id` | contract id or null | Forward link to detected replacement contract |

#### PriceComponent Types
`price_component_type` is written verbatim from the upstream API payload, so this
list is descriptive, not a closed enum. Code that maps types must fall back for
unknown values instead of dropping the component.

| Type | Description |
|------|-------------|
| Monthly | Fixed monthly fee (€/month) |
| General | Single rate (c/kWh); on a `Spot` contract this is the **margin**, not the energy price |
| DayTime | Day rate 07-22 (c/kWh) |
| NightTime | Night rate 22-07 (c/kWh) |
| SeasonalWinterDay | Winter rate Nov-Mar (c/kWh). Upstream has also used `SeasonalWinter`; handle both |
| SeasonalOther | Other seasons (c/kWh) |
| Spot | Spot margin as its own component (c/kWh); rare, currently one inactive Hybrid contract |

## Routes

### Main Routes
| Route | Component | Description |
|-------|-----------|-------------|
| `/` | ContractsList | Homepage with contracts |
| `/sahkosopimus` | SahkosopimusIndex | Main comparison landing page |
| `/sahkosopimus/sopimus/{id}` | ContractDetail | Contract detail |
| `/sahkosopimus/sahkoyhtiot` | CompanyList | All companies |
| `/sahkosopimus/sahkoyhtiot/{slug}` | CompanyDetail | Company profile |
| `/sahkosopimus/laskuri` | ConsumptionCalculator | Consumption calculator |
| `/maksatko-liikaa` | BillComparison | "Am I paying too much?" bill comparison |
| `/sahkosopimus/halvin-sahkosopimus` | CheapestContracts | Cheapest contracts |
| `/sahkosopimus/tilastot` | ContractPriceStatistics | Contract price trend statistics |
| `/sahkosopimus/yritykselle` | SeoContractsList | Business contracts |
| `/spot-price` | SpotPrice | Spot price analytics |
| `/aurinkopaneelit/laskuri` | SolarCalculator | Solar calculator |
| `/vartti-kerrallaan` | redirect | Former address of the song page (VOL-61): one 301 to `/artikkeli/vartti-kerrallaan` (CMS article) |
| `/markkinakatsaus`, `/markkinakatsaus/{YYYY-MM}` | MarketReview | Monthly market review: latest and one review, both self-canonical; drafts 404 outside local. CMS reviews from December 2026 |
| `/artikkeli`, `/artikkeli/{path}` | Cms\ContentPageController | CMS article index, nested categories and articles (VOL-62); a former path is one 301; the index is 404 while there is neither a published top-level category nor a published article without a primary category |
| `/sahkosopimus/kannattaako-porssisahko`, `/sahkosopimus/kannattaako-maaraaikainen` | Cms\ContentPageController | Contract guides: CMS articles with a fixed path and live widgets |
| `/postinumerolotto`, `/postinumerolotto.csv` | DefaultSupplyController, DefaultSupplyCsvController | Default-supply price and torkkumaksu by network area (VOL-77); self-canonical, any query string is noindex |

### SEO Routes
| Route Pattern | Type |
|---------------|------|
| `/sahkosopimus/paikkakunnat/{location}` | City-specific (e.g., /sahkosopimus/paikkakunnat/helsinki) |
| `/sahkosopimus/omakotitalo`, `/kerrostalo`, `/rivitalo` | Housing type |
| `/sahkosopimus/porssisahko`, `/kiintea-hinta`, `/kvartaalisahko`, `/aikasahko`, `/kausisahko`, `/joustosahko`, `/yleissahko`, `/kulutusvaikutus` | Pricing type |
| `/sahkosopimus/maaraaikainen`, `/maaraaikainen-6-kk`, `/maaraaikainen-12-kk`, `/maaraaikainen-24-kk`, `/toistaiseksi` | Contract duration |
| `/sahkosopimus/tuulisahko`, `/aurinkosahko`, `/vihrea-sahko` | Energy source |
| `/sahkosopimus/sahkotarjous` | Promotions/offers |
| `/sahkosopimus/yritykselle` | Business contracts |

All SEO listing pages use `SeoContractsList`. The general and exact 6-, 12-, and 24-month fixed-term pages keep contract cards first. On page 1, a server-rendered guide follows the results and helps the visitor choose a duration and pricing mechanism. It compares fully fixed 6-, 12-, and 24-month medians on one common date, shows the energy-price and annual euro difference from the page baseline, summarizes all listed contracts by the shared pricing categories, and translates the matching eligible forecast to euros at the selected consumption. The p20–p80 range stays secondary. Monthly fees stay outside duration and forecast euro changes. Bill mode and page 2 do not show personalized guide data. Location pages must match a real `municipalities.slug`; unknown `/sahkosopimus/paikkakunnat/{location}` slugs return 404 instead of rendering fabricated city pages. See "Creating SEO Contract Listing Pages" for how to add new ones.

## External APIs

### Azure Consumer API (Contract Data)
- Endpoint: `https://ev-shv-prod-app-wa-consumerapi1.azurewebsites.net/api/productlist/{postcode}`
- Returns full contract details
- Structure documented in `laravel/data-investigation/contract-structure.md`

### ENTSO-E API (Spot Prices)
- Fetches Finnish day-ahead electricity prices
- Service: `EntsoeService`
- Config: `services.entsoe.api_key`, `services.entsoe.finland_eic`
- Supports both hourly and 15-minute resolution

### EEX API (Electricity Futures)
- Fetches electricity futures end-of-day settlement prices from `https://api.eex-group.com/pub/market-data/chart/eod`
- Service: `App\Services\ElectricityFutures\EexFuturesService`
- Command: `php artisan futures:fetch-eex`
- Config: `config/eex_futures.php`
- Requires `Referer: https://www.eex.com/`; public chart history is limited to roughly 45 days
- Maturity/delivery selection uses EEX `YYYYMM` maturity parameters, matching the web UI delivery dropdown values; the collector dynamically probes `price-ticker` once per tenor because out-of-bounds maturities return empty HTTP 200 payloads, then reuses the discovered maturity values across markets
- EEX requests are throttled by default with roughly 15 seconds between public API calls (`EEX_FUTURES_REQUEST_DELAY_SECONDS`, jitter configurable)
- Default instruments are EEX Nordic System Price and Nordic zonal Base Month, Quarter, and Year futures; Baltic instruments must be added only after verified EEX short codes exist

### Open-Meteo (weather for the market review and own models)
- Free API, non-commercial use only. User decision (2026-11-01, confirmed 2026-11-02): Voltikka's use is non-commercial while the website is not monetised. **Before any monetisation (ads, paid affiliate links, paid features), move to a paid plan**; the current collection needs "API Professional" (Standard lacks the archive, ensemble and seasonal APIs). See `laravel/app/Services/OpenMeteo/AGENTS.md`

### EU PVGIS API (Solar Production)
- Endpoint: `https://re.jrc.ec.europa.eu/api/v5_2/PVcalc`
- Service: `PvgisService`
- Returns monthly and annual solar production estimates

### Digitransit Geocoding API (Address Search)
- Finnish address geocoding
- Service: `DigitransitGeocodingService`
- Used by solar calculator for address lookup

## Domain Knowledge

- **VAT rate**: 25.5% (changed from 24% in September 2024)
- **Night hours**: 22:00-07:00 Finnish time (8 hours = 33% of day)
- **Winter months**: January, February, March, November, December
- **Spot contracts**: Identified by `pricing_model = 'Spot'`, NOT by name matching
- **Company logos**: Stored in Google Cloud Storage, optimized to WebP format

## Contract Replacement Handling

Inactive contracts are kept in the database for history and SEO continuity. They are not deleted.

### Current behavior
- Active contract detail pages render normally.
- Inactive contracts with a high-confidence replacement chain redirect with **301** to the latest active replacement.
- Inactive contracts without a trusted replacement still render their normal contract detail page for historical reference, but with a `noindex` robots meta tag. Their history timeline begins with an explicit “no longer on sale” status node and labels the latest `price_components.price_date` only as the last date Voltikka observed the contract on sale, not as an exact expiry date.
- Inactive contract detail pages without a trusted replacement are excluded from the sitemap.

### Replacement matching rules
The matcher is intentionally conservative and only auto-links when confidence is high.

Hard requirements:
- same provider
- same `contract_type`
- same `metering`
- same `pricing_model`
- same `target_group`
- if fixed-term, same `fixed_time_range`

Name matching then scores candidates by:
- normalized base-name similarity
- identity token overlap
- profile/variant token overlap
- full-string similarity
- tolerance for promotion text changes like `0€ perusmaksu`, `ensimmäiset 3 kk`, etc.

### Main implementation files
- `app/Services/ContractReplacementMatcher.php`
- `app/Services/ContractReplacementLinker.php`
- `app/Console/Commands/DetectReplacementContracts.php`
- `app/Console/Commands/LinkReplacementContracts.php`
- `app/Livewire/ContractDetail.php`
- `app/Models/ElectricityContract.php`

See `laravel/AGENTS.md` for detailed implementation and chain-querying guidance.

## Code Patterns

### Filtering Contracts by Type
```php
// Spot contracts (pörssisähkö)
ElectricityContract::where('pricing_model', 'Spot')->get();

// Fixed price contracts
ElectricityContract::where('pricing_model', 'FixedPrice')->get();

// Household contracts only
ElectricityContract::where('target_group', 'Household')->get();
```

### Filtering by Energy Source
```php
// 100% renewable
ElectricityContract::whereHas('electricitySource', fn($q) =>
    $q->where('renewable_total', 100)
)->get();

// Fossil-free
ElectricityContract::whereHas('electricitySource', fn($q) =>
    $q->where('fossil_total', 0)
)->get();

// Has wind power
ElectricityContract::whereHas('electricitySource', fn($q) =>
    $q->where('renewable_wind', '>', 0)
)->get();
```

### Price Calculation 
```php
use App\Services\ContractPriceCalculator;
use App\Services\DTO\EnergyUsage;

$calculator = app(ContractPriceCalculator::class);
$usage = new EnergyUsage(total: 5000, basicLiving: 5000);
$result = $calculator->calculate($priceComponents, $contractData, $usage);
```

### Discount-aware pricing behavior
- `ContractPriceCalculator` now supports structured price-component discounts for first-year estimates
- calculation inputs should include latest price components with discount metadata, not only raw `price`
- contract list/cache code must avoid eager-loading full `priceComponents` history for all active contracts; use `ElectricityContract::getLatestPriceComponentsForCalculation()` so list metric rebuilds stay under memory limits
- discounted totals are component-scoped:
  - monthly fee promos apply only to `Monthly`
  - energy promos apply only to the matching energy component type
- result payloads can include both:
  - discounted totals (`total_cost`, `monthly_costs`)
  - base totals before promotions (`base_total_cost`, `base_monthly_costs`)
  - promo savings (`discount_savings_total`, `monthly_discount_savings`)
- use `ElectricityContract::getLatestPriceComponentsForCalculation()` when preparing calculator input so promo metadata is preserved

### Spot Price Access
```php
use App\Models\SpotPriceHour;
use App\Models\SpotPriceAverage;

// Current Finnish prices
$prices = SpotPriceHour::forRegion('FI')
    ->whereBetween('utc_datetime', [$start, $end])
    ->get();

// Rolling averages
$avg365 = SpotPriceAverage::latestRolling365Days('FI');
$avg30 = SpotPriceAverage::latestRolling30Days('FI');
```

## SEO Architecture

### Schema.org Structured Data
Pages include JSON-LD structured data for rich search results:
- `ContractsList` - ItemList of electricity contracts
- `ContractDetail` - Product schema for individual contracts
- `CompanyDetail` - Organization schema for companies
- `SolarCalculator` - WebApplication schema

Implementation: Each Livewire component has a `getJsonLdSchema()` method that returns the schema data, rendered via `<x-schema-markup>` component.

### Open Graph images
Every page sends `og:image` (1200 × 630 JPEG) and `twitter:card` `summary_large_image`. By default a page passes its hero art name as `ogArt` beside `heroTone`; `App\Support\Season::ogImage()` picks `public/images/og/<art>-<season>.jpg`, else the home hero of this season, else `og/default.jpg`. A page with its own share image passes `ogImageUrl` and `ogImageAlt` instead (the song page and CMS articles with a social image). The images are built by `scripts/build-design-art.sh og` (hero art + the wordmark tag); they contain no price, contract or seller. See `laravel/AGENTS.md` ("Site shell").

### Filter Links (Dual Behavior)
The visible pricing-type choices (`resources/views/partials/pricing-bucket-pills.blade.php`) have dual behavior for SEO optimization:

1. **When NO filters are selected**: the three buckets that own a canonical SEO page render as `<a href="...">` links to that page (`/sahkosopimus/porssisahko`, `/sahkosopimus/kiintea-hinta`, `/sahkosopimus/kulutusvaikutus`), so search engines crawl the real landing page instead of a query-string variant. `wire:click.prevent` keeps a human click filtering in place.

2. **When ANY filter IS selected**: every choice becomes a Livewire toggle button (`wire:click`). This prevents infinite URL combinations.

The `ContractsList::$showSeoFilterLinks` property controls this behavior — enabled only on `/sahkosopimus` (`SahkosopimusIndex`), not on the SEO listing pages or the cheapest page, where a choice link would drop the context that page ranks for. The `paivittyva` bucket owns no canonical page and stays a toggle in every state. See `laravel/app/Livewire/AGENTS.md` ("Pricing-type filter").

### Pagination SEO
- URLs use query string `?page=N` for unique, crawlable URLs
- Empty, malformed, zero, and negative page values normalize to page 1; a page greater than the listing paginator's last page returns HTTP 404 without a redirect
- Page titles include "– Sivu N" suffix for pages > 1
- `rel="canonical"`, `rel="prev"`, and `rel="next"` link tags are added for valid pages
- Valid city/location pages after page 1 use `noindex,follow`; their shared local and regional contract section renders only on page 1, while those contracts stay excluded from the main paginator on every page
- Changing filters or consumption resets pagination to page 1

### Sitemap
- Sitemap URLs are generated by `app/Services/SitemapService.php` and served at `/sitemap.xml` through a cached route.
- Main indexable pages include `/sahkosopimus/tilastot`; keep `tests/Feature/SitemapTest.php` updated when adding canonical SEO pages.
- The route cache key lives in `SitemapService::CACHE_KEY`; bump or clear it when stale production sitemap content must be forced to refresh.

### Creating SEO Contract Listing Pages (Step-by-Step)

All SEO contract listing pages use the **`SeoContractsList`** Livewire component (`app/Livewire/SeoContractsList.php`) and the shared Blade template (`resources/views/livewire/seo-contracts-list.blade.php`). New pages are added by configuring the existing component, NOT by creating new components.

#### Page Categories

There are several types of SEO listing pages, each differentiated by a route parameter:

| Category | Route Parameter | Example Slug | Example URL |
|----------|----------------|-------------|-------------|
| Pricing type | `pricingType` | `porssisahko` | `/sahkosopimus/porssisahko` |
| Housing type | `housingType` | `omakotitalo` | `/sahkosopimus/omakotitalo` |
| Energy source | `energySource` | `tuulisahko` | `/sahkosopimus/tuulisahko` |
| Contract duration | `contractDuration` + optional exact `fixedTimeRange` | `maaraaikainen-12-kk` | `/sahkosopimus/maaraaikainen-12-kk` |
| City/Location | `location` | `helsinki` | `/sahkosopimus/paikkakunnat/helsinki` |
| Target group | `targetGroup` | `Company` | `/sahkosopimus/yritykselle` |
| Offer type | `offerType` | `promotion` | `/sahkosopimus/sahkotarjous` |

#### Checklist: Adding a New SEO Pricing Type Page

When adding a new pricing type page (e.g., `/sahkosopimus/yleissahko`), update these files in order:

**1. Route — `routes/web.php`**
Add a new route in the "SEO Pricing Type Routes" section (BEFORE the city catch-all route at the bottom):
```php
Route::get('/sahkosopimus/yleissahko', SeoContractsList::class)
    ->name('seo.pricing.yleissahko')
    ->defaults('pricingType', 'PricingTypeKey');
```
The `pricingType` default value must match a key used in the component's filtering logic.

**2. Component — `app/Livewire/SeoContractsList.php`**
Update these arrays/methods in the component:

- **`$pricingTypeNames`** — Add the Finnish display name:
  ```php
  'PricingTypeKey' => 'Display Name',
  ```
- **`generateSeoTitle()`** — Add a `match` case for the SEO page title (used in `<title>` tag)
- **`generateMetaDescription()`** — Add a meta description (used in `<meta name="description">`)
- **`generateCanonicalUrl()`** — Add the slug mapping in `$slugMap`:
  ```php
  'PricingTypeKey' => 'url-slug',
  ```
- **`getPageHeadingProperty()`** — The H1 heading is auto-generated from `$pricingTypeNames` as `"{Name}sopimukset"`. Override in the method if a custom heading is needed.
- **`getPricingTypeIntroText()`** — Add a descriptive intro paragraph (2-3 sentences explaining the contract type, shown below the H1)
- **`getContractsProperty()`** — If the new pricing type needs custom filtering logic (e.g., matching by name/description patterns instead of `pricing_model` field), add an `elseif` block in the pricing filter section. Standard `pricing_model` values (Spot, FixedPrice, Hybrid) are handled automatically.

**3. Sitemap — `app/Services/SitemapService.php`**
Add the URL slug to the `$pricingTypes` array:
```php
protected array $pricingTypes = [
    'porssisahko',
    'kiintea-hinta',
    // ...
    'yleissahko',  // Add here
];
```

**4. Internal Links — `resources/views/livewire/seo-contracts-list.blade.php`**
Add the new page to the "Katso myös" (See also) section's "Hinnoittelumalli" list:
```html
<li>
    <a href="/sahkosopimus/yleissahko" class="hover:text-coral-600">Display Name</a>
</li>
```

**5. Navigation (optional) — `resources/views/layouts/app.blade.php`**
If the page should appear in the site navigation or footer, add links in:
- Desktop dropdown menu (search for "kvartaalisahko" to find the section)
- Mobile collapsible menu
- Footer links section

#### SEO Content Elements per Page

Each SEO listing page automatically includes:

| Element | Source Method | Description |
|---------|-------------|-------------|
| `<title>` tag | `generateSeoTitle()` | Format: "Vertaa {type}sopimuksia (N sopimusta) \| Voltikka" |
| Meta description | `generateMetaDescription()` | 150-160 char description for search results |
| Canonical URL | `generateCanonicalUrl()` | Self-referencing canonical with slug |
| H1 heading | `getPageHeadingProperty()` | Usually "{Type}sopimukset" |
| Intro text | `getSeoIntroTextProperty()` | 2-3 sentence description below H1 |
| JSON-LD | `generateJsonLd()` | ItemList schema with Service items |
| Breadcrumbs | Blade template | Etusivu > Sähkösopimukset > {Page heading} |
| Internal links | Blade template | "Katso myös" section with cross-links |

#### Contract Filtering Logic

For pricing type pages, the `getContractsProperty()` method determines which contracts to show:

- **`Spot` / `Hybrid`**: filter by `pricing_model` column directly
- **`FixedPrice` (`kiintea-hinta`) and `GeneralElectricity` (`yleissahko`)** retain the SQL constraint `pricing_model = FixedPrice` **AND** `canonical_calculation->status = 'exact'`. A plain source-enum filter would also admit quarterly/monthly market resets. This constraint proves neither a constant first-year/whole-contract energy price nor a source-backed guarantee: disclosed phased prices and eligible OpenEnded contracts can pass. Copy explains known price phases and possible OpenEnded changes; GeneralElectricity means one rate across clock times, not an unchanged annual price. Do not infer a guarantee from `exact` or weaken the retained SQL constraint.
- **`ConsumptionEffect` (kulutusvaikutus / `kulutusvaikutus`)**: contracts with a fixed base energy price plus a mandatory consumption-profile adjustment (the "mini-spot" ± effect). Filter by the **mechanism**, not the enum: `canonical_pricing->consumption_effect->present = true` AND `applies_to = 'base_contract'` (these are the Hybrids; `applies_to = 'optional_fixing'` Spot contracts are excluded because their effect only applies if the customer fixes the price). The effect's numeric ± bounds are often null because sources rarely disclose them — that is expected, so the page ranks by base price + monthly fee and explains the effect rather than quantifying it.
- **Special types** (`Quarterly`, `TimeOfUse`, `Seasonal`): shared query rules live in `laravel/app/Services/ContractListing/ContractListingPipeline.php`. Quarterly phrase rules exist only there and are also reused by statistics classification. Do not add component-local phrase lists
- New types should use whichever approach matches the data: direct field filtering is preferred when possible

## Performance Optimizations

- **Vite build**: CSS/JS bundled and minified (`npm run build`)
- **WebP logos**: Company logos optimized to WebP format via `logos:optimize` command
- **Async fonts**: Google Fonts loaded asynchronously to avoid render-blocking
- **Resource preloading**: Critical CSS/JS preloaded in `<head>`

## Analytics and Observability

- **First-party seller-click analytics**: Signed, typed, rate-limited `contract_order_click` events with data-minimal browser attribution; see `laravel/app/Services/Analytics/AGENTS.md`
- **Google Tag Manager + Plausible**: `layouts/app.blade.php` loads the GTM container from `GTM_CONTAINER_ID` (no ID, no script). Plausible is a tag in that container; the app never calls `window.plausible`. `window.voltikkaTrack()` (`resources/js/analytics-tracking.js`) pushes `{ event: 'voltikka_event', event_name, event_props }` to `dataLayer`, which GTM uses as the trigger. It stays independent from first-party event delivery. See `laravel/app/Services/Analytics/AGENTS.md` ("Google Tag Manager data layer") and `tasks/google-tag-manager/gtm-setup.md`
- **Cookie consent (Google Consent Mode v2)**: with a GTM container, the layout inlines `resources/js/consent-default.js` before the GTM snippet (all four signals granted by default, user decision 2026-12-11; only Hylkää denies), and a hidden-by-default banner (`x-site.consent-banner`) offers Hyväksy / Hylkää with equal weight and hides itself after 20 s for the rest of the session. Google Ads is the only cookie-setting tag (no GA4); Plausible needs no consent. See `laravel/app/Services/Analytics/AGENTS.md` ("Cookie consent")
- **Sentry**: Laravel exception capture, optional Sentry log forwarding, and tracing/profiling configuration are configured in `laravel/bootstrap/app.php`, `laravel/config/sentry.php`, and `laravel/config/logging.php`. Performance spans/profiles are disabled by default to preserve span quota; see `laravel/AGENTS.md` for env variables and verification commands.
- **Scheduled workflow failures**: Central Laravel scheduler lifecycle listeners log non-zero exits, thrown exceptions, and `withoutOverlapping()` skips through `Log::error`, so the production `single,sentry_logs` stack forwards them to Sentry. The safe context contains the task display summary, cron expression, timezone, and relevant exit/runtime or exception-class facts only.

## Navigation Structure

The main navigation uses dropdown menus (desktop) and collapsible sections (mobile):

- **Sähkösopimukset** (dropdown)
  - Vertaa sopimuksia
  - Halvimmat sopimukset
  - Pörssisähkö
  - Määräaikainen
  - Toistaiseksi voimassa
  - Yrityksille
  - Sähköyhtiöt
- **Sähkölaskuri**
- **Aurinkopaneelit**

The header also displays the current spot price via `HeaderSpotPrice` component.

## Documentation Maintenance

`AGENTS.md` files define documentation and context-file CRUD rules for this repository.

### `CLAUDE.md` must mirror `AGENTS.md` (non-negotiable)

`AGENTS.md` is the canonical context file in every directory. `CLAUDE.md` exists only so Claude Code loads the same content.

- **`CLAUDE.md` should normally be a symlink to the sibling `AGENTS.md`** in the same directory (`ln -s AGENTS.md CLAUDE.md`). When it is a symlink, editing either name edits the one underlying file, so they can never drift.
- **When you create a new context file, create `AGENTS.md` and symlink `CLAUDE.md` to it.** Do not author two real files.
- **If a directory has `CLAUDE.md` and `AGENTS.md` as two real files (the symlink is missing), they MUST be kept byte-identical.** Whenever you edit one, apply the exact same edit to the other in the same change. Never commit a change that touches only one of the pair.
- **Treat `AGENTS.md` as the source of truth.** If the two real files have already drifted, reconcile onto `AGENTS.md` (it is canonical), then restore the symlink or re-sync `CLAUDE.md` from it.
- This applies to every `CLAUDE.md`/`AGENTS.md` pair in the repo (root and every subtree), not just this one.

### Principles for context files
- Context files are **shortcuts and pointers** for coding agents.
- They should help agents find the right code and concepts **without broad codebase searching first**.
- They are **not substitutes for reading code**.
- They may document important classes, files, and methods with short purpose descriptions to speed up navigation.
- They should document **important decisions**, **constraints**, and **reasons** behind the implementation.
- If there is logic that future sessions **must not change casually**, it **must** be documented in the nearest relevant context file together with the reason.

### Where documentation should live
- Document functionality and decisions **near the code that implements them**.
- Keep root `AGENTS.md` high-level, architectural, and cross-cutting.
- Keep local `AGENTS.md` files scoped to their subtree and rich in implementation detail.
- Prefer several small, local context files over one oversized root-only document.

### CRUD rules for `AGENTS.md` files
After any meaningful domain, data model, import, routing, SEO, matching, or behavioral change:
- update this root `AGENTS.md` if the change affects project-level behavior or architecture
- update the closest existing `AGENTS.md` with implementation details
- if no nearby context file exists, create a new `AGENTS.md` in the nearest sensible directory
- add pointers from broader context files to the more specific one when useful
- keep outdated context files synchronized; if a local file becomes misleading, fix it as part of the same change

### Rule for adding new `AGENTS.md` files
When working in an area that has non-trivial domain logic, import behavior, matching rules, SEO behavior, data model semantics, or other implementation-specific decisions:
- create an `AGENTS.md` in the nearest sensible directory if one does not already exist
- keep it scoped to that subtree
- use parent/root `AGENTS.md` files for broader context and link downward to more specific files
- document notable classes/files and what they are for, as navigation shortcuts
- document important decisions and the reasons behind them
- organize code and context files by **logical feature or domain grouping**, not necessarily one subfolder per service/class
