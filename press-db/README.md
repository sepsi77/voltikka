# press-db: journalist database for Voltikka PR

Finds news about electricity prices in Finland, works out who wrote each article, and keeps a
database of journalists, what they wrote, who they quote, and how to contact them. Task: VOL-51.

The topic is configuration (`config/topics/electricity_prices.yaml`). Another topic needs only a
new topic file.

## Setup

```bash
cd press-db
uv sync
cp .env.example .env        # fill in the keys below
uv run press-db init        # creates data/press.db and loads config/outlets.yaml
```

The database is SQLite at `data/press.db` (gitignored, never committed). It holds personal data.

### Environment variables (`.env`)

| Variable | Used for |
|---|---|
| `DATAFORSEO_LOGIN`, `DATAFORSEO_PASSWORD` | Google News and Google organic search (discovery, backfill) |
| `OPENROUTER_API_KEY` | LLM: headline screening, article enrichment, staff-page reading |
| `FIRECRAWL_API_KEY` | First fallback fetcher for pages that fail directly. Uses the Firecrawl CLI login key (Hobby plan, 5,000 credits a month). Optional |
| `DECODO_PROXY_USER`, `DECODO_PROXY_PASSWORD` | Second fallback fetcher (Finnish residential proxy). Never used for Google links. Optional |
| `BOUNCER_API_KEY` | Email verification (Bouncer). Without it the verification step is skipped |
| `PRESS_DB_SETTINGS` | Optional path to a settings file instead of `config/settings.yaml` |

A fallback with a missing or rejected key is skipped for the rest of the run.

## Jobs

Production runs `discover` and `enrich` daily and `match`, `freshness` and `contacts` weekly, in this
order (see "Production" below).

| Command | Schedule | What it does |
|---|---|---|
| `press-db discover` | daily | Google News for each query (past week), outlet RSS feeds and news sitemaps, keyword + LLM headline screening, Google-link resolution |
| `press-db enrich` | daily, after discover | `fetch_and_enrich`: fetch each new article, extract metadata and byline, one LLM call. The named authors of price stories wait for `match` |
| `press-db match` | weekly, after enrich | local only (no fetch, no LLM, no keys): link the waiting authors to journalists, then link syndicated copies. Ends `failed` (exit 1) when an article or the grouping failed; the next run retries what is left |
| `press-db freshness` | weekly | primary outlet, `inactive_at_outlet` after 120 days without a byline, topic scores |
| `press-db contacts` | weekly | outlet email patterns, staff pages, author pages and the social handles they link to, then email verification |
| `press-db backfill` | first run | 12 Google News month windows per query, per-outlet `site:` searches, archive sitemaps |
| `press-db run-all [--backfill]` | — | discover → enrich → match → freshness → contacts in one command |

Every job is safe to re-run: discoveries, URLs, author links and contacts have unique keys, and
`enrich` only picks up articles that are new or failed fewer than `max_attempts` times.

Each run writes a `runs` row (counts, errors, cost) and one `api_calls` row per paid call. A job
stops with status `budget_stopped` when its next call would pass its monthly cap
(`budgets` in `config/settings.yaml`). The cap counts recorded spend: calls already in flight on
other threads (at most 8 searches or 6 articles) can pass it by their own cost, under $0.10. DataForSEO and OpenRouter return the real cost of each call;
Firecrawl and Decodo costs are estimated from `prices`.

Run the small configuration end to end: 8 Google News searches (2 price and 2 archive queries in Finnish
and in Swedish, which can find any outlet) and the three seeded outlets Yle, MT and Kaleva. It calls the
live, paid providers. `enrich` reads at most 15 articles; the other steps use everything in the database.
So run it on a separate database: `PRESS_DB_DATABASE` wins over the `database` of any settings file, also when it comes from `.env`, and the
example therefore sets it (run it in `press-db/`):

```bash
PRESS_DB_DATABASE="$PWD/data/test.db" uv run press-db --settings config/test/settings.yaml run-all
```

`uv run press-db crontab` prints cron lines for a local schedule (`schedule` in
`config/settings.yaml`); production does not use them.

## Production

- **Where:** the Temporal worker role on the Breezily VPS (`config/deploy.yml`), Schedule group
  `press-db` (`orchestration/src/voltikka_orchestration/schedules.py`), Helsinki time:
  - `press-db-news`, every day at 09:30: `discover`, then `enrich`, also after a failed discovery.
  - `press-db-weekly`, Monday 13:00: `match`, `freshness` and `contacts` (freshness before contacts,
    so pattern emails follow a changed primary outlet), then `outreach plan --pitches`. Every step runs
    even when an earlier one failed, except that the pitches do not run when `match` failed.

  A failed step sends one Sentry Issue. Outreach (VOL-58,
  same group): `outreach-mail` (`outreach mail`: sync, then send in one process; 09:00, 13:00,
  17:00; no send after a failed sync), `outreach-reviews` (`outreach plan --reviews`, 08:30 on days 1–10) and
  `outreach-tally` (10:00 on days 1–10; a month waits until a mailbox sync, an article discovery,
  a clean article fetch and then a `match` ran after it ended, and on day 10 posts anyway, marked
  incomplete). Mail goes out only after Seppo's `approved` label. `press-db` is a
  Temporal-only schedule group, not a `TEMPORAL_SCHEDULE_GROUPS` group of the web role: releasing
  it means deploying the worker role and applying the group (AGENTS.md, "Release procedure").
- **Database:** `/app/storage/app/press-db/press.db` on the `voltikka-storage` volume. The admin
  pages "Toimittajat" and "Uutiset" at https://voltikka.fi/admin read it (read-only). The nightly database backup
  includes it.
- **Keys:** `DATAFORSEO_LOGIN`, `DATAFORSEO_PASSWORD`, `FIRECRAWL_API_KEY` (worker role, GCP Secret
  Manager) and the site's `OPENROUTER_API_KEY`. No Decodo. Outreach: the variables of
  "Outreach setup" below (worker role); names and secrets in AGENTS.md, "Outreach mailbox".
- **Run a command there** (report, export, delete, suppress):

  ```bash
  kamal app exec --roles worker --reuse '/opt/orchestration/.venv/bin/python -m press_db.cli report'
  kamal app exec --roles worker --reuse '/opt/orchestration/.venv/bin/python -m press_db.cli delete-journalist 123 --reason "erasure request"'
  kamal app exec --roles worker --reuse '/opt/orchestration/.venv/bin/python -m press_db.cli erasure-cleanup'
  ```

  If `delete-journalist` is refused (exit 2) because an outreach run is in progress, run it again
  when the run has finished. Run `erasure-cleanup` once more after the next `outreach-mail` tick,
  and again until it exits 0 (see "Delete a person").

  A write (delete, suppress, merge) is a production data change. A deletion does not reach
  existing backups: spatie keeps every archive for 7 days, then daily ones for 16 days, weekly
  ones for 8 weeks, monthly ones for 4 months and yearly ones for 2 years
  (`laravel/config/backup.php`), and GCS keeps a deleted archive for 30 more days (soft delete).
  After restoring a backup, replay every erasure and suppression made after it: the suppression
  lists in the restored file are as old as the backup, and journalist ids can differ (a later
  merge or a reused id), so never replay by id alone. For each erasure, find the person in the
  restored file by name and outlet (`report`, or `SELECT id, full_name FROM journalists WHERE
  full_name = ?`), check it is the same person, then `delete-journalist <that id>`. If the person
  has no row there, run `suppress <email> --name "<full name>" --reason "<original reason>"` so
  future bylines cannot re-create them. Replay each standalone suppression with `suppress`.
- **First load (2026-12-05):** the local database with the 12-month backfill is copied to the
  volume once with `scripts/push-to-production.sh --apply` (without `--apply` it only shows the
  plan), so production does not repeat the research. It refuses to overwrite an existing database.

### Measured cost (2026-12-05)

| Run | DataForSEO | OpenRouter | Firecrawl / Decodo | Total |
|---|---|---|---|---|
| Daily discover (14 queries, feeds, screening) | $0.038 | $0.002 | — | $0.04 |
| Daily enrich (~100 new articles, $0.0003 each) | — | ~$0.04 | ~$0 (fallbacks only) | ~$0.04 |
| Weekly contacts (6 staff pages) | — | $0.011 | — | $0.011 |
| 12-month backfill (408 searches + archives) | $9.49 | $0.03 | — | $9.52 |
| Backfill enrichment (~3,300 articles) | — | $0.94 | ~$0 | $0.94 |

About $2.50 a month in steady state with these 14 queries. Google News depth-100 searches cost $0.012 each; organic
`site:` searches $0.04.

**Estimate with the wider archive queries (2027-01-01, not measured):** 28 daily queries.

| Job | Basis | A day | A 31-day month | Monthly cap |
|---|---|---|---|---|
| discover | 28 searches at the measured $0.0027, headline checks assumed three times the measured $0.002 | $0.08 | ~$2.5 | $15 |
| fetch_and_enrich | assumed 300 new articles at $0.0005 (measured $0.0003–0.0004, now a longer prompt) | $0.15 | ~$4.7 | $30 |

Half of a cap is reached at about $0.006 a search plus $0.07 of headline checks a day, or at about 970
new articles a day. Each run's `counts` (and `press-db report`, column `by_class`) has the real numbers:
articles and cost per class (price, archive only, unrelated) and new items and cost of the narrow and broad queries.

## News archive output

```bash
uv run press-db news --since 2027-01-01T07:30:00Z --until 2027-01-02T07:30:00Z
# inside the production worker container (its virtual environment is not on PATH):
/opt/orchestration/.venv/bin/python -m press_db.cli news --since 2027-01-01T07:30:00Z --until 2027-01-02T07:30:00Z
```

Prints the archive's electricity news as JSON Lines (UTF-8, one object per line, split on `\n`), ordered
by `enriched_at`, then article id. It only reads the database. Messages go to stderr.

- **Range:** `enriched_at` (when the article was processed, not when it was published) in
  `[since, until)`. Both bounds are required, in exactly the form `YYYY-MM-DDTHH:MM:SSZ`.
- **Exit codes:** 0 also for an empty result; 1 when the database is missing, unreadable or not migrated;
  2 for a wrong or reversed bound. Stdout is empty for 1 and 2.
- **Overlap your reads and keep one row per `canonical_url`.** A row is committed a little after its
  `enriched_at`, so a read up to the present can miss one. An article that is enriched again comes
  again with a new `enriched_at`; use the newest.

| Field | Value |
|---|---|
| `canonical_url` | the article's address, unique |
| `title`, `outlet`, `published_at`, `summary_fi` | text, or null when not known (`outlet` is the name) |
| `enriched_at` | UTC time of processing |
| `angles` | list of angle keys, possibly empty |
| `llm_scope` | `body`, or `head`: judged from the headline and the page's metadata only |
| `price_relevant` | true for a story about prices, contracts or bills |

## Reports and export

```bash
uv run press-db report                       # totals, coverage and backfill depth per outlet,
                                             # author extraction per outlet and method, run costs
uv run press-db export --out exports/journalists.csv            # ≥3 relevant articles in 365 days
uv run press-db export --out x.csv --angle spot_market --outlet-type regional \
    --active-within-days 90 --min-score 2 --min-articles 1
uv run press-db spot-check --out sample.csv -n 30               # random articles for a manual check; an author
                                             # who is not matched yet shows as "(waits for match)"
uv run press-db reviews                      # same name at another outlet, waiting for a decision
uv run press-db merge-journalists KEEP_ID DROP_ID
```

The export has one row per journalist: outlet, status, title and desk when known, relevant-article
count (a syndicated copy counts once), score, main angles, the best contact with its status,
source URL and collection date, and the last three relevant articles. Best contact order: verified
email, email found on a page, pattern-generated email, author page, social profile, phone.
Journalists with a suppressed address are left out.

## Config files

| File | Contents |
|---|---|
| `config/settings.yaml` | database path, user agent, fetch order, LLM model, Google settings, budgets, prices, schedule, reader-letter sections |
| `config/topics/electricity_prices.yaml` | price description and wider `archive_description` for the LLM, search queries (`queries` and the daily-only `broad_queries`; fi, sv), per-outlet site query, keyword regexes, angles, competitors and their aliases, agency bylines |
| `config/outlets.yaml` | seed outlets: domains, type, owner group, feeds, archive sitemaps, byline selector, email pattern and its source, staff pages, `ai_restricted` |
| `config/test/settings.yaml` | the small test configuration |

Email patterns are filled in only when the outlet publishes the format or every address on its
staff page follows it (`email_pattern_source` records where). Add one by hand when you learn it.

## How it decides

- **Relevance.** A headline (or URL slug) with a strong keyword is a candidate. A weak keyword
  (`sähk…`, `energi…`, `Loviisa…`) goes to a batched LLM headline check against the topic's
  `archive_description`. The one article-level LLM call then answers two questions; passing mentions
  are rejected in both:
  - `in_archive`: is the article electricity news for the archive (prices, production, nuclear power,
    renewables, consumption, grids, policy; foreign news only with a substantive impact on Finland)?
  - `is_relevant`: is it a price, contract or bill story (`description`)? Only these reach journalist
    discovery, scoring and pitches, and they are always in the archive.

  An answer that is not a plain true or false fails the article, and a later run tries it again (up to
  `max_attempts`). An archive-only article keeps its angles and summary, but no byline or quoted
  sources. A topic file without `archive_description` and `broad_queries` archives its price stories only.
- **Author.** In order: JSON-LD `author`, meta tags (`article:author`, `author`, …), the outlet's
  byline element, and last the LLM reading the first 2,000 characters. `author_source` records the
  method. The LLM's names must appear in the text it saw. Agency bylines (STT, Lehtikuva,
  Uutissuomalainen, Lännen Media, newsroom names) are kept on the article, not as people.
  Readers' letters and guest columns (`non_journalist_sections`) create no journalist.
- **Journalists.** Same name at the same outlet is one person. Same name at another outlet of the
  same owner group (syndication) is the same person. Same name at an unrelated outlet becomes a
  separate `possible_move` row with a review entry; nothing merges automatically. `reclassify`
  removes journalists left without articles or with a name that no longer passes the name rules,
  except one with an outreach conversation: that row stays with status `orphan` or `invalid_name`
  and gets no message, so its id is never given to a new journalist.
- **Duplicates.** URLs are normalised (https, no www/m/amp, no query string or fragment, no AMP
  suffix) and the page's canonical URL is followed. Syndicated copies (titles ≥ 90 % similar,
  dates ≤ 1 day apart, same byline) keep their own URL and outlet and point to one canonical
  article through `syndication_of`.
- **Copyright.** Only title, URL, date, author, outlet and a 2–3 sentence summary written by the LLM
  are stored. Body text stays in memory for one article.

## robots.txt policy

The fetcher identifies as `VoltikkaPressBot/1.0 (+https://voltikka.fi/)` and obeys robots.txt for
that agent. Paywalls are never worked around. User decision 2026-12-05 (VOL-51 option B):

- Kauppalehti, Talouselämä, Tekniikka & Talous and Arvopaperi disallow every unnamed crawler and
  reserve text and data mining. They are fetched anyway (`obey_robots: false` in
  `config/outlets.yaml`) to read the byline, and are `ai_restricted`, so no body text reaches the LLM.
- Outlets marked `ai_restricted: true` (they block on-demand AI agents by name) are fetched, but
  only page-head metadata goes to the LLM, never body text, and the byline comes from structured
  markup only.
- DataForSEO returns Google results as `google.com/goto?url=…` redirects. Resolving them takes one
  or two requests to google.com, whose robots.txt disallows `/goto?`. No DataForSEO endpoint returns
  direct URLs, so the pipeline resolves them.

## GDPR

Legal basis: legitimate interest (relevant press material about the journalist's own beat).

- Only professional data: work email, published work phone, title, desk, the outlet's author page
  and a social profile that page links to. No LinkedIn, nothing behind a login.
- Every contact row has `source_url` and `collected_at`. A generated address is
  `pattern_generated` and never shown as confirmed until it is verified.
- The byline of a price story (names, author page links, the byline text) waits in a private table
  (`pending_bylines`) from the daily `enrich` until the weekly `match` links it, normally at most a
  week. Erasure and name suppression remove the person from it too, and with them the whole byline text
  that named them and the author page links of that page. Other electricity news stores no byline, and `press-db news` never prints one.

### Email verification (VOL-55)

The weekly `contacts` step checks every email contact whose last check is missing or older than
90 days with [Bouncer](https://usebouncer.com). Bouncer asks the receiving mail server whether
the mailbox exists and sends nothing. The address goes to Bouncer as a processor; suppressed
addresses are never sent.

| Bouncer answer | Result | Effect |
|---|---|---|
| deliverable, domain does not accept every address | `valid` | contact becomes `verified` |
| undeliverable | `invalid` | contact removed; the pattern and staff pages do not add it back for 90 days |
| risky, unknown, or a domain that accepts every address (bonniernews.fi) | `unknown` | unchanged |

A domain where Bouncer never decides (at least 5 checks, all unknown: on 2026-12-06 hs.fi,
iltasanomat.fi, sanoma.com and bonniernews.fi) is skipped, because another check would only come
back unknown again. One address per such domain is still checked once every 90 days; a decided
result ends the skip. Yle stays checked: it accepts most addresses, but its checks still find ones
that bounce.

Each result is stored in `email_checks` (result, Bouncer status and reason, time). A check costs one
credit ($0.008; unknown results are free) and counts toward the `contacts` budget. Without credits
(HTTP 402) the step stops and the rest wait for the next week.

Record what a real pitch showed:

```bash
uv run press-db mark-email name@outlet.fi --bounced --note "550 5.1.1, pitch 2026-12-08" --apply
uv run press-db mark-email name@outlet.fi --delivered --apply
```

Without `--apply` it only shows what it would record. `--bounced` removes the address (as
`invalid`); `--delivered` marks it `verified`, also when it comes back later. Only an
accept-all value of exactly "no" counts as verified.
- `press-db suppress name@outlet.fi --reason "asked not to be contacted"` adds an address to the
  suppression list. The export always applies it.

### Delete a person

```bash
uv run press-db delete-journalist 123 --reason "erasure request 2026-12-05"
```

This removes the journalist, their contacts, author links and review flags. Their articles stay,
anonymised (`anonymised = 1`, the name replaced with `[poistettu]` in stored bylines; a byline that still
waits for `match` is dropped whole). Their email
addresses go to the suppression list and a SHA-256 hash of their name blocks re-creation from
future bylines. Use `--no-suppress` only to clean up a misparsed name, never for a person's request:
it neither suppresses the addresses nor sweeps them from Gmail (the conversations' own tasks and
Gmail threads still go).

**The erasure refuses while outreach runs (VOL-58 D22).** If any outreach run (plan, mail, sync,
send, tally) is in progress, or the person has a send Gmail never confirmed (`sending` or
`uncertain`), `delete-journalist` changes nothing, says what blocks it (with the send's
Message-ID) and exits 2. For a run: wait for it to finish (or pause the press-db schedules
`press-db-weekly`, `outreach-mail`, `outreach-reviews` and `outreach-tally`, as in AGENTS.md,
"Release procedure for the press-db group") and run the command again. A run that crashed stays
"running" in `runs`. Before any `--force`, pause the same schedules, check that no outreach process
is running, then add `--force`; keep the schedules paused until the command exits.

Known limits (D22/D24/D25):

- `--force` skips both checks (D24). Before it, find each unconfirmed send the refusal names in
  Gmail Sent by its Message-ID and trash it by hand: after the erasure nothing points at it.
- A shared desk address (one another journalist still has) is not swept (D24): the clean-up does
  not trash its threads, `outreach sync` does not trash later mail from it, and an unconfirmed send
  to it stays in Gmail Sent. Find the erased person's messages there and trash them by hand.
- Mail from an erased address that Gmail puts in Spam after the erasure is not trashed; Gmail
  deletes spam after 30 days, and the erasure's sweep covers spam that was already there.
- A Task Buddy task created after the client timed out is missed by the clean-up, and a later
  run does not search for it again. The clean-up prints each marker whose search found nothing; after the next
  tick, search Task Buddy for that marker, rename a task found there to `Outreach: poistettu` (Task Buddy keeps
  a deleted task's title, and this one names the journalist), and only then delete it.
- Run one erasure or clean-up at a time.

Outreach conversations (VOL-58 D21): in the same database transaction the person's addresses go to
the suppression list and their conversations are anonymised (no person, address, task, Gmail or
Message-ID and no angle; kind, batch, outlet, dates and outcome stay for the tally; an open
conversation closes `deleted`, a send in doubt becomes `uncertain`). From that commit on no new
send, task or reply handoff starts for the person, and `outreach sync` trashes each later message
from the erased addresses (that message only, not its Gmail thread), also when an opt-out had
suppressed the address first; a shared desk address is the exception (see the D24 limit above). The transaction also records what is left to do outside press.db
(`erasure_leftovers`): the conversation tasks, their Gmail threads, and the person's addresses.
The command then does that work: each task is renamed `Outreach: poistettu` and deleted, each
Gmail thread goes to the trash (Gmail empties it after 30 days), and every thread from or to the
person's addresses, spam included, goes there too (an address another journalist also has, such
as a desk address, is left out). It prints what failed and exits 1 while anything is left. Then
run

```bash
uv run press-db erasure-cleanup
```

once more after the next `outreach-mail` tick (it catches mail that arrived or was sent
meanwhile), and again until it exits 0. Where outreach is not configured, the press.db part is
done and the rest waits for `erasure-cleanup` on the production worker.

## Journalist outreach (VOL-58)

Plan and cross-slice contracts: Task Buddy `tasks/VOL-58/`. One Task Buddy task per conversation
(Space `voltikka`, label `outreach`) carries a dossier (with `Last outbound angle:`, the angle of
the newest message we sent the journalist, which the agent must not repeat); the agent `press-outreach` drafts the email
and Seppo approves it. Settings: `outreach:` in `config/settings.yaml`.

```bash
uv run press-db outreach plan --reviews   # notice of last month's market review
uv run press-db outreach plan --pitches   # this ISO week's pitches
uv run press-db outreach mail             # sync, then send (the schedule's command; no send after a failed sync)
uv run press-db outreach sync             # read replies, opt-outs, bounces; follow-ups and closing
uv run press-db outreach send             # mail the approved drafts from the outreach mailbox
uv run press-db outreach tally            # monthly tally comment on the task "Outreach tally"
```

- `--reviews` runs on Helsinki days 1–10 only, and only once
  `<site_url>/markkinakatsaus/<last month>` answers 200 itself (no redirect). It selects up to 25
  eligible journalists by `topic_score_90d`. Batch `review:YYYY-MM`.
- `--pitches` selects up to 8 journalists with a relevant article published from 7 Helsinki days
  before today through today (eight Helsinki dates; nothing dated later), newest article first.
  Batch `pitch:YYYY-Www`.
- A batch is selected once: later runs only finish its tasks (a declined task still counts).
  Every run first settles the earlier batches of its kind that a failed run left without tasks:
  a task that was created after all is linked, any other row closes `expired`. At
  most one journalist per outlet, and none at an outlet that already had a first message this
  ISO week. The first-message rules (verified address, not suppressed or bounced, active, no open
  conversation, 30 days since the last first message for an engaged journalist and 90 days
  otherwise, no review notice after 2 unanswered first messages) are in
  `outreach.first_message_block`.
- `send` mails the newest `draft-N.md` of every task labelled `outreach` + `approved` and assigned
  to `OUTREACH_OWNER`, with the text as it is at send time. Right before sending, the task is read
  again: if `approved` is gone or the task is no longer Seppo's, or a journalist's message has
  arrived meanwhile, nothing is sent and nothing is commented (the next run decides again). An approval is for the draft Seppo saw: if a newer draft
  exists or the draft was edited after it was read, nothing is sent, `approved` is removed and one
  comment says `Approval removed (draft-N): the draft changed after approval; approve again to
  send.` Seppo adds `approved`; the worker
  removes it after the send, comments `Sent <kind> (draft-N) <time>` and sets the task waiting on
  the journalist. Not sent, with a comment saying why: a closed conversation, a malformed draft, a
  second follow-up (Seppo's own Gmail message after a first message counts as the follow-up), a
  first message or follow-up without the exact opt-out line (`outreach.opt_out_line`, with the
  full privacy URL), or a first-message rule that now
  blocks (that also closes the conversation), or a follow-up or answer to an address that is
  suppressed or bounced (that closes it too). Deferred, with one comment, and sent by a later run:
  the daily cap (15 sends per Helsinki day, Seppo's own Gmail messages included) or the outlet's
  first message of the ISO week, both counted on the date and week of the moment of the send. A journalist's message that is not answered yet makes the draft an
  answer, also when the journalist wrote first. Follow-ups and answers go in the Gmail thread with
  "Re: " and the subject of the message they reply to, read from Gmail (Gmail threads a message
  only when the subject matches), not the draft's `Subject:` line. If that message was deleted
  from Gmail, cannot be read from it or has a blank subject, an earlier one of the thread gives the
  subject; if none can,
  the send waits with a `Deferred (draft-N): the Gmail thread's subject could not be read` comment.
  A send is never repeated: a run that lost Gmail's answer leaves the message `sending`, and the
  next run looks it up by its Message-ID (found → sent; not found → the task waits on Seppo to
  check Gmail). It comments either way, but moves the task only when nothing newer happened (the
  sent draft is still the newest one, the label still on, no newer message, the conversation open); the run that finishes
  a trail an earlier run left open checks the same. A run that stops
  (Gmail or Task Buddy down, a send in doubt) exits non-zero. A task labelled `declined` closes
  its conversation when nothing was exchanged yet; after a sent message or a journalist's message,
  only the task goes done and the timing rules below close the conversation.
- `sync` reads the outreach mailbox (received mail, archived included, and sent mail since the
  last ok run, minus a 2-day overlap). Replies are matched by any Gmail thread of the conversation, delivery failures by the original Message-ID.
  The answer goes to the Gmail thread of the journalist's newest message. Mail to a conversation
  a merge closed goes to the one it was merged into. DMARC reports (the RFC 7489 subject, or a
  `dmarc` sender with a zip, gzip or XML attachment) are left in Gmail and never read as replies.
  An opt-out word ("ei kiitos", "poista", "älä lähetä", "unsubscribe") in the reply's own text
  (quotes excluded, also the quoted history of an HTML-only reply from Gmail or Outlook)
  suppresses the address and closes the conversation; a delivery failure (a report with
  `Action: failed`) marks the address invalid and closes it; a delay or success report and an
  out-of-office are recorded and change nothing. Any other
  reply, or a new message from a journalist we wrote to, takes `approved` off and goes to the
  agent with the reply's text in a comment (an `@name` in it notifies nobody). If a handoff that
  stopped halfway is finished later and the reply is no longer in Gmail, the comment says so and
  names the press.db message, and the task goes to Seppo instead. Seppo's own answers
  in Gmail are recorded as sent; after an opt-out the conversation stays closed as an opt-out. Every Gmail list is read to its last page. The agent's `opt-out`
  label is applied again by the next run when Task Buddy failed halfway.
  Seven days after a first message without a reply the task gets one `Follow-up request` comment
  and goes to the agent; a run that stops halfway is finished by the next one, without a second
  comment, and without taking the task back when the agent already wrote a newer draft. Conversations close 21 days after a silent first message (or 14 days after a
  follow-up), and 14 days after the last message of a replied one (also one the journalist started); a later
  reply reopens them.
  A conversation whose first draft was not approved within 14 days of opening closes as
  `expired` (an approved draft waiting on a send limit stays).
  Mail from unknown senders stays in Gmail unrecorded.
- `tally` posts one comment per complete Helsinki month (from the month of the first conversation
  through last month) on the standing task "Outreach tally" (label `outreach-tally`, assigned to
  `OUTREACH_OWNER`, created once): first messages, follow-ups, replies, opt-outs, bounces, and
  stories. A story is an article published that month by a journalist who got a first message in
  the 90 days before, whose text names Voltikka or whose content links to voltikka.fi; syndicated
  copies count once. A month is posted only after an ok sync and an article discovery that
  started after the month ended (ok, or failed only in the wider archive searches), an ok article fetch without failed articles or a limit after that
  discovery, and an ok `match` after that fetch (until then it waits, exit 0). Later daily runs do
  not move this. On day 10 of the next month it is posted anyway, with
  an `Incomplete: <reason>` line. Every comment says its counts are what press-db found when it
  was posted; later finds are not added. A month is posted once; a month
  missed while Task Buddy was down is posted by the next run.
- "Engaged" and the tally trust only what the text shows: `articles.voltikka_alias_match` (the
  `own_brand` alias in the text the model saw) or `articles.links_voltikka` (an `<a href>` to
  voltikka.fi or a subdomain in the article's content root; NULL when only the page head was
  read). The model's `mentions_voltikka` flag alone does not count.
- Without all of `OUTREACH_GMAIL_CLIENT_ID`, `OUTREACH_GMAIL_CLIENT_SECRET`,
  `OUTREACH_GMAIL_REFRESH_TOKEN`, `OUTREACH_SENDER`, `TASKBUDDY_URL`, `TASKBUDDY_TOKEN` and
  `OUTREACH_OWNER` every `outreach` command prints `skipped (not configured: …)` and exits 0.
- Task Buddy down: the run stops, the job ends `failed` (one Sentry Issue in production) and the
  next run continues where it stopped.
- `merge-journalists` moves the dropped person's conversations to the kept one; a batch both were
  in keeps both rows, the moved one as `<batch_key>#merged-t<its conversation id>` (task texts and
  edition links keep the original batch key). Each conversation keeps the task
  marker stored when it was opened, so its task is still found. When both had an open
  conversation, the newer stays open and the older closes `merged` (it records which one it was
  merged into, and mail in its Gmail thread goes there); the next sync comments on its task which
  task it was merged into and sets it done.
- A draft is a task document `draft-N.md` at the task's root (N = 1, 2, …, no leading zeros); copies
  in subfolders and names like `draft-02.md` are ignored.

### Outreach setup (U1, Seppo with the lead)

The press-db schedules run once the worker role is deployed and the group is applied (step 5),
and skip quietly while any variable is empty. Steps 1–4 were done on 2026-12-06 (AGENTS.md,
"Outreach mailbox"); they are kept here for a rebuild. To turn outreach on:

1. **Mailbox:** a Google Workspace user on `voltikka.fi` for outreach (for example
   `seppo.puusa@voltikka.fi`). DKIM on in the Workspace admin and its DNS TXT record published;
   a DMARC record `p=none` with reports to the mailbox. Check: a test mail's "Show original" says
   SPF, DKIM and DMARC PASS.
2. **Gmail OAuth:** an internal OAuth client (Google Cloud, consent screen "Internal") and a
   refresh token for that one user with scope `https://www.googleapis.com/auth/gmail.modify`.
3. **Task Buddy:** the runner `voltikka-outreach-worker` (Space `voltikka` only, read+write, not
   admin) and its token; the agent `press-outreach` and its skill exist.
4. **GCP secrets** (project `breezily-infra`, readable by `vps-deploy`), created with Seppo's own
   login:

   | Variable | Source |
   |---|---|
   | `OUTREACH_GMAIL_CLIENT_ID` | secret `voltikka-outreach-gmail-client-id` |
   | `OUTREACH_GMAIL_CLIENT_SECRET` | secret `voltikka-outreach-gmail-client-secret` |
   | `OUTREACH_GMAIL_REFRESH_TOKEN` | secret `voltikka-outreach-gmail-refresh-token` |
   | `TASKBUDDY_TOKEN` | secret `voltikka-taskbuddy-token` (runner `voltikka-outreach-worker`) |
   | `OUTREACH_SENDER` | plain env in `config/deploy.yml` (the mailbox address) |
   | `OUTREACH_OWNER` | plain env in `config/deploy.yml` (`seppo-puusa`) |
   | `TASKBUDDY_URL` | plain env in `config/deploy.yml` (`https://tasks.breezily.net`) |

   `.kamal/secrets` fetches the four secrets with all the others, so a missing one stops the deploy.
5. **Deploy the worker role and apply the schedules** as in [AGENTS.md](AGENTS.md), "Release procedure for the
   press-db group" (each step needs the user's approval; the rollback is there too).

**Check it is configured:** `kamal app exec --roles worker --reuse
'/opt/orchestration/.venv/bin/python -m press_db.cli outreach sync'` prints `outreach sync:
skipped (not configured: <names>)` while any variable is empty. Once all are set it reads the
mailbox and prints a job line: `outreach_sync: ok …` means the Gmail token works. Before the first
conversation it changes nothing (mail from unknown senders is left alone). The first `outreach
plan` run shows that the Task Buddy token works.

## Tests

```bash
uv run pytest
```
