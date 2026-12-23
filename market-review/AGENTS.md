# market-review/ — Voltikan sähkömarkkinakatsaus (monthly)

The monthly electricity market review is a recurring product, not a one-off task, so it has its
own top-level folder (user decision 2026-11-06; it was `tasks/monthly-market-review/`). Read the
root `AGENTS.md` first: the site-wide "Writing rules for public copy" apply to every edition.

## Folder layout

| Path | What it is |
|---|---|
| `spec.md`, `data-inventory.md` | What the review contains and every data source with its frequency and gaps |
| `decisions.md` | Method, copy and design decisions with reasons, newest last. Read it before an edition. Entries before 2026-11-06 say `prototype/...`; that is now `tools/` and `editions/` |
| `tasks.json` | Open and done work (same format as `tasks/`) |
| `video.md` | The review video (made in `videos/monthly-market-review/`) |
| `tools/` | Scripts for an edition, with `tools/README.md` (commands). Run them from `tools/` |
| `editions/<YYYY-MM>/` | One folder per review month: the draft (`<month>-katsaus.md`), the frozen figures (`metrics-*.json`, `drivers-*.json`, `consumer-*.json`) and draft SVG charts. The consumer files carry the forecast month in their name (October 2026 → `consumer-outlook-2026-11.json`) |
| `editions/<YYYY-MM>/site/` | From December 2026: the data files of the site page (`kuva-1.json` to `kuva-3.json`, `luvut.csv`), the source of the CMS import |
| `editions/<YYYY-MM>/video/` | The edition's video sources (git): `script.mjs` (voice lines, variants, YouTube text), scene HTML, `data.js`, `timeline/`. The shared engine is `videos/monthly-market-review/` |
| `editions/<YYYY-MM>/work/` | Work files of the edition (not in git): voice takes, voice tracks, renders, stills, archived versions, storyboard images |
| `editions/<YYYY-MM>/final/` | The files to publish: the review video and its Shorts (`final/shorts/`) with `.srt`, title, description and thumbnail. Text files are in git, media are not (`.gitignore`) |

The public page is in Laravel, not here. **From December 2026 an edition is a CMS review** (VOL-62): a
document and a data bundle in the database, published without a deploy. October and November 2026 stay
in the code: `laravel/config/market_reviews.php`, `laravel/resources/views/market-reviews/<month>.blade.php`
and `laravel/resources/market-reviews/<month>/`. Do not add an edition there. See `laravel/AGENTS.md`,
"Monthly market review page", and `laravel/app/Services/Cms/AGENTS.md`, "Market reviews".

## Each month (short)

1. Data: run the collectors' backfills if needed, then sync the local database
   (`scripts/sync-production-database.sh`).
2. Figures: `tools/compute.py`, `tools/drivers.py`, the consumer layer (`consumer_inputs.py` →
   `run_consumer.php` → `consumer_results.py`, `consumer_outlook.py`) into `editions/<month>/`.
3. Draft: `editions/<month>/<month>-katsaus.md`. Mark real data problems ⟦TARKISTA⟧ and resolve
   them before publication.
4. Page: chart JSON with `tools/site_payloads.py` into `editions/<month>/site/` (it refuses to
   overwrite; `--force` only before publication), and `luvut.csv` beside it (start from the previous
   month's file; no EEX futures values). Import them and save the text as a private CMS draft: next section.
5. Video and Shorts: `editions/<month>/video/` → `final/` with the engine in `videos/monthly-market-review/` (see its `AGENTS.md`).
6. Publish the CMS review with approval: next section. The home page row, the menu link, the archive and
   the sitemap change to the new edition by themselves. No deploy.

## The site page of an edition (CMS, from December 2026)

The commands are JSON on stdin and stdout. This sequence is for December 2026 in a local database with the
CMS tables. Fields and blocks: `echo '{}' | php artisan cms:schema`.

```bash
cd laravel
E=../market-review/editions/2026-12; W=$(mktemp -d)
WHO='{"environment": "local", "actor": {"name": "Claude", "session": "<session>", "assignment": "VOL-…"}}'
b64() { base64 < "$1" | tr -d '\n'; }

# 1. The data files. Write luvut.csv by hand; its source comment and month keys must name this month.
mkdir -p $E/site
python3 -I ../market-review/tools/site_payloads.py 2026-12 $E/consumer-outlook-2027-01.json database/database.sqlite $E/site

# 2. Store them. This changes no page. Every broken rule comes back with its place.
jq -n --argjson who "$WHO" --arg k1 "$(b64 $E/site/kuva-1.json)" --arg k2 "$(b64 $E/site/kuva-2.json)" \
  --arg k3 "$(b64 $E/site/kuva-3.json)" --arg csv "$(b64 $E/site/luvut.csv)" \
  '$who + {version: 1, month: "2026-12", files: {"kuva-1.json": $k1, "kuva-2.json": $k2, "kuva-3.json": $k3, "luvut.csv": $csv}}' \
  | php artisan cms:review-import | tee $W/bundle.json

# 3. Save the text as a private draft. review.json is the document without bundle_id.
jq --argjson who "$WHO" --slurpfile b $W/bundle.json \
  '$who + {type: "review", request_id: "review-2026-12", document: (. + {bundle_id: $b[0].data.id})}' $E/review.json \
  | php artisan cms:save | tee $W/saved.json
ID=$(jq -r .data.id $W/saved.json)

# 4. Read the page: open the file in a browser, on a wide and on a 390 px screen.
echo "{\"id\": \"$ID\"}" | php artisan cms:preview | jq -r .data.html > $W/preview.html

# 5. A change of the text: always from the stored document, with its version.
echo "{\"id\": \"$ID\"}" | php artisan cms:show > $W/show.json
jq --argjson who "$WHO" '$who + {id: .data.id, expected_version: .data.version,
  document: (.data.document | .teaser = "Uusi rivi etusivulle.")}' $W/show.json | php artisan cms:save

# 6. Publish. Only with an approval of this publication. Read changes, blockers and notices first.
echo "{\"id\": \"$ID\"}" | php artisan cms:impact | tee $W/impact.json
jq --argjson who "$WHO" '$who + {id: .data.id, expected_version: .data.version, impact_digest: .data.digest,
  authority: "publish"}' $W/impact.json | php artisan cms:publish
```

- **Correction of a published figure:** correct the files, import them again (step 2: a new bundle), and save
  the stored document (step 5) with the new `bundle_id`, the corrected text and one more entry in
  `corrections` (`{"date": "2027-01-12", "text": "…"}`: what was wrong, old and new value). Then step 6.
  Without the new note the publication is refused. The page shows the notes. A correction of the text alone
  is not checked: add the note yourself when a figure changes.
- **Video:** upload the poster with `cms:media-upload`, then put a `video` block (`poster_asset_id`, `youtube_id`,
  `uploaded_on`, `duration`, `duration_label`) first in `blocks`. It can come after the publication (step 5 and 6).
- **What the November text became:** scoreboard = first `key_figures`; the main claim = `callout` style `stance`;
  "Neuvomme" = `callout` style `advice`; other boxes = `note` and `warning`; a home type = level 2 `heading` with `home`;
  bill comparison = `table` style `compare`; factors = `table` style `factors`; charts = `review_figure` 1 to 3; key figures =
  `key_figures` with a title (it gets the CSV link); method = `definitions` style `rows`; buttons = `links` style `actions`.
  A complete example with invented text: `laravel/tests/Fixtures/cms-review/review.json`. Never publish it.
- **Production** is the same through `ssh breezily-vps docker exec -i <web container> php artisan …` with
  `"environment": "production"`. Also an import or a private draft is a production write: it needs an
  assignment that names it, and the publication needs its own approval.

## Rules that are easy to get wrong

- A monthly change runs from the last day of the previous month to the last day of the month,
  from stored values; round only the result (2026-11-06).
- Published figures are frozen: the page never reads live data. Correct a published figure
  only with a dated note.
- Spot vs fixed is cost against certainty; compare long fixed contracts over their full term.
- Name a winner only at a known normal price (promotions without a known normal price are out)
  and only for household contracts available nationally.
- EEX/JAO: quote only a few values with source and date; no tables, curves or CSV of them.
- Never mention Energiavirasto in public copy.
