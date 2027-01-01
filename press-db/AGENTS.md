# press-db

Journalist database for Voltikka PR (VOL-51): discovers Finnish electricity-price news, extracts
bylines, and keeps journalists, their articles, quoted sources and professional contacts. Python
3.13 + uv, SQLite. Its own SQLite file, never the site MySQL database, on purpose: it holds
personal data that must not enter the site database, its local production snapshot
(`scripts/sync-production-database.sh`) or the public pages. README.md has setup, jobs and commands.

## Production (since 2026-12-05)

- Runs in the Temporal worker role (`orchestration/`, Schedule group `press-db`, Helsinki time) as
  `python -m press_db.cli` steps (command kind `press-db`). The image installs the package as a
  path dependency of `orchestration/` and copies `config/` to `/opt/press-db/config`. Two Schedules
  collect and process (VOL-125; the code has them, production gets them with the release below):
  - `press-db-news`, daily 09:30, weekends included: `discover`, then `enrich` (`always`, so it also
    reads earlier articles after a failed discovery). News is in the archive after this run.
  - `press-db-weekly`, Monday 13:00: `match`, `freshness`, `contacts`, then `outreach plan
    --pitches`. It fetches and classifies no article. `freshness` and `contacts` run after a failed
    `match`, and the pitches after a failed `freshness` or `contacts`, as before VOL-125. Only a failed `match`
    **of the same run** skips the pitches (`Step.requires`; plan VOL-125: incomplete matching opens no new
    pitches). It looks at no stored run.
  - Monday's daily run can still be at work at 13:00. That is safe: `match` has a cutoff, and every
    writer waits for SQLite's lock (60 s). A transaction that reads before it writes must start with
    `BEGIN IMMEDIATE`; a plain `BEGIN` fails at once when the other run commits in between
    (`scoring.run` did until VOL-125).
- The database is `/app/storage/app/press-db/press.db` on the shared `voltikka-storage` volume
  (`PRESS_DB_DATABASE`, set in the Dockerfile). Only the worker writes it. The web role reads it
  through the Laravel connection `press` for the read-only Filament pages "Toimittajat" and "Uutiset"
  (`laravel/app/Filament/AGENTS.md`). Laravel never migrates it; `connect()` here does.
- Backup: spatie/laravel-backup dumps it with the nightly database backup when the file exists
  (`laravel/config/backup.php`); the server's restic backup covers only MySQL, not the volume.
- **Not a staged import** (agent decision 2026-12-05, Greptile PR #60): the repo rule "fetch to a
  payload file, then store" protects Laravel imports whose one store transaction can fail after a
  paid fetch. press-db stores every search result, discovery and article as soon as it arrives,
  skips finished month windows (`search_log`) and re-runs idempotently, so a failure loses at
  most the item in flight; a payload file would also have to hold full article text, which is
  not stored on purpose.
- **Exit status:** a job whose work all failed ends `failed`, and `budget_stopped` also exits
  non-zero, so the Temporal step reports one Sentry Issue.
- Secrets on the worker role only: `DATAFORSEO_LOGIN`, `DATAFORSEO_PASSWORD`, `FIRECRAWL_API_KEY`,
  `BOUNCER_API_KEY` (GCP secrets `voltikka-dataforseo-*`, `voltikka-firecrawl-api-key`,
  `voltikka-bouncer-api-key`); `OPENROUTER_API_KEY` is the site's. No Decodo in production: the
  fetcher skips it without credentials.
- **Outreach schedules (VOL-58, group `press-db`):** `press-db-weekly` ends with `outreach plan
  --pitches` (skipped when that run's `match` failed, see above); `outreach-mail` 09:00/13:00/17:00 runs one step, `outreach mail`: sync,
  then send in **one process on one worker** (VOL-58 review M10; `cli.job_outreach_mail`). Sync
  takes `approved` off when a reply arrived, so a sync that does not end ok sends nothing and the
  command exits non-zero; the step is not interruptible, so a deploy drain lets it finish its claims;
  `outreach-reviews` 08:30 on days 1–10 (`outreach plan --reviews`); `outreach-tally` 10:00 on
  days 1–10 (a month waits until a sync, an article discovery, a clean article fetch and then a
  `match` ran after it: review M9, V5, VOL-125; on day 10 it posts anyway with an `Incomplete:` line). Mail goes
  out only for a task Seppo labelled `approved`.
- **Release procedure for the press-db group (review M12).** This is the one procedure; the README points
  here. `press-db` is a Temporal-only group: it never ran in `laravel/routes/console.php`, so it is
  **not** a `TEMPORAL_SCHEDULE_GROUPS` group and the web role needs no change or deploy for it (the
  generic group cut-over in `orchestration/AGENTS.md` does not apply).
  1. Deploy the worker role with the new image (`scripts/deploy-image.sh --role worker <TAG>`; a
     production deploy: the user's approval; not 04:00–09:00 Helsinki).
  2. When the release changes a press-db schedule, print the plan **inside the worker container of that
     image** (the virtual environment is not on PATH, and a plain `python` has neither the package nor the
     production settings):
     `kamal app exec --roles worker --reuse '/opt/orchestration/.venv/bin/python -m voltikka_orchestration.schedules --group press-db'`.
     Every line must show namespace `voltikka-prod-vps.lw6f1` and the task queue that the running
     schedules use.
  3. Run the same command with `--apply` (a production schedule change: the user's approval). An apply
     replaces whole schedules, so it also resumes a paused one.
  4. Neither command prints the steps. Read them in the Temporal UI or with
     `temporal schedule describe --schedule-id <id>`.
  - Rollback: pause the group's schedules (`temporal schedule toggle --pause --schedule-id <id>` for
    `press-db-news`, `press-db-weekly`, `outreach-mail`, `outreach-reviews`, `outreach-tally`) or delete them
    (`temporal schedule delete --schedule-id <id>`), then deploy the earlier worker image if needed.
    `schedules.py` has no delete; an apply from the earlier image recreates the earlier schedules.
- **Release of the news archive (VOL-125, migration 008): worker, migration and schedules in one window.**
  The steps above, with these additions. Ask for the approval of the worker deploy **together with
  migration 008 and the outlet sync** (step 3 says what they write), because any press-db command on the
  new image, also an outreach job, runs them. The schedule apply has its own approval.
  `check-release-migrations.sh` does not read press-db migrations (`scripts/AGENTS.md`).
  1. **Choose Tuesday to Sunday, after that day's 09:30 run has ended (before the first release: after
     09:30) and not around an outreach job** (09:00, 13:00, 17:00; on days 1–10 also 08:30 and 10:00). The
     same holds for a rollback. Not on Monday: the earlier image reads the news at 13:00 and this one at
     09:30, so a change between the two skips that day's ingestion, or on a rollback pays for it twice.
  2. **Check that no `press-db-weekly` workflow is open** (running or retrying; Temporal UI, or
     `temporal workflow list`). An open workflow keeps the steps it started with: on the new image it
     would run `enrich` without `match` and still plan that week's pitches. Wait until it has ended.
     Then deploy the worker role.
  3. Right after the deploy, before anything else uses the database:
     `kamal app exec --roles worker --reuse '/opt/orchestration/.venv/bin/python -m press_db.cli init'`.
     `init` reads no news, calls no service and writes no `runs` row. It applies the pending migrations (008
     adds `articles.in_archive`, sets it for the stored price stories and creates `pending_bylines`) and then
     syncs the outlets, as every command except `news` does: it upserts every outlet of
     `config/outlets.yaml` and folds a host row that became a seed outlet into it, which can merge two
     rows of one journalist. Check schema version 8 in the same container (read only):
     `sqlite3 -readonly /app/storage/app/press-db/press.db 'SELECT MAX(version) FROM schema_version;'`
  4. Print, check and apply `--group press-db`, then read the steps of **both** schedules:
     `press-db-news` has `discover`, `enrich`; `press-db-weekly` has `match`, `freshness`, `contacts`,
     `outreach plan --pitches`. Until the apply, the old weekly schedule would call `enrich` without
     `match`: the authors then wait for the next Monday and that run's scores and pitches miss them. The
     other order is worse, because the old image has no `match`.
  5. **When the handoff stops half-way, or a trigger passes while the schedules are paused:** run the apply
     again before the next trigger, or pause both schedules. Neither an apply nor a resume is a backfill
     of a missed trigger. Read the workflow history of both schedules and the `runs` rows for that day, then run only the
     missing steps, in the order `discover`, `enrich`, `match`, `freshness`, `contacts`,
     `outreach plan --pitches`, each as `… -m press_db.cli <step>` in the worker container and with the user's
     approval. Never repeat a paid run (`discover`, `enrich`, `contacts`) that has finished.
  6. Count the syndication chains that were stored before (read only; the grouping keeps new groups flat
     but does not repair them). Report the number; a repair needs its own approval:
     `SELECT COUNT(*) FROM articles c JOIN articles p ON p.id = c.syndication_of WHERE p.syndication_of IS NOT NULL;`
  7. Check after the first 09:30 run: `news` for that day prints stories, and the `runs` rows `discover` and
     `fetch_and_enrich` are `ok` with counts and cost (`by_class`) far below the caps in `budgets` (README
     "Measured cost" has the estimate and the half-of-cap volumes). `report` shows the same, but it syncs the
     outlets first, so it is not read-only. After the first Monday: `match` is `ok` and `pending_bylines`
     holds only later articles.
  - **Rollback, in a window as in step 1 and in the other order:** (1) pause `press-db-news` and
    `press-db-weekly` and let a running job end; (2) run `match` on the new image until it ends ok (local,
    no cost), so that `pending_bylines` is empty; (3) deploy the earlier worker image; (4) in **its** worker
    container, print, check and apply `--group press-db` with the command above, which restores the old
    weekly job, and delete `press-db-news`, which that apply does not know. If it stops half-way: step 5.
  - **Rows left in `pending_bylines` during a rollback:** the earlier image runs on schema 8 but does
    not know the table. Their articles have no author link or stored byline, so they miss the
    scores, pitches and stories, and **`delete-journalist` and `suppress --name` of the earlier image
    do not clean them**. That is why step 2 comes first. What is left is linked by the first
    `match` after a new release, which checks the suppressions. Price stories that the earlier image
    stores meanwhile get `in_archive = 0`, and migration 008 does not run again; `news` shows them after
    the new release all the same, because it also accepts `is_relevant = 1`.
- **Outreach secrets and env (worker role only, never web):** see "Outreach mailbox" below. Any
  empty variable makes every `outreach` command skip (D3). Setup steps: README "Outreach setup".
- **Email verification (VOL-55, `contacts.verify_emails`):** Bouncer result valid → `verified`,
  invalid → contact removed and kept out for `recheck_days` (`email_checks`), unknown/accept-all →
  unchanged. Suppressed addresses are never sent to Bouncer. Domains with at least
  `skip_domain_after_unknown` Bouncer checks, all unknown, are skipped except one probe per
  domain per recheck window (user decision 2026-12-06: checks that cannot decide are not worth
  credits). `contacts._DomainGate` counts this run's results too, so a new accept-all domain
  stops after the threshold within its first run. A recent valid result (a check or
  `mark-email --delivered`) verifies a contact added later without a new check. `contacts.origin`
  keeps how an address was obtained apart from `status`: stale-address cleanup goes by origin, so
  a verified generated address still leaves when the pattern or a page gives a different one.
  `email_check_owners` keeps every journalist an address belonged to (a desk address can be
  shared) after the contact is removed, and merges move it to the kept journalist. A GDPR delete
  suppresses the person's owned addresses and removes a check only when no other journalist owns
  it; an unowned check goes when it is the person's own address or their outlet's pattern
  address. `record_check` writes the check and the contact change in one savepoint, and each
  Bouncer charge is flushed to `api_calls` before the check is stored.
  Tests blank every paid key in the `settings` fixture: a test must never spend credits (it did
  once: 4 Bouncer credits, 2026-12-06).

## Outreach mailbox (VOL-58, set up 2026-12-06)

Canonical copy of the mailbox's operating facts (user requirement 2026-12-06; Task Buddy memory
`memory/outreach-mailbox.md` in Space voltikka mirrors it). Names only, never values.

- **Mailbox:** `seppo.puusa@voltikka.fi`, a Google Workspace user (not an admin), display name
  "Seppo Puusa | Voltikka" (`outreach.sender_name` in `config/settings.yaml`).
- **Secrets** (GCP project `breezily-infra`) → worker env, fetched with the others by
  `kamal secrets fetch` in `.kamal/secrets`:
  - `voltikka-outreach-gmail-client-id` → `OUTREACH_GMAIL_CLIENT_ID`
  - `voltikka-outreach-gmail-client-secret` → `OUTREACH_GMAIL_CLIENT_SECRET`
  - `voltikka-outreach-gmail-refresh-token` → `OUTREACH_GMAIL_REFRESH_TOKEN`
  - `voltikka-taskbuddy-token` → `TASKBUDDY_TOKEN`: the token of the Task Buddy runner
    `voltikka-outreach-worker` (kind vps, Space voltikka only, read+write, not admin; user
    decision 2026-12-06)
  - `voltikka-outreach-mailbox-password`: for signing in by hand only; not readable by
    `vps-deploy` and not in any env.
  Plain worker env in `config/deploy.yml`: `OUTREACH_SENDER` (the mailbox), `OUTREACH_OWNER`
  (`seppo-puusa`, who approves) and `TASKBUDDY_URL` (`https://tasks.breezily.net`; RPC
  `POST /api/ops/<op>` with a Bearer token).
- **OAuth client** "outreach-worker": Desktop type, consent screen Internal, GCP project
  `voltikka`, scope `gmail.modify`; token endpoint `https://oauth2.googleapis.com/token` with
  `grant_type=refresh_token`. It exists only in the Cloud console (gcloud cannot create it). When
  minting a new refresh token, set `authorization_prompt_message=""` so the prompt line does not
  end up in the secret.
- **Browser access for manual checks:** the T3 Code preview profile `Voltikka` (`preview_open` with
  profileId "Voltikka"). It cannot open admin.google.com.
- **DMARC** `p=none`, aggregate reports to this mailbox on purpose (agents may read them).
  `outreach sync` skips them before any matching: never journalist mail, never a reply, opt-out or
  bounce, left in Gmail (`outreach_sync._is_dmarc_report`). A report is the RFC 7489 subject
  (`Report domain: … Submitter: … Report-ID: …`), or a sender whose local part contains `dmarc`
  AND a zip, gzip, x-gzip or XML attachment (`mail.Message.attachment_types`). The sender alone is
  not enough (VOL-58 V8): `dmarconi@…` is a person.
- **Mail authentication test 2026-12-06:** SPF, DKIM (`d=voltikka.fi`) and DMARC pass.

## Files

- `src/press_db/cli.py`: commands and job wrappers (`_job` creates the `runs` row and ledger).
- `ledger.py`: run records, `api_calls` log, monthly budget caps. Workers record into a buffer;
  only the main thread writes SQLite.
- `discover.py`: Google News (DataForSEO; the topic's `queries`, and `broad_queries` in the daily
  window only), organic `site:` backfill, RSS/news sitemaps, archive
  sitemaps, keyword + LLM headline screening, Google-link resolution (`promote`).
- `net.py`: robots.txt-aware fetching (direct → Firecrawl → Decodo), per-host politeness, Google
  `goto` redirect resolution including the JavaScript interstitial's `redirectUrl`.
- `extract.py` + `bylines.py`: JSON-LD → meta → byline element; byline splitting, agency
  detection, name validation.
- `enrich.py`: the one LLM call per article (both classifications) and its validation (`clean`).
- `pipeline.py`: `fetch_and_enrich`, canonical-URL merging, `reclassify`. It links no journalist and
  no syndicated copy since VOL-125.
- `evidence.py`: the private queue of byline readings (`pending_bylines`, migration 008) between `enrich`
  and `match`, and the removal of a person from it.
- `match.py`: `press-db match` (job `match`, `cli.job_match`): `match_reading` links the authors of one
  waiting reading, `link_syndication` groups copies.
- `news.py`: `press-db news`, the read-only archive output ("News archive output" below).
- `people.py`: journalist resolution, manual merge, GDPR delete (`delete`) and its external clean-up
  (`erasure_cleanup`, CLI `erasure-cleanup`; table `erasure_leftovers`, migration 007).
- `contacts.py`, `scoring.py` (freshness), `export.py`, `report.py`.
- Journalist outreach (VOL-58; plan and cross-slice contracts in Task Buddy `tasks/VOL-58/`):
  `mail.py` (Gmail REST client for the outreach mailbox: OAuth refresh token, `send`, `list_ids`,
  `get` → `Message`, `find_by_rfc_message_id`, `trash_thread`; `compose` builds the MIME;
  `_walk` decodes text parts as UTF-8 first, because Gmail's format=full serves them converted to
  UTF-8 while keeping the original charset header (verified on 2026-12-18 on an Outlook reply
  declaring Windows-1252), so decoding by the header garbled such replies; the fake Gmail in
  `tests/fakes.py` converts the same way),
  `taskbuddy.py` (Task Buddy RPC client, `find_by_marker`, draft documents), migration
  `007_outreach.sql` (`outreach_threads`, `outreach_messages`, `articles.links_voltikka`).
  `tests/fakes.py` holds HTTP fakes of both services (fixtures in `tests/conftest.py`).
  `outreach.py`: `missing_config`, the first-message rules (`first_message_block`, `engagement`)
  and `outreach plan` (`plan`, `dossier`); CLI `outreach plan --reviews|--pitches` (jobs
  `outreach_plan_reviews`, `outreach_plan_pitches`). `outreach_mail.py`: `outreach send`
  (`send`, `parse_draft`; job `outreach_send`). `outreach_sync.py`: `outreach sync` (`sync`,
  `own_text`, `opt_out_word`; job `outreach_sync`), reusing `outreach_mail._Run`'s helpers.
  `outreach mail` (`cli.job_outreach_mail`) runs both jobs in turn, the send only after an ok sync;
  `sync` and `send` stay separate commands for manual use.
  `outreach_tally.py`: `outreach tally` (`tally`, `due_months`, `month_tally`, `stories`; job
  `outreach_tally`). Migration 007 also adds `articles.links_voltikka` and
  `articles.voltikka_alias_match` (written by `pipeline.apply`; `extract.links_to`,
  `enrich.clean`).
- `config/`: settings, topic, outlets (research notes per outlet in `docs/outlets.md`).

## News archive output (VOL-125)

`press-db news --since <UTC> --until <UTC>` (`news.py`) is the only interface to the news archive for
other internal workflows. README "News archive output" has the contract for consumers. The one
exception is the private Filament page "Uutiset": it reads the same rows directly through Laravel's
read-only `press` connection (`laravel/app/Filament/AGENTS.md`), so a change to the row selection or
the topic codes must update it too. Other workflows keep using `news`.

- **Trusted worker only.** Consumers get its stdout, never the database file or a credential: anyone
  with the SQLite file can read the private tables.
- **Read only.** `cli.main` runs it before `connect()`, so no migration, outlet sync, ledger run, paid
  key or network call is involved. It opens the file with `mode=ro`. Keep it above `connect()`.
- **Fixed fields.** `FIELDS` and the explicit column list are the privacy boundary: no author, contact,
  byline evidence or outreach field. A new field is a product decision.
- **Rows:** `status = 'enriched'`, `in_archive = 1 OR is_relevant = 1`, `anonymised = 0`. The second flag
  covers the price stories that an image from before migration 008 stored during a rollback. There is no
  content-type filter.
- **WAL:** it reads committed rows while another process writes. SQLite needs the `-shm` file, also for
  a reader: with no other connection open it creates empty `press.db-wal` and `press.db-shm` files and
  can leave them there. In a directory it cannot write to, it works only while they already exist;
  otherwise it fails ("attempt to write a readonly database"). Do not use `immutable=1` to avoid this:
  it ignores the WAL and is unsafe while the worker writes.

## Decisions and constraints (do not change casually)

- **robots.txt is obeyed** for the honest user agent `VoltikkaPressBot`, except for outlets with
  `obey_robots: false` (the four Alma business titles; user decision 2026-12-05, VOL-51 option B).
  `ai_restricted` outlets, Alma included, send only page-head metadata to the LLM. Paywalls are
  never worked around. Any further loosening is the user's legal decision. A robots.txt behind a
  bot challenge (401/403, Cloudflare on verkkouutiset.fi) is read through Firecrawl and obeyed;
  only when that fails too is the site treated as closed.
- **robots.txt errors:** a 5xx answer, a network error or an unsafe redirect while reading it means
  complete disallow for that origin for the run (RFC 9309), raised as `RobotsUnavailable`: a feed
  counts as failed and an article is retried later (it counts toward `max_attempts`). An explicit
  Disallow is `RobotsDisallowed`: the feed is skipped and the article is stored head-only. Other
  4xx means no robots.txt. For direct and Decodo fetches `Net._get` follows redirects itself and
  checks robots.txt before each hop, so a disallowed URL is never requested. Firecrawl follows
  redirects on its own servers: `fetch_page` can only check the final URL it reports and drop the
  page after the (paid) request.
- **No internal addresses:** every request and redirect hop goes through `net._refuse_internal`,
  which refuses loopback, private, link-local, reserved and multicast destinations. The worker
  shares a Docker network with MySQL and Redis; do not remove the hook.
- **Job failure rule:** the ledger counts success and failure per kind of work (`google_search`,
  `google_broad_search`, `feed`, `google_link`, `article`); a kind with work and no success makes the job
  `failed`. Broad searches are a kind of their own, so that they cannot hide that every price search
  failed. When only the broad searches failed, the run is `failed` all the same (Sentry Issue), but its counts
  get `price_news_complete` (`discover.PRICE_NEWS_COMPLETE`), and the outreach tally accepts it as a
  discovery. Like an `ok` run, it can hold single failed price searches or feeds. `match` is stricter: it
  calls `Ledger.fail` after any failed step. The
  CLI exits non-zero for `failed` and `budget_stopped`, which Temporal reports to Sentry.
- **Google-link retries:** a failed resolution is retried in every run for 9 days
  (`RESOLVE_RETRY_DAYS`). The tries go straight to Google and cost nothing. The
  promote dedupe key includes the publisher Google names (`outlet_hint`, migration
  004), so identical wire copies of two outlets stay separate.
- **Exports agree:** press-db's CSV and the Filament page use the same 365-day window capped at
  now, the newest copy of a syndicated story (lower article id on a date tie), suppressed
  emails and name hashes, and a leading `'` on text cells that start with = + - @.
- **Config `extends`:** relative paths resolve against the file that declares them.
- **No full article text is stored**; it lives in memory for one article.
- **Every LLM-returned name, title, organisation and competitor must appear in the text the model
  saw** (`enrich.clean`). Competitor mentions come from alias matching only.
- **DataForSEO Google News needs `language_code: en` for Finnish queries**: `fi` returns 40102
  (DataForSEO parser bug, 2026-12-05). The News endpoint rejects `site:` (40507), so per-outlet
  backfill uses the organic endpoint, which accepts `fi` and date windows (`tbs=cdr:1,...`).
- **Google result URLs are `google.com/goto` redirects.** Some answer with a JavaScript page whose
  `var redirectUrl='...'` must be followed. One article found by several queries has the same title,
  snippet and date; only one of those links is resolved.
- **Two classifications, one call (VOL-125, `enrich.clean`).** `is_relevant` stays the price, contract
  and bill decision, from the topic's `description`; do not widen that text, because journalists,
  scoring, pitches and the tally read the flag. `in_archive` comes from `archive_description`, which
  also is the topic of the headline check (`discover.SCREEN_SYSTEM`), so it must keep covering
  everything in `description`. A price story is always in the archive. Rules:
  - Both must be JSON booleans. Anything else raises and the article takes the normal failed/`attempts`
    path; a string such as "false" must never count as an answer. The error names the key and the JSON
    type, never the value: `articles.fetch_error` and `runs.errors` keep it, and no redaction reaches
    model output there. There is no second request within
    the run: the model runs at temperature 0, and the next run asks again.
  - An archive-only article keeps its angles but stores no quoted sources or byline.
  - `broad_queries` run only in the daily window: the coverage grows forward, and a backfill stays a
    price backfill (its archive sitemaps do use the wider keywords).
  - A strong keyword skips the headline check and costs an article call. Keep strong patterns specific
    (Olkiluoto and Loviisa only with a plant word) and put ambiguous stems in weak;
    `tests/test_classify.py` has the counter-examples.
  - Ledger counts: `relevant`, `archive_only`, `unrelated` (`not_relevant` = the last two) with
    `cost_<class>`, and `cost_failed` for articles without a classification; `google_narrow_*` and
    `google_broad_*` for calls, new items and cost (an item two queries find counts for both). Costs
    use `Ledger.thread_spent()` differences, because `spent_run` mixes the worker threads.
- **Pending byline evidence (VOL-125, `evidence.py`, `match.py`; agent decision D10).** An article is
  usable news as soon as `enrich` commits it; its authors are linked later by the weekly `press-db match`.
  `pending_bylines` is a **queue with one row per reading** (one enrichment of a price story): the page's
  `people` (`{name, url}`), its `byline_raw`, and `observed_at` (its publication time, else the time it was
  read). `apply` writes it in the article's transaction. **Readings are never merged, and nothing is cut
  out of a raw byline.** One merged row per article lost what each page had said (whose URL, which date,
  who was read first), and cutting names out of free text left parts of them behind. Rules:
  - Only a price story (`is_relevant = 1`, `content_type = 'article'`) has readings. While one waits,
    `articles.byline_raw` is not final. An article whose readings name nobody waits for nobody: it gets
    the newest raw byline at once (`evidence._settle`, at capture and after a removal). A reading that
    names nobody is queued only behind others. An archive-only article (`in_archive = 1`,
    `is_relevant = 0`) stores no byline. `agency_bylines` and `author_source` are not personal and are
    always written at ingestion.
  - All readings of an article go when it is no longer a price story: in `apply`, in `reclassify` (pages
    that are not articles) and in `match`, which checks again. A folded duplicate row takes its readings
    with it (cascade).
  - **Removing a person** (`Reading.without`): a reading that names a suppressed or erased person, as a
    parsed author or anywhere in its raw byline (a photographer), loses the person, its **whole** raw
    byline and **all** its author URLs (lead decision 2027-01-01: one link can hold two names, and a URL can
    spell a name in many ways). Co-authors keep their link to the article, without both. Other readings and
    links that exist already are not touched. This runs in `evidence.add`, also for a reading without a
    parsed author, in `match`, in `suppress --name` (`people.suppress_name`) and in `people.delete`.
  - Of a suppressed name only the hash is stored. Parsed people compare by hash. In a raw byline every run of
    words is hashed, as it is written and joined with single spaces, in the text as it is and in
    `bylines.parts` (the parser's own split and e-mail removal, because an address can stand inside a name).
    In the local part of an e-mail address dots count as spaces and hyphens stay (`anna-liisa.virtanen@`).
    An entry that is exactly `Virtanen, Anna` between two separators other than a comma is compared the
    other way round (`bylines.surname_first`); the parser itself finds nobody in it, as before.
    `suppress --name` and `people.delete` know the name, so they also compare it folded. A misspelled name
    is not found by either. A parsed person is compared as a whole: `Liisa Virtanen Yle` (an outlet label
    that the parser left on the name) is another person than `Liisa Virtanen`, as in the identity rule. Do
    not add substring matching or more guessed spellings here (lead decision 2027-01-01).
  - `apply` takes `BEGIN IMMEDIATE` before it reads the suppressions, so a name suppressed during an enrich
    run is either seen there or removed from the stored row.
  - `people.delete` also anonymises waiting articles that `match` would link to the person
    (`people.resolve`, the one identity rule), as it does linked ones. With `--no-suppress` (a
    misparsed name) only the person's own articles lose the name; otherwise every waiting reading does.
  - `people.merge` first links the articles that wait for the journalist it removes (`evidence.take`), and
    only that person; colleagues keep waiting. Without it the match would make the person a new journalist.
  - `report` counts a waiting person as an author. `spot-check` writes `(waits for match)` instead of
    the name.
- **`match` run contract (VOL-125):** the queue and one cutoff (`enriched_at`, for the grouping) are
  taken together at the start, under the write lock. Readings stored later wait for the next run. A listed
  reading keeps its place also when its article is read again meanwhile; else a namesake could overtake it
  (CodeRabbit, PR #85). `pending_bylines.id` is AUTOINCREMENT, so that no new reading gets a listed id. The
  readings are replayed in `id` order
  over all articles, each as the immediate linking before VOL-125 did (`people.link_authors` with that
  page's names, URLs, raw byline and time): the first link of an author to an article keeps its byline and
  URL, the last reading gives `articles.byline_raw`, and the first reading of a new name decides which namesake
  is `active` and which is `possible_move`. `test_the_weekly_match_links_exactly_what_immediate_linking_did`
  compares the two rules. Each reading is one `BEGIN IMMEDIATE` transaction, then the grouping has its
  own, always, so links missing after a crash are made up without any waiting row. A failure rolls back
  only its own reading and holds back the later readings of the same article; the others go on (so another
  outlet's namesake can become the active one, as when storing an article failed before VOL-125), and the
  run ends `failed`: `runs` status `ok` means that every reading up to the start is matched and
  every article that was not read again meanwhile is grouped. The
  outlet is the article's at matching time. The ledger counts readings (`matched`) and their linked authors
  (`authors_linked`).
- **Syndication groups stay flat (VOL-125, `match.link_syndication`).** A copy points to a lower
  article id, and an article can be matched weeks after newer copies were grouped. When a group's
  canonical article itself gets a canonical article, its copies move there too; a chain 8 → 7 → 5
  would count one story twice, because every reader uses `COALESCE(syndication_of, id)`. Waiting
  articles are left out (their authors are unknown, so they would look like articles without a
  byline), as are archive-only and post-cutoff ones, and articles whose stored publication date does not
  exist (2027-02-30; `discover._date` refuses such a date since VOL-125). Existing links are never
  cleared. Groups that are flat stay flat; chains stored before VOL-125 are **not** repaired (the release
  steps above have a query that counts them).
- **Same name at an unrelated outlet is never merged automatically** (`possible_move` + review).
  Same owner group (`group` in outlets.yaml) is treated as syndication of the same person.
- **`pipeline.reclassify` never hard-deletes a journalist with an outreach conversation** (VOL-58
  review M1): SQLite reuses the highest INTEGER PRIMARY KEY, so a deleted newest journalist's id
  would go to the next new journalist, who would inherit the conversation and its send history.
  Such a row stays: status `invalid_name` (the name fails `is_person_name`; its author links are
  removed, as the delete's cascade did) or `orphan` (no article left). Both are non-active, so
  `outreach.first_message_block` blocks them and `plan` closes their untasked rows `blocked`;
  `scoring.run` keeps `invalid_name` and turns an `orphan` back into `active`/`inactive_at_outlet`
  once it has relevant stories again. Rows without outreach are still deleted. GDPR erasure stays
  `people.delete`. (Filament shows these two statuses by their raw value.)
- **Deletion suppresses by default**: emails to `suppression_list`, name hash to `suppressed_names`,
  so a deleted person is not re-created from new bylines.
- **Deletion contract for outreach (VOL-58 D21/D22, `people.delete`, `people.erasure_cleanup`):**
  `people.delete` is one SQLite transaction (`BEGIN IMMEDIATE`) and needs no outreach client. In
  it, first, the refusal check (D22, below); then every address the person had (contacts,
  `email_check_owners`, their conversations' `recipient_email`) goes to `suppression_list` and the
  name hash to `suppressed_names`; the external clean-up is recorded in `erasure_leftovers` (kinds
  `task`, `marker`, `gmail_thread`, `address`: each stored task key; the marker of a conversation
  whose task key was never stored, which finds a task whose create answer was lost; every Gmail
  thread id of the thread and message rows; the addresses for the Gmail sweep, only when the
  erasure suppresses (`--no-suppress` records none) and except one another journalist also has, a
  shared desk address, whose threads belong to other people); then the rows are anonymised:
  threads lose journalist_id, recipient_email, tb_task_key, gmail_thread_id and marker (kind,
  batch_key, outlet_id, dates and close_reason stay; an open one closes `deleted`), messages lose
  rfc_message_id, gmail_message_id, gmail_thread_id and angle and their `handoff_pending` flag
  (`sending` becomes `uncertain`). The tally keeps counting them. The writers still check the
  suppression list right before each external step (D21): `outreach plan` reserves a row only for
  an active journalist who still has that address and is not suppressed (one `INSERT … SELECT …
  WHERE EXISTS … AND NOT EXISTS`) and checks again right before `tasks.create` (`may_create`; else
  the row closes `blocked`); `outreach send` claims only an open conversation with a journalist and
  an unsuppressed recipient (ledger `skipped: closed or suppressed before the claim`); `outreach
  sync` checks recipient and sender right before a reply handoff (ledger `ignored: suppressed
  address`). These checks cover a `suppress` or opt-out committed mid-run; an erasure cannot
  commit mid-run at all (D22).
- **Erasure and concurrency (D21/D22):** in-flight races between an erasure and an outreach run are
  excluded, not compensated. Inside its `BEGIN IMMEDIATE`, `people.delete` refuses
  (`people.OutreachRunning`; `delete-journalist` prints "refused, nothing changed" and exits 2) when
  any `runs` row of an outreach job (`job` starting `outreach_`) is `running`, and while the person
  has a send in `sending` or `uncertain` (CodeRabbit round 3: Gmail may hold it, it has no stored
  Gmail thread, and the erasure clears its Message-ID, so nothing could find it afterwards; the
  message names both reasons and the Message-ID). A run inserts its
  `running` row (`Ledger.__init__`, one autocommit INSERT) under the same SQLite write lock, so a
  run either started before the erasure's lock (the erasure sees it and refuses) or waits for the
  commit and then sees the erasure. So no plan, send or sync step can hold a row the erasure
  changed, and the old compensation (deleting a task created for an erased row, trashing a send
  that Gmail took after the erasure, `message_id` leftovers, guards on `journalist_id IS NOT NULL`)
  is gone. When it refuses for a run: wait for the tick to finish (or pause the `press-db` group's
  schedules `press-db-weekly`, `outreach-mail`, `outreach-reviews` and `outreach-tally`, as in
  "Release procedure for the press-db group" above) and run it again. A run that crashed stays
  `running` for ever; for an unconfirmed send see D24 below. Before any `--force` (it skips both
  checks, so nothing refuses a tick that starts during the erasure), pause the group's schedules as
  in the release procedure above, check that no outreach process runs, then add `--force`; keep the
  schedules paused until the command exits (CodeRabbit round 4). After the erasure, run the
  clean-up again after the next tick (below). **Known limits (D22/D24/D25):**
  - D24 (agent decision with D22): the forced path covers both refusals. Before `--force`, find
    every `sending`/`uncertain` send the refusal names in Gmail Sent (by its Message-ID) and trash
    it by hand: it has no stored Gmail thread, the erasure clears its Message-ID, and the sweep
    skips a desk address another journalist also has. Sync does not trash later mail from such a
    shared address either (`_erased_sender`): handle it in Gmail by hand.
  - Mail from an erased address that Gmail puts in Spam after the erasure is not trashed by sync
    (the inbound list leaves spam out). Gmail deletes spam after 30 days, and the sweep at erasure
    time covers spam that already exists.
  - Task Buddy can finish a create after the client timed out, so the clean-up misses that task:
    a `marker` leftover is searched once and dropped when the search finds nothing, so a later run
    never searches again. Remedy: the clean-up prints each marker whose search found nothing
    (`searched marker <marker> once …` in its summary line); after the next tick, search Task Buddy for that marker,
    rename a task found there to `Outreach: poistettu` (`people.ERASED_TITLE`; Task Buddy keeps a deleted
    task's title, which names the journalist) and only then delete it, as the automatic path does
    (rounds 4 and 6).
  - Erasure and clean-up are single-operator commands: do not run two at once.

  **Mail after the erasure:** `outreach sync` trashes the inbound message (only that message, not
  its Gmail thread, which can hold another journalist's mail: CodeRabbit round 3,
  `Gmail.trash_message`) whose sender is suppressed with an erasure reason (`deleted:…`) and is no
  longer any contact's, check owner's or live conversation's address (ledger `trashed: mail from an
  erased address`); mail from an opt-out address (`opt-out reply …`) is not trashed. The erasure
  upserts its reason, so an address an opt-out suppressed first takes `deleted:…` too.
  **Clean-up (`people.erasure_cleanup`, best effort, idempotent):** `delete-journalist` runs it
  after the commit, prints what failed and exits 1 while anything is left; `press-db
  erasure-cleanup` is the one retry entry point (same exit rule). Nothing runs it automatically.
  task: the title becomes `Outreach: poistettu` (Task Buddy keeps a deleted task's title in its
  never-pruned event log; COPY-V-001), then the task is deleted; the body is never cleared, so the
  marker still finds a task whose delete failed. marker: the task `find_by_marker` finds, the same
  way; one whose search found nothing is printed in the summary (see the known limits). gmail_thread: trash. address: `Gmail.list_thread_ids("-in:trash (from:<a> OR to:<a>)",
  include_spam_trash=True)` (Gmail's `includeSpamTrash=true` brings spam in, `-in:trash` keeps the
  trash out; every page) and each thread is trashed; the outreach sender's own address and anything
  that is not a plain address are never searched. A row is deleted (matching id, kind and value,
  so a row a concurrent clean-up replaced stays) only when its work is done (`NotFound` counts as
  done) and stays on any other error (that service's later rows wait for the next run). An address
  row goes only when a sweep finds nothing left to trash, so an empty sweep is final and a run that
  trashed something keeps it for the next run. **Procedure:** run `delete-journalist` (again after
  a refusal), then run `press-db erasure-cleanup` once more after the next `outreach-mail` tick, and
  again until it exits 0. Without outreach configured the press.db part is done and the leftovers
  wait. Task Buddy's agent session records still hold copies of the dossier and reply comments: no
  op deletes them yet (owed in Task Buddy; /tietosuoja says so).
  `people.merge` moves threads (and their messages) to the kept journalist; a shared batch keeps
  both rows, the moved one with batch_key `<batch_key>#merged-t<its own thread id>` (UNIQUE
  batch_key, journalist_id). The suffix is the conversation's id, never a journalist id: SQLite
  gives a merged-away journalist's id to the next new journalist, whose later merge would repeat
  the key (V9). Dossiers and edition links use `outreach.original_batch` (the key without the
  suffix, V10). The moved row keeps its marker, and `plan` resumes rows by marker, so the merge
  does not change which task belongs to it. **One open conversation per journalist after a merge
  (VOL-58 F1c):** two would block each other ("open conversation"), so the newest (`opened_at`,
  then id) stays open and the others close `merged` with `merge_notice = 'pending'` and
  `merged_into` = the kept conversation's id. Mail (inbound or Seppo's own) that matches a merged
  row goes to the conversation it was merged into, followed through later merges
  (`outreach_sync._live`), and never reopens the merged row (V4). A merge runs
  without Task Buddy (also inside `pipeline` and outlet-fold transactions), so `outreach sync`
  (`notify_merged`) posts one `Merged (<date>): … merged into <kept task key>` comment, takes
  `approved` off, sets the task done (a taskless row is first looked up by its marker) and then
  sets `posted`; a Task Buddy failure leaves it `pending` for the next run.
- **Outreach writes are never repeated blindly** (`apis.request_with_retry`): a Gmail send,
  `tasks.create` or `tasks.comment` is retried only after 429 or a failed connection; a timeout,
  dropped answer or 5xx raises `apis.Uncertain`, and the caller looks the result up (Gmail by
  Message-ID, Task Buddy by the marker line). Reads and idempotent writes retry 429/5xx.
  404 is `apis.NotFound` ("gone"), distinct from a service that is down.
- **Outreach rows have no foreign key to journalists or outlets** (migration 007): a GDPR delete
  anonymises them and keeps kind, dates and outcome for the tally; a cascade would drop them and a
  plain key would block the delete (and outlet folds). `close_reason` values: `replied_closed`,
  `no_reply`, `declined`, `opt_out`, `bounce`, `blocked`, `expired`, `deleted`, `merged`.
- **First-message rules live in one place**, `outreach.first_message_block` (VOL-58): `plan`
  uses it to select, `outreach send` calls it again before a first message goes out (with its own
  thread_id, which is not "another open conversation"). It returns a block reason or None and
  holds only block rules; defer rules (outlet week, daily cap) belong to the sender. A first
  message counts once its row is `sent` or `uncertain`. Engaged = an inbound `reply`/`manual` on
  any thread (not `opt_out`, `auto`, `bounce`) or an authored article with `voltikka_alias_match`
  or `links_voltikka` = 1 (not `mentions_voltikka`: agent decision D13 below). A thread whose journalist row is gone
  (erased) or not `active` (including `invalid_name`/`orphan` from `pipeline.reclassify`) is
  blocked.
- **A batch is selected once** (agent decision D5, VOL-58): the first `outreach plan` run of a batch
  key inserts every selected thread in one transaction (recipient_email, outlet_id and the task
  marker `outreach:<batch_key>:<journalist_id>` pinned in `outreach_threads.marker`, unique);
  the empty-batch check repeats under that transaction's write lock, so a run that another run
  beat to the batch reserves nothing (ledger `batch reserved by another run`, CodeRabbit);
  when the batch has rows, a run only resumes the task step, for the rows whose marker starts with
  `outreach:<batch_key>:` (a merged row under `#merged-t<id>` included). The marker is never
  recomputed: every find and create uses the stored one (VOL-58 review M8). So the cap counts declined tasks and
  a rerun opens none. At most one journalist per outlet per batch, and none at an outlet that
  already had a first message this ISO week: the outlet-week send rule would otherwise defer most
  of a 25-notice batch for weeks. The review gate (days 1..`check_days`, edition 200 without
  redirects) applies only to selection.
- **Tasks are found before they are created**: `tasks.create` runs only after a marker search found
  nothing; a create whose answer was lost (`Uncertain`) is searched again in the same run, and if
  still missing the loop stops and the run fails (ledger `tasks_uncertain`, kind `plan`), even
  after earlier creates of the run succeeded; the row keeps its reservation, its marker and
  `tb_task_key` NULL, and the next run finds or creates the task. A found task with no assignee
  and no draft gets the agent. Task Buddy down stops the loop and fails the job (ledger kind
  `plan`). A row whose journalist is erased or no longer `active` closes `blocked` instead of
  getting a task.
- **Stranded batches are reconciled (VOL-58 review M11, `outreach._reconcile`):** a batch whose run
  stopped after selection is never resumed by its own key (pitches run once a week, reviews only on
  days 1-10), and its taskless open rows would block their journalists ("open conversation") for
  ever. So every `plan` run, before its gate, takes the taskless open rows of earlier batches of
  the same kind: a task found by the stored marker is linked (and gets the agent when it has no
  assignee and no draft); otherwise the row closes `expired` (ledger `reconciled: linked` /
  `reconciled: expired`). A Task Buddy failure ends the reconciliation; the run goes on with its
  own batch but ends failed (ledger kind `plan`, CodeRabbit). Rows with a task keep the D11 expiry
  in `outreach sync`.
- **Pitch candidates by Helsinki days (CodeRabbit, `outreach._candidates`):** `published_at` is
  stored in UTC, so the window compares it with the UTC bounds of the Helsinki days
  `today - pitch.article_days` through today (`outreach._utc`): an article at 00:30 Helsinki on the
  first day counts, one dated after today does not.
- **Outlet folds move conversations (Greptile #7, `outlets._fold_one`):** a conversation's
  `outlet_id` follows its journalist to the outlet the fold picks (the weekly one-per-outlet rule
  reads it); any other row at the dropped outlet (an erased person's) goes to the host's default.
  The send reads `outlet_id` inside its claim transaction, so a fold during a send cannot slip a
  second first message past the limit (round 6).
- **Drafts are root-level `tasks/<KEY>/draft-<N>.md`, N a positive decimal without leading zeros**
  (VOL-58 review M6). `taskbuddy.draft_slot` is the one matcher (send, plan, the fake agent): a
  nested copy (`archive/draft-2.md`) or `draft-02.md` is not a draft.
- **`outreach send` never sends a draft twice** (VOL-58 U6, `outreach_mail.send`). Order of a run:
  (1) `sending` rows of earlier runs are looked up in Gmail by their Message-ID: found → `sent`
  and the task trail is finished; not found → `uncertain`, `approved` off, task waiting on
  Seppo ("check in Gmail whether draft-N was sent"); it counts toward the limits. (2) An approved
  task whose newest slot already has a sent/uncertain row gets only its Task Buddy trail
  finished. (3) `declined` tasks close the conversation (`declined`) and go `done`. (4) Approved
  tasks assigned to `OUTREACH_OWNER`, oldest first. The newest `draft-N.md` is read at send
  time, so Seppo's edits go out. **Live re-check before the claim (review M13,
  `_approval_changed`):** after the block, opt-out-line and defer checks the drafts are read again
  and then, last, the task (label and assignee, CodeRabbit: so a label removed while the drafts
  were read stops the send; on every path, so a removed approval or a reassignment wins over
  "draft edited" and nothing is taken off or posted on a task Seppo took back); when
  `approved` is gone or the assignee is no longer `OUTREACH_OWNER` (handle, `@handle` or
  `user:handle`), nothing is sent, nothing is commented and the task is not touched (ledger
  `skipped: …`); the next run decides again. **The approval is bound to the draft (VOL-58 V1,
  agent decision D18):** when a newer draft slot exists, or the slot's document has another
  revision than the one read for this send, nothing is sent, `approved` is removed (first, so a
  lost comment never leaves an approval on a changed draft) and one comment `Approval removed
  (draft-N): the draft changed after approval; approve again to send.` is posted (idempotent by
  prefix; ledger `approval removed: newer draft` / `draft edited`). Only a new approval sends the
  new text. **Approval check (D16/D18/D20):** approval is the `approved` label plus `OUTREACH_OWNER`
  as assignee, re-read right before the claim. It is not bound to a draft revision beyond the
  revision check above, because Task Buddy gives no label time or actor: a label set before a
  later draft write cannot be told apart from one set after it. The agent therefore removes
  `approved` whenever it writes a draft after an approval (press-outreach skill). This is a known,
  accepted limit. The claim itself refuses a closed or anonymised conversation and a suppressed
  recipient (one `INSERT … SELECT … WHERE EXISTS` open thread with a journalist `AND NOT EXISTS`
  suppression; ledger `skipped: closed or suppressed before the claim`), so an erasure or opt-out
  committed after the read is never raced (V2, D21). The claim also refuses a conversation with a
  reply handoff pending (D23; ledger `waiting: reply handoff pending`), so nothing is sent before
  the agent saw the reply. The claim's `at` is taken when it is inserted, not when the run started
  (Greptile #2; the CLI path passes no clock, so `send` uses the live clock). **Re-read after the
  claim (lead addendum):** label and assignee are read once more after the claim insert, right
  before Gmail; an approval gone by then (or a failed read) deletes the unsent `sending` claim
  (ledger `skipped after the claim: …`), so it never becomes `uncertain`. Then press.db is read once
  more: an inbound message of the conversation inserted after the claim (row id above the claim's;
  a sync beside this send, its handoff pending or done) also deletes the claim (ledger `skipped
  after the claim: mail came in`; CodeRabbit round 3). This narrows, but does not close, the window
  between that read and Gmail; the scheduled `outreach mail` runs sync and send one after the
  other, so only a hand-run `outreach sync` during a send can fall in it. The `sending` row (Message-ID
  `<outreach.<thread>.<N>.<random>@<sender domain>>`, generated first) is inserted before Gmail
  is called; the unique (thread_id, draft_slot) out index is the claim, and any existing row for
  the slot means "sent or in doubt": never again. Gmail `Uncertain` leaves `sending` and ends the
  run; a 4xx answer to the send itself (not 401/403/429) deletes the claim, takes `approved` off
  and comments; 401/403/429, a token error or no connection delete the claim, keep `approved` and
  end the run (Gmail down is not the draft's fault). After `sent`: comment `Sent <kind> (draft-N)
  <UTC>` first, then `approved` off and status `waiting` (`journalist reply`); comment first so a
  run that fails in between leaves `approved` for step (2), which checks the comments before
  posting. Any Task Buddy failure ends the run, and **a stopped run fails the job** (ledger kind
  `send`, review M17; exit 1), even after some sends. A comment explains every refusal.
  **Recovery and step (2) move the task only when nothing is newer (review M15, V3, one helper
  `_superseded`):** a recovered `sending` row, or a sent/uncertain row whose trail step (2)
  finishes, always gets its comment, but `approved` off / waiting / assignment happen only when
  the conversation is open, no newer message (auto-replies aside) is recorded, the task still has
  `approved` and the slot is still the newest draft (a nonempty slot list whose last slot is the
  claimed one: no draft document left counts as superseded, PLT-V-004); otherwise ledger
  `recovered: superseded, task not moved` (a reply that came in meanwhile already gave the task to the agent, or the
  conversation closed). Without the check in step (2), a recovery that left `approved` on a
  closed conversation's task would be moved to waiting by the next run.
- **Message kind (agent decision D6, `_kind`):** an inbound `reply`/`manual` at or after (`>=`, same
  second included: review M29) the last counted (`sent`/`uncertain`) outbound message, or any when
  nothing went out (the journalist wrote first, D8: review M3) → `answer`; no counted outbound and
  no inbound → `first`; otherwise `follow_up`, refused (comment, `approved` off) when the thread
  already has a `follow_up` or an outbound `manual` (Seppo's own Gmail message counts as the
  follow-up: review M5). First
  messages re-run `first_message_block` (block → not sent, conversation closed `blocked`, task
  done). **First messages and follow-ups must contain the exact opt-out line** (agent decision
  D4, Greptile #8, CodeRabbit): `outreach.opt_out_line` with `{privacy_url}` filled in, as one
  line of the body (`outreach_mail.has_opt_out_line`; straight quotes count as ”, spacing is
  folded). Without it: not sent, `approved` off and a comment that quotes the line (ledger `not
  sent: no opt-out line`); the thread stays open for a fixed draft. Answers are exempt. Defer, not block: `daily_send_cap` sends of kinds first/follow_up/answer/manual
  (Seppo's Gmail messages count: review M22; `sending`/`sent`/`uncertain`) on the Helsinki date, and for first messages
  `outlet_week_first_messages` on other threads of the same outlet in the ISO week, both of the
  claim's own time, not of the run's start (round 3: a run that crosses Helsinki midnight counts
  its later claims on the new day). Round 4: the clock is read once per claim, and both counts and
  the claim INSERT run in one `BEGIN IMMEDIATE` transaction with that time, so a claim another run
  took on the new day is seen (the deferral's Task Buddy comment follows the rollback). Round 5:
  the clock is read after the write lock is held, so a lock wait across Helsinki midnight counts
  and claims on the new day. Round 6: the conversation's `outlet_id` is read again under that lock,
  so an outlet fold that commits during the wait is counted on the outlet the claim lands on; `approved`
  stays and one `Deferred (draft-N): …` comment is posted per slot. Follow-ups and answers reply in
  the Gmail thread (`threadId`, `In-Reply-To` = newest known Message-ID of the thread,
  `References` = all of them, auto-replies and bounces excluded; only messages whose
  `gmail_thread_id` is the thread the send goes to, so after a journalist-started thread (D8) the
  earlier thread's mail is not referenced). **Their subject is read from
  Gmail (review M3/M27, `_thread_subject`):** the subject of the newest recorded message (auto and
  bounce aside) in the Gmail thread the send goes to that Gmail returns with a nonblank subject,
  with "Re: " unless it starts with Re:/VS:. A message deleted from Gmail (404, V7), one Gmail fails
  to serve (an `ApiError`, e.g. its text part's attachment answers 404: CodeRabbit round 3; logged,
  the run goes on) or one with a blank subject (PLT-V-003) is passed over for an earlier one
  (press.db stores no subject); when none is usable (also when no message
  of the thread is recorded), the send is deferred before the claim (`Deferred (draft-N): the Gmail
  thread's subject could not be read`, `approved` stays) and Seppo checks the thread. The draft's
  `Subject:` goes out on a first message, and on a follow-up only when the conversation has no
  Gmail thread at all (its first message is `uncertain`): that message starts a thread anyway. Gmail adds a message to `threadId` only
  when the subject matches, so a draft subject would start a new thread; the fake Gmail does the
  same (`FakeGmail.subject_mismatches`).
- **`outreach sync` reads the mailbox (VOL-58 U7, `outreach_sync.sync`; `outreach mail` runs it
  before `send` in the same process).**
  Window: `after:` the start of the last `outreach_sync` run that ended ok minus
  `sync_overlap_days` (first run: 30 days). Inbound is `-in:sent -in:drafts -in:trash -in:spam`,
  not `in:inbox` (agent decision D10: Seppo can archive a reply in Gmail before the next sync);
  sent mail is its own `in:sent` query. Gmail ids already in
  `outreach_messages` are skipped; messages are handled oldest first. Our own address is read from
  the sent list only. A run that stops (Gmail or Task Buddy down) ends `failed` (ledger kind
  `sync`) even after some successes, so its window does not move. A message row is written last,
  after its Task Buddy effects (except a reply/manual, D23 below), and every effect is idempotent
  (comments are checked first), so a stopped run's mail is handled again in full by the next run. Opt-outs and bounces close the
  thread before Task Buddy is called, so `send` refuses it even if the task update fails.
- **Inbound matching:** by Gmail thread id → `outreach_threads.gmail_thread_id` (the current reply
  target) or the `gmail_thread_id` of any message row of the conversation (VOL-58 review M2), so a
  reply in an earlier Gmail thread still matches after a journalist-started thread moved the
  target. **The answer target follows the journalist (V4):** every inbound reply or manual message
  sets `outreach_threads.gmail_thread_id` to its own Gmail thread, so an answer goes where the
  journalist last wrote, also back to an earlier thread. A match on a conversation a merge closed
  goes to the conversation it was merged into (`_live`, `merged_into`); `merged` and `deleted`
  rows are never reopened. An erased conversation has no ids or addresses left, so later mail
  matches nothing; sync trashes it when its sender is an erased address, and the clean-up's
  address sweep catches the rest (D21/D22, see the deletion contract). Delivery reports matched by Message-ID stay on the row they name.
  Every recorded message stores its Gmail thread (send, recovery, sync inbound and manual). A delivery
  report (from mailer-daemon/postmaster, or `multipart/report` with `delivery-status`; checked
  before the auto-reply test, since real bounces carry Auto-Submitted too) is matched by the
  original Message-ID in its text, In-Reply-To/References or the headers of a returned
  `message/rfc822` original (out rows only), else by thread. **The failed recipient is the
  report's `Final-Recipient`/`Original-Recipient` (CodeRabbit, `mail.Message.dsn_failed`):** a
  report that names failed recipients bounces the conversation only when its recipient is one of
  them; a bounce of Seppo's manual message to someone else in the thread is recorded as `auto` and
  changes nothing. **Only
  a failure bounces (review M18, `outreach_sync._failed`):** the per-recipient `Action:` fields of
  the `message/delivery-status` part (`mail.Message.dsn_actions`) decide; `failed` bounces, while
  `delayed`, `delivered`, `relayed` and `expanded` are recorded as `auto` and change nothing. A
  report without that part (an old plain-text bounce) bounces unless its subject says "delay".
  **Unknown recipient (lead addendum):** a failure report that names no failed recipient
  invalidates no address and keeps the conversation open; it is recorded as a `bounce` row and the
  task gets one comment `Bounce with unknown recipient (<date>): …` with no address in it (ledger
  `inbound: bounce, recipient unknown`). An address is invalidated only when the failed recipient
  is known and equals the pinned address. **A bounce matches only the returned original's own
  top-level Message-ID** (`mail._message_ids`: the `message/rfc822` part's headers or its first
  child's, never a quoted message deeper inside). Bounce comments name no address, and the task
  is updated only while the conversation still owns it (`_owns`, checked right before the update).
  **Agent decision D8:** unmatched mail from a known journalist's address (contacts or any
  thread's recipient_email) goes to that journalist's newest thread with a task: kind `manual`, routed like a reply, the thread reopened and its
  `gmail_thread_id` set to the new Gmail thread so answers go there. A journalist without such a
  thread, an unknown sender, or an unmatched auto-reply → left in Gmail, nothing recorded. A
  different sender in a matched thread is still a reply.
- **Classification order** for matched inbound: bounce → auto-reply (Auto-Submitted other than
  `no`, X-Autoreply, X-Autorespond, Precedence auto_reply/bulk/junk) → opt-out (any of
  `outreach.opt_out_words`, case-insensitive, as whole words so "poista" does not hit "poistaa", in
  the reply's own text: `>` lines dropped and everything from a reply attribution `… wrote:` /
  `… kirjoitti:`, an Original/Alkuperäinen viesti separator or a `From:`/`Lähettäjä:` header block
  on removed; our own footer with "ei kiitos" is always in the quote) → reply. **Only the message's
  own text parts count (Greptile #5, `mail._walk`):** an attached message (`message/rfc822`, with
  or without a Content-Disposition) and any attachment part (a filename, disposition attachment or
  `application/*`) are not read, so a forwarded mail saying "ei kiitos" is no opt-out; a text part
  Gmail gives only as `body.attachmentId` is fetched with `messages.attachments.get`. **HTML-only mail
  (review M7, `mail.html_text`):** quoted history is removed before the HTML becomes text:
  `blockquote`, `.gmail_quote`, `.gmail_attr`, `.moz-cite-prefix`, `.yahoo_quoted`, and Outlook's
  reply header (`#divRplyFwdMsg`, or a `border-top` div holding `From:`/`Lähettäjä:`/`Från:`) with
  everything after it, because Outlook does not nest the quote. Effects: bounce →
  `contacts.record_check(…, "invalid", "bounced", …, "gmail")`, close `bounce`, task done; opt-out →
  recipient and sender to `suppression_list` (`opt-out reply <date>`), close `opt_out`, task done;
  auto → recorded only; reply/manual → the suppression list is checked first (recipient and
  sender; suppressed → ledger `ignored: suppressed address`, nothing recorded or handed over),
  then **the handoff is crash-safe (D23):** one transaction inserts the message row with
  `handoff_pending = 1`, sets the reply target (`gmail_thread_id`, the message's Gmail thread)
  and reopens the thread; then the Task Buddy handoff: `approved` and `declined` off, comment
  `Reply from the journalist (<date>)` + a line `Gmail message: <id>` + own text (4,000
  characters), status todo, agent assigned; then the flag is cleared. A replay of a handed-over
  reply finds the row and changes nothing, so a newer approval stays. A handoff that stops (Task
  Buddy down, or a crash) never deletes the row: it stays pending, and step (0) of the next sync
  (`resume_handoffs`) finishes it. When the task already has the comment with that Gmail line,
  only the assignment is repeated, and only when nothing is newer since the comment (the agent is
  not the assignee, no `approved`, no draft written after it: agent decision, modelled on V11);
  labels are not touched again. When the resume finds the reply gone from Gmail (CodeRabbit round
  3), it does not clear silently: approval off, the comment `Reply from the journalist (<date>)` +
  the Gmail line + `The reply is no longer in Gmail; see press.db message <row id>
  (outreach_messages).`, status todo and `OUTREACH_OWNER` assigned (not the agent: there is no text
  to draft from); ledger `handoff resumed: reply gone from Gmail`, never `task missing`. A resume
  that finds such a gone-reply comment already posted assigns `OUTREACH_OWNER` unless the owner
  has the task, whoever has it now: the agent holding it is no handover (CodeRabbit round 4). It
  still runs the other newer-than-the-comment checks (`approved`, a draft written after it) and
  then leaves the task alone, so the owner never gets a task that still reads `approved`
  (CodeRabbit round 5). The handoff is complete only when the owner has the task and its status is
  `todo`; a task the owner already has (still `waiting` from the send) gets only `todo` (round 6).
  A pending
  row of an erased or suppressed conversation is just cleared. `outreach send` sends nothing on a conversation with a pending handoff. An attachment
  that answers 404 while its message exists is an `ApiError` (the sync stops and retries), not
  `NotFound`.
  **No mentions from outside text (review M21, `taskbuddy.no_mentions`):** Task Buddy notifies every
  `@name` in a comment (`parseMentions` in task-buddy `packages/domain/src/markdown.ts`: `@` not
  after an ASCII word character, `@` or `.`, then a letter or digit). The journalist's text and
  the tally's article titles get a zero-width joiner after each such `@`, which that regex cannot
  match; e-mail addresses are untouched. The fake Task Buddy runs a port of the parser
  (`fakes.parse_mentions`) and stores each comment's mentions.
  Inbound rows store `rfc_message_id` (send's References skip auto and bounce rows).
  The agent's label `opt-out` on an open conversation's task acts like an opt-out reply. Every
  open task with the label is handled, also when its conversation is already closed (review M16):
  a run that closed it and then failed in Task Buddy left the task open, and the next run ends it
  (one `Opt-out (` comment, checked by that prefix, then done).
- **Lists are read whole (review M19).** `Gmail.list_ids` follows `nextPageToken` to the last page
  (no cap unless `max_results`), so a backlog after an outage is read in one sync; the fake Gmail
  pages (`page_size`). Task Buddy `tasks.list` has no cursor (limit 200): `TaskBuddy.list_tasks`
  raises when a page is full instead of acting on a cut list. The outreach lists (approved,
  declined, opt-out labels) hold only open conversations, which the plan caps keep far below 200.
  `find_by_marker` searches only the quoted marker (a websearch phrase with the `simple` config;
  checked on Postgres 17: it matches the marker line and not a longer id). No plain-token fallback:
  for a new marker it would match every task of the batch and soon fill the page. An exact
  `Marker:` line on the page is a hit; a page that reaches the limit
  (`TaskBuddy.search_limit`, 200) without one raises `ApiError` (V6), because None means "no such
  task" to every caller (reconcile expires the row, plan creates a task, erasure skips it). Every
  caller already treats a Task Buddy error as stop and retry.
- **Seppo's Gmail answers:** a sent message in a known Gmail thread that press.db does not know
  (its Message-ID is not one of our out rows) → out row kind `manual`, state `sent`; comment
  `Seppo answered in Gmail (<date>)`, `approved` off, waiting on `journalist reply`. An opt-out is
  sticky (CodeRabbit round 4): in a conversation closed `opt_out` the row is only recorded (ledger
  `sent: manual after an opt-out`); it stays closed and counted, and its task is not touched.
- **Timing (agent decision D9; no conversation stays open forever):** for open threads with no
  `sending` row. With an inbound reply/manual (checked first, so a thread the journalist started
  without a first message from us is not expired by D11: review M3): see `replied_closed` below.
  Otherwise, with a counted first message: a follow-up request (comment `Follow-up request
  (<date>)`, the exact heading the skill's case (c) reads; status todo, agent assigned) once
  `follow_up_after_days` after the first message, only when no follow-up was sent. **The handoff
  is resumable (review M4):** `outreach_threads.follow_up_request` goes `requested:<N>` (N the
  newest draft slot of the task then, V11) before Task Buddy is called and `handed` after the
  assignment; a `requested:<N>` row is finished by the next run (comment only if the task has none
  with that heading, then the assignment, skipped when the task is already the agent's: the stopped
  run assigned it, and a second assignment would start the agent again). When the task now has a
  draft slot newer than N, the agent already ran: the row goes `handed` with no reassignment
  (ledger `follow-up already drafted`), so an approval Seppo gave the new draft stays. A `handed`
  one is never requested again; close `no_reply` at max(first +
  follow_up_after_days + close_after_days, follow-up + close_after_days). Seppo's manual Gmail
  message counts as the follow-up here. With an inbound reply/manual: close `replied_closed` when
  the newest message (auto and bounce excluded) is `close_after_days` old. Closing comments
  `Closed (<date>): …`, takes `approved` off and sets the task done; a later reply reopens it.
  `declined` (in `send`, `_started`): in a started conversation (a counted outbound message or an
  inbound reply/manual) only the task goes done and the thread closes by these rules; otherwise the
  conversation closes `declined` at once.
  **Agent decision D11:** a thread with no counted first message, no inbound reply/manual and no
  `sending` row closes
  `expired` (task comment `Closed (<date>): …`, done) once `opened_at` is `close_after_days` old,
  unless its task has `approved` (an approved draft deferred by a send limit waits). Otherwise a
  never-approved first draft would block every first message to that journalist ("open
  conversation") for ever.
- **Every send checks the address (agent decision D12, `outreach_mail._address_block`):** a
  follow-up or answer to a recipient on `suppression_list` or with an `invalid` `email_checks`
  result is not sent; `approved` off, comment `Not sent: …`, the thread closes `opt_out` or
  `bounce` and the task goes done. First messages get the same checks from `first_message_block`
  (closed `blocked`). Sync reopens a thread on any reply, even after an opt-out; this check keeps
  such a thread from mailing a suppressed address.
- **Answers go to the pinned address (agent decision D7):** every send goes to the thread's
  `recipient_email`, pinned at open, even when the journalist wrote from another address.
- **LLM reasoning is disabled** in OpenRouter calls: with reasoning on, the model can spend the
  token budget and return no JSON.
- **Voltikka in an article (agent decision D13, VOL-58 U8):** `mentions_voltikka` is the model
  flag OR the `own_brand` alias match, so the alias match has its own column,
  `articles.voltikka_alias_match` (1/0 per enrichment, NULL for rows enriched before migration
  007). Outreach engagement and the tally count an article only when `voltikka_alias_match = 1 OR
  links_voltikka = 1`: a model-only flag must not make a journalist "engaged". The alias is a
  prefix match on the folded text, so a Finnish inflection that changes the stem ("Voltikan")
  does not match unless `own_brand` lists that stem. **Agent decision D15:** `own_brand` lists
  `voltika` too, for Voltikan, Voltikasta, Voltikalle.
- **`links_voltikka`** is set while the HTML is in memory (the HTML is never stored): 1 when an
  http(s) `<a href>` inside the content root (`extract.content_root`, the same `<article>` /
  `<main>` / `<body>` the body text comes from, page chrome removed), resolved against the page
  URL, has the host `voltikka.fi` or a subdomain (the host is parsed: `voltikka.fi.evil.com` and a
  URL in a query string are not ours); 0 when the content root was read and used and has none;
  NULL for a head-only enrichment (`llm_scope` head: an `ai_restricted` outlet or no body text).
- **`outreach tally` (VOL-58 U8, `outreach_tally.tally`):** one comment `Outreach tally <YYYY-MM>`
  per complete Helsinki month, from the month of the first `outreach_threads` row through last
  month, **once its mail and articles are read (review M9, V5, `incomplete`, `month_end`):** an ok
  `outreach_sync` run started after the month ended, a `discover` run started after it that is ok or
  failed only in the wider archive searches (count `price_news_complete`), and an
  ok `fetch_and_enrich` run with no failed article (ledger counts `errors`, `fetch_retry`) and no
  article limit (`limited`) that started after that discovery finished, and an ok `match` run that
  started in a later second than that fetch finished (VOL-125: stories need linked authors and grouped
  copies; run times have whole seconds, so at a tie the match may have listed its articles before the
  fetch stored its last one, and the month waits for the next match). The
  earliest such discovery and fetch set the requirement, so later daily runs never move it; an
  unclean fetch is passed over for the next clean one. `limited` is counted whenever `--limit` or
  `max_articles_per_run` applied, also when it left nothing out: the plan excludes limited runs, and
  that needs no second query for what was left. Production sets no limit. Otherwise the month waits (ledger count `waiting`, exit
  0) and a later tick of days 1–10 posts it. From day `LAST_DAY` (10, Helsinki) of the next month
  it posts anyway, with the line `Incomplete: <reasons>.` (ledger `posted incomplete`; the `runs`
  row's counts keep the reason). Every comment's third line (`outreach_tally.SCOPE`, Greptile #6)
  says the counts are what press-db found when it was posted; later finds are never added to a
  posted month. `match` runs weekly (Monday 13:00), so a month normally posts on the first
  10:00 tick after the first Monday of the next month. A stored publication date that is impossible or at
  the end of the calendar counts as no date: the story is left out and the month posts. Posted on the
  standing task found by marker `Marker: outreach:tally` or created once (title
  "Outreach tally", label `outreach-tally`, `OUTREACH_OWNER`, todo; an uncertain create is searched,
  never repeated). A posted month gets a `runs` row (job `outreach_tally:<YYYY-MM>`, status ok) so
  later runs skip it without reading Task Buddy; before posting, the task's comments are checked
  for the heading, so a run that posted and then failed never posts twice. Task Buddy down: the run
  stops, the job fails (ledger kind `tally`, even after earlier months), and the next run posts
  every missed month. Counts by `at` read as Helsinki dates: first messages and follow-ups
  (`sent`/`uncertain`), replies (inbound `reply` + `manual`), opt-outs (inbound `opt_out` rows plus
  threads closed `opt_out` without one: the agent's label or the D12 address check; a reopened
  label-closed thread drops out), bounces (inbound `bounce`). Stories: articles by a journalist
  with a counted first message in the 90 days up to publication, with the D13 condition; one per
  `syndication_of` group, placed at its earliest qualifying copy so it counts in one month only.
