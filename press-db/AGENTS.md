# press-db

Journalist database for Voltikka PR (VOL-51): discovers Finnish electricity-price news, extracts
bylines, and keeps journalists, their articles, quoted sources and professional contacts. Python
3.13 + uv, SQLite. Separate from the Laravel app on purpose: it holds personal data that must not
enter the site database or the local production snapshot. README.md has setup, jobs and commands.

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
- `config/`: settings, topic, outlets (research notes per outlet in `docs/outlets.md`).

## Decisions and constraints (do not change casually)

- **robots.txt is obeyed** for the honest user agent `VoltikkaPressBot`, except for outlets with
  `obey_robots: false` (the four Alma business titles; user decision 2026-12-06, VOL-51 option B).
  `ai_restricted` outlets, Alma included, send only page-head metadata to the LLM. Paywalls are
  never worked around. Any further loosening is the user's legal decision.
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
- **LLM reasoning is disabled** in OpenRouter calls: with reasoning on, the model can spend the
  token budget and return no JSON.
