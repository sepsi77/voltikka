# press-db

Journalist database for Voltikka PR (VOL-51): discovers Finnish electricity-price news, extracts
bylines, and keeps journalists, their articles, quoted sources and professional contacts. Python
3.13 + uv, SQLite. Its own SQLite file, never the site MySQL database, on purpose: it holds
personal data that must not enter the site database, its local production snapshot
(`scripts/sync-production-database.sh`) or the public pages. README.md has setup, jobs and commands.

## Production (since 2026-12-05)

- Runs in the Temporal worker role (`orchestration/`): Schedule `press-db-weekly` (group
  `press-db`, Monday 13:00 Helsinki) runs `discover`, `enrich`, `freshness`, `contacts` as
  `python -m press_db.cli` steps (command kind `press-db`). The image installs the package as a
  path dependency of `orchestration/` and copies `config/` to `/opt/press-db/config`.
- The database is `/app/storage/app/press-db/press.db` on the shared `voltikka-storage` volume
  (`PRESS_DB_DATABASE`, set in the Dockerfile). Only the worker writes it. The web role reads it
  through the Laravel connection `press` for the read-only Filament page "Toimittajat"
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

## Files

- `src/press_db/cli.py`: commands and job wrappers (`_job` creates the `runs` row and ledger).
- `ledger.py`: run records, `api_calls` log, monthly budget caps. Workers record into a buffer;
  only the main thread writes SQLite.
- `discover.py`: Google News (DataForSEO), organic `site:` backfill, RSS/news sitemaps, archive
  sitemaps, keyword + LLM headline screening, Google-link resolution (`promote`).
- `net.py`: robots.txt-aware fetching (direct → Firecrawl → Decodo), per-host politeness, Google
  `goto` redirect resolution including the JavaScript interstitial's `redirectUrl`.
- `extract.py` + `bylines.py`: JSON-LD → meta → byline element; byline splitting, agency
  detection, name validation.
- `enrich.py`: the one LLM call per article and its validation (`clean`).
- `pipeline.py`: `fetch_and_enrich`, canonical-URL merging, syndication linking.
- `people.py`: journalist resolution, manual merge, GDPR delete.
- `contacts.py`, `scoring.py` (freshness), `export.py`, `report.py`.
- Journalist outreach (VOL-58; plan and cross-slice contracts in Task Buddy `tasks/VOL-58/`):
  `mail.py` (Gmail REST client for the outreach mailbox: OAuth refresh token, `send`, `list_ids`,
  `get` → `Message`, `find_by_rfc_message_id`, `trash_thread`; `compose` builds the MIME),
  `taskbuddy.py` (Task Buddy RPC client, `find_by_marker`, draft documents), migration
  `007_outreach.sql` (`outreach_threads`, `outreach_messages`, `articles.links_voltikka`).
  `tests/fakes.py` holds HTTP fakes of both services (fixtures in `tests/conftest.py`).
  `outreach.py`: `missing_config`, the first-message rules (`first_message_block`, `engagement`)
  and `outreach plan` (`plan`, `dossier`); CLI `outreach plan --reviews|--pitches` (jobs
  `outreach_plan_reviews`, `outreach_plan_pitches`). `outreach_mail.py`: `outreach send`
  (`send`, `parse_draft`; job `outreach_send`); sync goes there too.
- `config/`: settings, topic, outlets (research notes per outlet in `docs/outlets.md`).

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
  `feed`, `google_link`, `article`); a kind with work and no success makes the job `failed`. The
  CLI exits non-zero for `failed` and `budget_stopped`, which Temporal reports to Sentry.
- **Google-link retries:** a failed resolution is retried for 9 days, so a weekly run gets one
  more try. The promote dedupe key includes the publisher Google names (`outlet_hint`, migration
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
- **Same name at an unrelated outlet is never merged automatically** (`possible_move` + review).
  Same owner group (`group` in outlets.yaml) is treated as syndication of the same person.
- **Deletion suppresses by default**: emails to `suppression_list`, name hash to `suppressed_names`,
  so a deleted person is not re-created from new bylines.
- **Outreach writes are never repeated blindly** (`apis.request_with_retry`): a Gmail send,
  `tasks.create` or `tasks.comment` is retried only after 429 or a failed connection; a timeout,
  dropped answer or 5xx raises `apis.Uncertain`, and the caller looks the result up (Gmail by
  Message-ID, Task Buddy by the marker line). Reads and idempotent writes retry 429/5xx.
  404 is `apis.NotFound` ("gone"), distinct from a service that is down.
- **Outreach rows have no foreign key to journalists or outlets** (migration 007): a GDPR delete
  anonymises them and keeps kind, dates and outcome for the tally; a cascade would drop them and a
  plain key would block the delete (and outlet folds).
- **First-message rules live in one place**, `outreach.first_message_block` (VOL-58): `plan`
  uses it to select, `outreach send` calls it again before a first message goes out (with its own
  thread_id, which is not "another open conversation"). It returns a block reason or None and
  holds only block rules; defer rules (outlet week, daily cap) belong to the sender. A first
  message counts once its row is `sent` or `uncertain`. Engaged = an inbound `reply`/`manual` on
  any thread (not `opt_out`, `auto`, `bounce`) or an authored article with `mentions_voltikka` or
  `links_voltikka` = 1. A thread whose journalist row is gone (deleted or a pipeline orphan) is
  blocked.
- **A batch is selected once** (agent decision D5, VOL-58): the first `outreach plan` run of a batch
  key inserts every selected thread in one transaction (recipient_email and outlet_id pinned);
  when the batch has rows, a run only resumes the task step. So the cap counts declined tasks and
  a rerun opens none. At most one journalist per outlet per batch, and none at an outlet that
  already had a first message this ISO week: the outlet-week send rule would otherwise defer most
  of a 25-notice batch for weeks. The review gate (days 1..`check_days`, edition 200 without
  redirects) applies only to selection.
- **Tasks are found before they are created**: `tasks.create` runs only after a marker search found
  nothing; a create whose answer was lost (`Uncertain`) is searched again in the same run, and if
  still missing the thread keeps `tb_task_key` NULL for the next run. A found task with no assignee
  and no draft gets the agent. Task Buddy down stops the loop and fails the job (ledger kind
  `taskbuddy` with only failures).
- **`outreach send` never sends a draft twice** (VOL-58 U6, `outreach_mail.send`). Order of a run:
  (1) `sending` rows of earlier runs are looked up in Gmail by their Message-ID: found → `sent`
  and the task trail is finished; not found → `uncertain`, `approved` off, task waiting on
  Seppo ("check in Gmail whether draft-N was sent"); it counts toward the limits. (2) An approved
  task whose newest slot already has a sent/uncertain row gets only its Task Buddy trail
  finished. (3) `declined` tasks close the conversation (`declined`) and go `done`. (4) Approved
  tasks assigned to `OUTREACH_OWNER`, oldest first. The newest `draft-N.md` is read at send
  time, so Seppo's edits go out. The `sending` row (Message-ID
  `<outreach.<thread>.<N>.<random>@<sender domain>>`, generated first) is inserted before Gmail
  is called; the unique (thread_id, draft_slot) out index is the claim, and any existing row for
  the slot means "sent or in doubt": never again. Gmail `Uncertain` leaves `sending` and ends the
  run; a 4xx answer to the send itself (not 401/403/429) deletes the claim, takes `approved` off
  and comments; 401/403/429, a token error or no connection delete the claim, keep `approved` and
  end the run (Gmail down is not the draft's fault). After `sent`: comment `Sent <kind> (draft-N)
  <UTC>` first, then `approved` off and status `waiting` (`journalist reply`); comment first so a
  run that fails in between leaves `approved` for step (2), which checks the comments before
  posting. Any Task Buddy failure ends the run. A comment explains every refusal.
- **Message kind (agent decision D6):** no counted (`sent`/`uncertain`) first message on the thread
  → `first`; an inbound `reply`/`manual` newer than the last counted outbound → `answer`;
  otherwise `follow_up`, refused (comment, `approved` off) when the thread already has one. First
  messages re-run `first_message_block` (block → not sent, conversation closed `blocked`, task
  done) and must contain `outreach.privacy_url` (agent decision D4; the thread stays open for a
  fixed draft). Defer, not block: `daily_send_cap` sends of kinds first/follow_up/answer
  (`sending`/`sent`/`uncertain`) on today's Helsinki date, and for first messages
  `outlet_week_first_messages` on other threads of the same outlet in the ISO week; `approved`
  stays and one `Deferred (draft-N): …` comment is posted per slot. Follow-ups and answers reply in
  the Gmail thread (`threadId`, `In-Reply-To` = newest known Message-ID of the thread,
  `References` = all of them, auto-replies and bounces excluded) with "Re: " unless the subject
  already starts with Re:/VS:.
- **Answers go to the pinned address (agent decision D7):** every send goes to the thread's
  `recipient_email`, pinned at open, even when the journalist wrote from another address.
- **LLM reasoning is disabled** in OpenRouter calls: with reasoning on, the model can spend the
  token budget and return no JSON.
