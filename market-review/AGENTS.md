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

The CMS commands are JSON on stdin and stdout; fields and blocks: `echo '{}' | php artisan cms:schema`.
A private write stores something only with `--apply`; without it, it is a dry run with the same checks.
Save this script as `editions/<month>/work/review.sh` and run it one step at a time from `laravel/`
(`bash $E/work/review.sh import`). It stops at the first answer that is not `ok`. It shows the impact only of the
revision that you last saved and previewed, and it publishes only the impact whose digest was approved.

```bash
#!/usr/bin/env bash
set -euo pipefail
MONTH=2026-12
E=../market-review/editions/$MONTH
W=$E/work/cms   # the last good answer of each step; git ignores work/
ARTISAN="php artisan"
WHO='{"environment": "local", "actor": {"name": "Claude", "session": "<session>", "assignment": "VOL-…"}}'
mkdir -p "$W" "$E/site"

# cms "<command> [--apply]" <name>: the request is stdin, a good answer goes to $W/<name>.json, another one stops the
# script. A private write without --apply is a dry run ("applied": false), which is no good answer here.
cms() {
  $ARTISAN cms:$1 > "$W/answer.json" || true
  [ "$(jq -r '.ok and .applied != false' "$W/answer.json")" = true ] || { cat "$W/answer.json" >&2; return 1; }
  mv "$W/answer.json" "$W/$2.json"
}
b64() { base64 < "$1" | tr -d '\n'; }
saved() { jq -r ".data.$1" "$W/saved.json"; }
preview() { # an earlier preview is of another revision, so it goes first
  rm -f "$W/preview.json" "$W/preview.html"
  jq '.data | {id, revision}' "$W/saved.json" | cms preview preview
  jq -r .data.html "$W/preview.json" > "$W/preview.html"
  echo "Read $W/preview.html: revision $(saved revision) of $(saved id)"
}

case $1 in
payloads) # the three chart files; luvut.csv is written by hand
  python3 -I ../market-review/tools/site_payloads.py $MONTH "$E/$2" database/database.sqlite "$E/site" ;;
import) # changes no page; every broken rule comes back with its place
  jq -n --argjson who "$WHO" --arg month $MONTH --arg k1 "$(b64 "$E/site/kuva-1.json")" --arg k2 "$(b64 "$E/site/kuva-2.json")" \
    --arg k3 "$(b64 "$E/site/kuva-3.json")" --arg csv "$(b64 "$E/site/luvut.csv")" \
    '$who + {version: 1, month: $month, files: {"kuva-1.json": $k1, "kuva-2.json": $k2, "kuva-3.json": $k3, "luvut.csv": $csv}}' \
    | cms "review-import --apply" bundle
  jq .data "$W/bundle.json" ;;
draft) # the first save, private: review.json is the document with month and without bundle_id
  jq --argjson who "$WHO" --slurpfile b "$W/bundle.json" --arg request "review-$MONTH" \
    '$who + {type: "review", request_id: $request, document: (. + {bundle_id: $b[0].data.id})}' "$E/review.json" | cms "save --apply" saved
  preview ;;
change) # a jq filter on the stored document ('.' changes nothing); $bundle is the id of the last import
  jq -n --arg id "${ID:-$(saved id)}" '{$id}' | cms show show
  jq --argjson who "$WHO" --arg bundle "$(jq -r .data.id "$W/bundle.json" 2> /dev/null || true)" "\$who + {id: .data.id,
    expected_version: .data.version, document: (.data.document | ${2:-.})}" "$W/show.json" | cms "save --apply" saved
  preview ;;
impact) # read changes, blockers and notices; ask for the approval with the digest
  [ "$(jq -c '.data | [.id, .revision]' "$W/preview.json")" = "$(jq -c '.data | [.id, .revision]' "$W/saved.json")" ] \
    || { echo "Stop: your last save has no preview. Run change '.' and read it." >&2; exit 1; }
  jq '.data | {id, revision}' "$W/saved.json" | cms impact impact
  [ "$(jq .data.version "$W/impact.json")" = "$(saved version)" ] \
    || { rm "$W/impact.json"; echo "Stop: somebody saved after revision $(saved revision)." >&2; exit 1; }
  jq .data "$W/impact.json" ;;
publish) # publish <digest of the approval>: the digest covers the content, its version and revision, and every change
  jq -e --argjson who "$WHO" --arg approved "${2:?the approved digest}" '.data | select(.digest == $approved)
    | $who + {id, expected_version: .version, revision, impact_digest: .digest, authority: "publish"}' "$W/impact.json" \
    > "$W/publish.json" || { echo "Stop: this digest is not of the last impact. Run impact and ask again." >&2; exit 1; }
  cms publish published < "$W/publish.json"
  jq .data "$W/published.json" ;;
esac
```

1. `payloads consumer-outlook-2027-01.json`, then write `site/luvut.csv` (start from the previous month's file).
   The import needs: the header `tunnus,kuvaus,arvo,yksikko,lisatieto`; a `#` row with
   `https://voltikka.fi/markkinakatsaus/2026-12`; and the rows `spot_mean`, `spot_change_from_november`,
   `spot_change_from_december_2025` and `seller_set_price_index_change_december` (English month names: the month
   before, the same month a year before, the month itself). `spot_mean`, the index change and
   `seller_set_price_index` (optional) must agree with the charts. No EEX, JAO or NVE figure, also not in a comment.
2. `import`, then `draft`. Open the preview on a wide and on a 390 px screen.
3. `change '.teaser = "Uusi rivi etusivulle."'` for each change of the text: it starts from the stored document,
   so it keeps the work of others. Read the new preview.
4. `impact`, and `publish <digest>` after the approval. The request for approval names the content, the revision and
   the digest of the impact, and the approval is for that digest only. If somebody saved in between, both stop: run
   `change '.'`, read that preview, and ask again with the new digest.

- **Correction of a published figure:** correct the files, `import` (a new bundle), then
  `change '.bundle_id = $bundle | .corrections += [{"date": "2027-01-12", "text": "…"}]'` with the corrected text
  (the note says what was wrong, old and new value), `impact`, `publish <digest>`. Published notes stay word for word and come
  first; other data without a new note is refused. A correction of the text alone is not checked: add the note yourself.
- **In a later session** without `work/`: `echo '{"month": "2026-12"}' | php artisan cms:review-list` gives the
  imported bundles, also those of the admin panel (or run `import` again: the same files return the same bundle), and
  `echo '{"type": "review"}' | php artisan cms:list` gives the id for `ID=<id> bash $E/work/review.sh change '.'`. That
  saves the stored document again as a new revision, and gives the script its version and a preview to continue from.
- **Video:** upload the poster with `cms:media-upload --apply`, then put a `video` block (`poster_asset_id`, `youtube_id`,
  `uploaded_on`, `duration`, `duration_label`) first in `blocks`. It can come after the publication (steps 3 and 4).
- **What the November text became:** scoreboard = first `key_figures`; the main claim = `callout` style `stance`;
  "Neuvomme" = `callout` style `advice`; other boxes = `note` and `warning`; a home type = level 2 `heading` with `home`;
  bill comparison = `table` style `compare`; factors = `table` style `factors`; charts = `review_figure` 1 to 3; key figures =
  `key_figures` with a title (it gets the CSV link); method = `definitions` style `rows`; buttons = `links` style `actions`.
  A complete example with invented text: `laravel/tests/Fixtures/cms-review/review.json`. Never publish it.
- **Production** is the same script with `ARTISAN="ssh breezily-vps docker exec -i <web container> php artisan"` and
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
