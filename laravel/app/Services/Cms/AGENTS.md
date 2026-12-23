# Content management (VOL-62)

Articles, categories and monthly reviews as data. Agents are the main users (JSON Artisan commands);
Filament uses the same actions. Plan and architecture: Task Buddy, Space `voltikka`,
`tasks/VOL-62/plan.md` and `tasks/VOL-62/architecture.md`.

Built so far: content identity, revisions, history, compare, restore, the document schema, the
media library, publication with paths, redirects, category listings and sitemap, public pages, private
previews, the CLI operations for them, the first bundled articles (the song page and both contract
guides), the monthly market reviews with their data bundles, and editing in the admin panel
(`../../Filament/AGENTS.md`, "CMS").

## Files

- `ContentRepository`: the only way to read. `BundledContent`: initial content from files.
- `ContentWriter`: the lock, the version check, materialization, the new revision, paths and events.
  `Actions/`: the only writers (`CreateContent`, `SaveContent`, `RestoreRevision`, `PublishContent`,
  `UnpublishContent`).
- `Publication/`: `ImpactCalculator` computes the `Impact` of a publish or unpublish; `PublishedTree`
  derives paths; `TypePublicationChecks` is the one place for checks of one type (month, data and
  corrections of a review).
- `PublicContent`: a path → content, redirect or nothing; a content id → its public path (the resolver for
  `cms:` links). `ContentListing`: category and `/artikkeli` listings. `CmsSitemap`: sitemap entries.
- `NavigationLinks`: the paths of the articles that the top bar, the footer and the home page name.
- `Documents/DocumentSchema`: the one definition of types and blocks. `Field`: one typed field.
  `FieldValidator` walks the definitions; `DocumentValidator` adds the rules between fields.
  `Widgets`: the closed widget list.
- `References/`: checkers for ids in a document; `DocumentReferences` lists the contents it refers to. `Markdown/`: safe Markdown and the link policy.
- `Rendering/`: `ContentPage` (a document → its view and layout data), `ComposedBody` (flat blocks → page
  parts), `RenderContext` (links and images for this reader), `WidgetViews` and `GuideData` (live widgets),
  `TableCells`, `ListingPicture`, `PreviewRenderer`. Views: `../../../resources/views/cms/`.
- `ContentView`, `ContentSearch`, `ContentHistory`, `RevisionComparison`: the read operations.
- `Reviews/`: `BundleValidator`, `ReviewFacts` (a review document as an edition), `PublishedReviews` (read once a request).
  `Rendering/ReviewPage`: its page and preview. See "Market reviews".
- `CmsException` with the closed `CmsError` list; `Actor`.
- `../../Models/Cms/`, `../../Console/Commands/Cms/` (base `CmsCommand`), `../../../config/cms.php`.

## Decisions that must not change casually

- **One lock.** Every mutation runs in `ContentWriter::locked()`: the first statement of its
  transaction locks the one `cms_state` row. Keep the order. On MySQL (REPEATABLE READ) the first plain
  read fixes the snapshot, so a read before the lock could see the state before the previous writer.
  The row is made outside the transaction, because an ignored duplicate insert takes a shared lock and
  two writers that upgrade it deadlock. The volume is tiny; one lock removes every cross-content race.
- **Expected version on every change of existing content.** `version` rises by 1 on every mutation of a
  content, also on publish and unpublish. `forUpdate()` compares inside the lock. SQLite has no row
  locks, so the tests prove the refusal with versions; on 2026-12-23 eight parallel processes on
  MySQL 9.7 gave one save and seven `version_conflict`.
- **Revisions and events are append-only.** The models refuse updates and deletes, also quiet ones.
  Content and path rows are never deleted. Each revision is a complete document.
- **History order comes from `version`**, which revisions and events both store, not from the time:
  a save and its publication can have the same second. For one version a save comes before its event.
  A new event must store the content version after its mutation.
- **Bundled content** (`resources/cms/bundled/*.json`) counts as published, version 1, revision 1, and
  needs no seeding and no production write. The first mutation stores its row, revision, event and paths
  in the same transaction. After that **the database row always wins**: unpublishing must never bring
  the file back. So a later change of the file does not reach a stored content.
- **A document is stored only in the form that `DocumentValidator` returns**: schema key order, no
  optional nulls, optional lists as `[]`. Comparison depends on it. The
  column is `longText`, not `json`, because MySQL reorders the keys of a JSON column.
- **Limit: 512 KiB for one encoded document**, 300 blocks, and a limit for each field. A longer value is
  refused with a message, never cut.
- **Unknown means refused.** An unknown field, block type, widget, link form or reference kind is an
  error. A reference kind without a registered checker is refused
  too. A new slice registers its checker in `AppServiceProvider` (`ReferenceCheckers`).
- **Widgets take no input** and appear at most once. Add an id to `Widgets` only together with its
  component. Categories and reviews take no widgets; a published review is frozen.
- **Markdown is an allow-list of elements** (paragraphs, lists, quotes, bold, emphasis, links).
  Headings and images have their own blocks, so that the section list, anchors and alt text work.
  `LinkPolicy` is an allow-list of link forms. Rendering applies both again and does not trust an
  earlier validation: a refused element keeps its text and links, and a block becomes a paragraph. `\r\n` in
  Markdown is stored as `\n`, from the CLI as from the panel. A managed link is `cms:<content-id>`, optionally with `#anchor`; the renderer
  gives a resolver, and a link without a public target keeps only its text.
- **A restore makes a new working revision** and never changes published state or paths. It validates
  again, because the schema or a referenced content can have changed.
- **A repeated create** (same `request_id`) returns the first result with version 1, not the current
  version, so that a caller cannot overwrite a later change that it has not read. The same request means
  the same submitted type and document: `cms_revisions.request_digest` holds their SHA-256, independent of
  key order. Do not compare the stored document: the validation copies alt texts from the media library, and
  those can change before the retry. A `request_id` is lowercase, because MySQL ignores case and SQLite does
  not; `CreateContent` lowercases the one of the panel.
- Ids are lowercase (generated ULIDs too). Bundled ids start with their type, so they cannot equal a ULID.
- A draft can refer to another draft. Category cycles, slug and month collisions and the public state of
  references are publication checks: they need the current paths, which a save does not decide.
- **One publication operation.** First publication, correction, restored revision and move are the same
  `PublishContent`; the paths follow from the document. The caller sends the digest of the impact that it
  read. The action computes the impact again inside the lock and refuses any difference with
  `impact_changed`. The digest covers every affected id with paths and version, the blockers and the
  notices, so also a private save of a moved article makes it stale. On 2026-12-23 eight parallel
  publications for one path on MySQL 9.7 gave one success and seven `impact_changed`.
- **Paths come from published documents only**: slugs of the published ancestors and of the content.
  Drafts never change a path. A fixed path (guides, from the bundled file only) wins over the tree. A move
  writes a `moved` event and a new version for each descendant, never a revision.
- **A category that a page needs must be public**: parent, primary and secondary. So the ancestors of a
  public content are always public, and unpublishing a category with public content below it is refused
  (also with a fixed-path article that has it as primary category). So is one that a public article has as
  secondary category (`is_public_secondary_category`; the published revision counts, not a draft). Links and featured articles can be
  private: links then show only their text, and the impact names them as notices.
- **A path belongs to one content forever**, also after a move or an unpublish. A former path resolves to
  the current path of its content, so each redirect is one step after every number of moves. An unpublished
  content answers 404 on all its paths. Moving back uses the old row again; therefore the 301 is `no-cache`,
  because a browser that kept the earlier redirect would loop.
- **Reserved paths are asked from the router**: the route that answers a new path must be `cms.content`
  (`market-review.show` for a review). A new page below `/artikkeli` needs its route before `cms.content`.
- **A publication has no after-commit work.** Listings read the database, and `/sitemap.xml`
  (`SitemapController`) compares the stored `tree_version` on read. It deletes no cache and never touches a
  pricing cache. If a later slice adds after-commit work, its failure must be a warning in the result, not a
  failed command: the publication is already public.
- **Accepted limit:** the other public pages stay cacheable (`SetPublicCacheHeaders`: 5 minutes in a browser), so a returning
  visitor can see a menu link to an article that was just unpublished; the link then answers 404. Cloudflare does not store
  this HTML (`cf-cache-status: DYNAMIC`, 2026-12-23). If it ever does, this limit needs a new decision.
- Newest first means `published_on`, else the first publication. A correction does not move an article up.
  Sitemap `lastmod` is the last publication date or the later `reviewed_on`; a move of the category does not change it.
- When a deploy changes a bundled file, raise `SitemapService::CACHE_KEY`: `tree_version` does not see files.
- Every `cms_*` table is outside the local production sync (`DevelopmentDatabase`), by prefix.

## Bundled articles

`article-vartti-kerrallaan` (`/artikkeli/vartti-kerrallaan`; `aliases` keeps `/vartti-kerrallaan` as one 301),
`article-kannattaako-porssisahko` and `article-kannattaako-maaraaikainen` (`fixed_path` under `/sahkosopimus/`).
They replaced three Livewire pages on 2026-12-23. Text and look are the same, and the guides kept their
addresses.

- **A link in the shell uses `NavigationLinks`**, never a written address: it follows a move and disappears
  with an unpublish. Text in other CMS documents uses `cms:<id>`.
- The three old addresses have their own routes in `routes/web.php`, all to `ContentPageController`, without
  session middleware. A new fixed path or alias outside `/artikkeli` needs such a route.
- The three articles have no category. `CmsShippedArticlesTest` proves that every bundled file is valid and in
  its stored form, and holds the title, description, headings and links of each page.

## Rendering

- **One renderer.** The public page, the admin preview and `cms:preview` use the same views, with one view
  for each block type (`resources/views/cms/blocks/<type>.blade.php`). Only `RenderContext` knows who reads:
  it decides where a `cms:` link leads and which address an image has. A block view never asks the database.
- **The document is flat; `ComposedBody` makes the page**: a section from each level 2 heading, the drop-cap
  opening, the full-width scoreboard, the section list, and the feedback question before a last link row.
  The document holds no layout, so a moved block keeps its data and look (tested).
- **A widget reads live data; everything else is the revision.** The guide widgets share the partials of the
  old guides (`resources/views/guides/`, variables in `app/Support/Guides/`), and `GuideData` reads the
  source once for a page. The chart widgets are the Livewire components of the guides; the routes have no
  session and the components need none.
- **One step can be live** (`steps`, item field `live`): `Widgets::STEP` lists the choices and
  `WidgetViews::step()` gives title and text. The spot guide needs its conclusion inside the step list.
- **Freshness for search engines** (`ContentPage`): `dateModified` is `reviewed_on`, else the publication.
  A page with live widgets but without a market date gets the day of reading. The fixed-term widgets give a
  market date: it goes to `temporalCoverage` and the hero, and `dateModified` stays editorial.
- **A page states the date of the data that it shows.** Each fixed-term widget names its dataset in
  `WidgetViews::VIEWS` (`date`); `marketDate()` takes the newest of those on the page. A new widget with
  market data needs this key.
- **The facts of a video poster have one source**, `picture` from `RenderContext::video()` (src, srcset, width,
  height). Only the frozen October and November 2026 reviews use fixed sizes, and their HTML must not change.
- A numbered list keeps its first number through an inline `counter-reset`, because the site draws the
  numbers with a CSS counter.
- `breadcrumb` is a short name for the last crumb. An article with a `fixed_path` under `/sahkosopimus/` has
  the parent crumb Sähkösopimukset, others Artikkelit.
- `style` of `definitions` (`notes`, `rows`) and of `links` (`row`, `actions`) changes only the look.
  `comparison` is always two columns with the picture and colour of a pricing category.
- **The look of a table follows its text**, because the document holds only text. The rules are in the note
  of `style` in `cms:schema`; `TableCells` applies them.
- The styles are those of the long-read pages (`vk-lr-*`), plus `resources/css/redesign-cms.css`.
- A page with a `lyrics` block has no methodology byline. With `recording` and a video it is a
  `MusicRecording` for search engines, otherwise an `Article` (and a `VideoObject` for a video).
- **A preview is one self-contained HTML string** (`PreviewRenderer`): it opens from disk and loads nothing.
  Styles and scripts are inline (`App\Support\PageAssets`), site pictures and private images are data URIs,
  and a closed content security policy enforces it. So a preview has system fonts, no GTM, consent banner,
  analytics, Preferred Sources script or YouTube player (only the poster), and `cms:preview` lists that in
  `not_shown` and the live widgets in `live`. A link to unpublished content is marked and leads to
  its admin preview. A new part that loads a file must go through `PageAssets`, `selfContained()` or
  `PreviewRenderer::embed()`; the test looks for every external address. A script entry must build to one file
  without imports.
- **A preview has a picture limit: 10 MB of files, each use counted** (`PreviewRenderer::MAX_PICTURE_BYTES`).
  While the views render, a picture has only an `embed:` address; `withPictures()` adds up the sizes and loads
  the files last. Above the limit `cms:preview` answers `validation_failed` and the panel a plain 422 with the
  same message. Measured at 128 MB of memory with all widgets: 10 MB peaks at 106 MB in the CLI and 90 MB in
  the panel; the CLI fails at 16 MB and the panel at 20 MB. Measure again before you raise it.
- To add a block: `DocumentSchema`, a view with its name, `CmsRenderingTest`. To add a widget: `Widgets`
  (with the heading ids that it brings), `WidgetViews`, and its text for `live`. Block styles: `cms:schema`. Tests compare the lists.
- Local pages load GTM if `.env` has `GTM_CONTAINER_ID`. Start a server for page checks with it empty.

## Market reviews

One review is a document (`type: review`) and one row of `cms_review_bundles` with the exact bytes of its four
files: `kuva-1.json` to `kuva-3.json` and `luvut.csv`. How an edition is made, with commands: `../../../../market-review/AGENTS.md`.

- **An import changes no page.** The document names its bundle in `bundle_id`, and only a publication makes the
  text, figures and CSV public, all together. The same files of the same month return the stored bundle
  (`repeated`). Bundles are never changed or deleted: old revisions need them.
- **The files are base64 in the request**, so the stored bytes are exact (also the BOM of the CSV), and the
  public CSV is the imported file.
- **`BundleValidator` mirrors `market-review/tools/site_payloads.py`**: change both together. It checks days,
  months, labels and lengths against the month, the number lists, the fixed colours and labels, and the month
  keys and source comment of the CSV. Figures must agree: `price_mean` with the days weighted by their hours
  (tolerance 0.01), `spot_mean` with `price_mean`, and `seller_set_price_index_change_<month>` and the optional
  `seller_set_price_index` with the lead line, rounded to the decimals of the row. An index value is above zero or null.
  A missing first or last day skips that comparison; a lead line without a value in the review month is refused. The words EEX, JAO, NVE and futures (futuuri) are refused in
  every CSV record, comments too, and in the titles of figure 1. That is a guard against a slip, not a licence
  check: a value without the word gets through. The October and November files pass every rule (tested).
- **A draft takes only data of its own month** (`DocumentValidator`, at `bundle_id`), so a preview cannot show
  another month. The publication validates again.
- **Published notes are append-only.** `TypePublicationChecks` compares with the last published revision, also
  after an unpublish and for a restored revision: its `corrections` must be the exact start of the new list
  (`correction_removed`), and another bundle needs a note that is not equal to an earlier one
  (`correction_missing`). The check does not see a changed figure in the text. The page shows the notes.
- `ReviewBundles` is the one reader of the imported data for a choice: `cms:review-list` and the panel.
- **A review keeps its month after its first publication**, and a month of `config/market_reviews.php` cannot
  be published here: `/markkinakatsaus/YYYY-MM` has one owner.
- `App\Support\MarketReviews` is the one reader. The menu asks `exist()`, which does not touch the database while
  a public edition is in the config.
- Both sources share the page shell (`livewire/market-review.blade.php`), the components `x-market-review.*` and the
  figures in `resources/views/market-reviews/figures/`. A change there can change October and November: `CmsReviewTest`
  pins their article by hash. A deliberate change of a shared part updates the hash and says so.
- `ReviewPage` places three things by their order: the first video goes above the text, a first `key_figures` is the
  scoreboard, and the next one with a title gets the CSV link. Without such a list the link has its own line.
- The synthetic edition of the tests (`tests/Fixtures/cms-review/`, `BuildsReviewBundles`) is never bundled or published.

## Media

`Media/`: `AssetRepository` (the only reader, and the only one that stores a file), `ImageProcessor`, `BundledAssets`, `AssetReferences`,
`AssetMetadata`, `AssetView`. Writers: `Actions/UploadAsset`, `Actions/UpdateAsset`. Public files:
`app/Http/Controllers/Cms/MediaController.php`.

- **Files are rows** (`cms_asset_variants.data`, base64 in a MEDIUMTEXT), so the database backup holds them.
  A binary column would need `rawColumn` (`binary()` is a 64 KiB BLOB on MySQL), which
  `scripts/check-release-migrations.sh` refuses. Only `AssetRepository` knows the base64: `storeVariant()` encodes,
  `bytes()` decodes. `bytes`, `sha256` and the limit of 4 MiB are those of the real file; the largest is 5,592,408
  characters in the column, below its 16,777,215 and the `max_allowed_packet` of 256 MB (`config/deploy.yml`).
- **A damaged file is an error, never a broken picture**: `bytes()` compares the SHA-256 on every read and throws.
- **The upload itself is not stored.** Each variant is encoded again from the pixels, after the EXIF
  rotation, so no metadata or foreign bytes get through. Colour profiles are dropped too: use sRGB files.
  Variants: WebP at 1280 and 960 px, never enlarged (a smaller image has one variant at its own width),
  and `social`, a cropped 1200 × 630 JPEG, only from a source of at least that size. `social_image` takes
  only an asset with that variant (reference kind `social_asset`).
- **The header is checked before the decode** (kind, 24 megapixels, 10,000 px a side), because a small file
  can decode to a huge bitmap. The processor raises the memory limit to 512 MB for its process.
- The SHA-256 of the upload is unique: the same file returns the existing asset (`repeated: true`) with its
  own metadata. Files never change and nothing is deleted, because an old revision can need them.
- **A library edit never changes a page.** `DocumentValidator` copies the default alt text into an image
  block that has none (unless it is `decorative`), so a revision holds its complete text and the renderer
  needs no fallback. The caption of an asset is only a suggestion; a page shows only the block's caption.
- `ContentWriter` writes `cms_revision_assets` for every stored revision. `AssetReferences` finds the
  fields by the name suffix `asset_id`; a new asset field must keep it (tested).
- **`/media/{asset}/{variant}.webp|jpg` answers only while a published revision refers to the asset**
  (`cms_contents.published_revision_id`), and otherwise the same 404 as for an unknown id. `private,
  no-cache` with an ETag: each use asks again and Cloudflare keeps no copy, so a file is gone at once after
  its last published use. Do not add a long max-age.
- Rendering: `CmsAsset::pictures()` (widest first: src and srcset), `social()`, `CmsAssetVariant::url()`.
  A preview uses `AssetRepository::dataUri()`, because the public address of a private file is a 404.
- **Bundled assets** (`resources/cms/bundled/media/assets.json`) give bundled content its existing files
  under `public/`. The id starts with `asset-`; `url()` is the static address, so the page keeps its image
  URLs, and the file is always public. They have no rows and cannot be edited. The file states size and
  hash of each variant; a test compares them with the files.

## CLI

One command for each operation. The request is one JSON object on stdin, the result is one JSON object
on stdout: `{"ok":true,"data":{…}}`, or `{"ok":false,"error":{"code","message","fields","details"}}`
with exit 1. `fields` maps a field path to a message; `details` holds facts such as `current_version`.
Start with `cms:schema`: it prints every operation with its request fields, every document type and
block, the widgets, rules, limits and error codes, from the definitions that the validator uses.

| Command | Request |
|---|---|
| `cms:schema` | none |
| `cms:list` | `type?`, `state?` (draft, published, unpublished), `query?`, `limit?` |
| `cms:show` | `id`, `revision?` (number, `working`, `published`) |
| `cms:save --apply` | create: `type`, `document`, `request_id?`; save: `id`, `expected_version`, `document` |
| `cms:history` | `id` |
| `cms:compare` | `id`, `from`, `to` |
| `cms:restore --apply` | `id`, `revision`, `expected_version` |
| `cms:preview` | `id`, `revision?` (number, `working`, `published`); returns `html`, `live`, `not_shown` |
| `cms:impact` | `id`, `operation?` (publish, unpublish), `revision?` |
| `cms:publish` | `id`, `expected_version`, `impact_digest`, `revision?`, `authority` |
| `cms:unpublish` | `id`, `expected_version`, `impact_digest`, `authority` |
| `cms:review-import --apply` | `version` (1), `month`, `files` (the four files in base64); returns the bundle `id` for `bundle_id` |
| `cms:review-list` | `month?`; the imported data, newest first, without the files |
| `cms:media-upload --apply` | `file` (base64), `title`, `alt`, `caption?` |
| `cms:media-list` | `query?`, `limit?` |
| `cms:media-show` | `id` (also returns `public` and `used_by`) |
| `cms:media-update --apply` | `id`, `expected_version`, `title`, `alt`, `caption?` (replaces all three) |
| `cms:media-download` | `id`, `variant?` (returns `file` in base64) |

Every write also needs `actor {name, session, assignment}` and `environment`, which must equal the
environment of the application. A command with `ACCESS = PUBLISH` needs `authority: "publish"` too. These
are auditable statements of a trusted operator, not proof of identity; the shell access is the
protection. There is no public write endpoint.

**A write is a dry run by default** (the rule of `.greptile/config.json` for every writing command). `cms:save`, `cms:restore`, `cms:review-import`,
`cms:media-upload` and `cms:media-update` store something only with `--apply`. Without it they run in full inside
a transaction that is rolled back (`ContentWriter::dryRun()`): the same checks and errors, then
`{"ok":true,"applied":false,"message":…,"would_return":{…}}`. The ids in `would_return` do not exist, so it is not
called `data`. A stored write answers `"applied":true` with `data`. `cms:publish` and `cms:unpublish` have no
`--apply`: their dry run is `cms:impact`, and its digest with `authority` is the gate. An action that a write
command calls must therefore keep all its effects in the database (no file, cache or job).

```bash
cd laravel
echo '{}' | php artisan cms:schema
cat > /tmp/create.json <<'JSON'
{"environment": "local", "actor": {"name": "Claude", "session": "<session>", "assignment": "VOL-…"},
 "type": "article", "request_id": "vol-xx-draft-1",
 "document": {"title": "…", "lead": "…", "slug": "esimerkki", "seo_title": "…", "seo_description": "…",
   "blocks": [{"id": "intro", "type": "prose", "markdown": "Teksti ja [linkki](/spot-price)."}]}}
JSON
php artisan cms:save < /tmp/create.json          # dry run: every error, nothing stored
php artisan cms:save --apply < /tmp/create.json  # → id, version 1
echo '{"id": "<id>"}' | php artisan cms:show     # change the document, then save it with expected_version
echo '{"id": "<id>", "from": 1, "to": "working"}' | php artisan cms:compare
echo '{"id": "<id>"}' | php artisan cms:history
echo '{"id": "<id>"}' | php artisan cms:preview | jq -r .data.html > /tmp/preview.html   # open it in a browser
echo '{"id": "<id>"}' | php artisan cms:impact    # read changes, blockers and notices; keep the digest
# Only when the assignment authorizes this publication. The request has the declarations as above and
# {"id": "<id>", "expected_version": 1, "impact_digest": "<digest>", "authority": "publish"}.
php artisan cms:publish < /tmp/publish.json       # → url, version, changes
# An image without base64: stdin is the file, the JSON is an option.
php artisan cms:media-upload --apply --stdin-binary < kuva.png --request='{"environment": "local",
 "actor": {"name": "Claude", "session": "<session>", "assignment": "VOL-…"}, "title": "Kettu", "alt": "Kettu lukee mittaria"}'
```

Deployed application: `ssh breezily-vps docker exec -i <web container> php artisan cms:show < request.json`
(`-i` passes stdin). **Any production write, also a private draft, needs an assignment that names
production, the content and the write.** Without it, stop before the command. Nothing here grants a
standing production authorization.

A new command extends `CmsCommand`: declare `ACCESS`, `fields()` and `perform()`. The base validates the
request, gives a private write its `--apply` and its dry run, checks the declarations, turns every exception into JSON (an unexpected one without its message)
and prints without console styling. A failed write is reported without document text: SQL bindings, stack
arguments, request bodies and the breadcrumbs of Livewire and command lines are off (`../../../AGENTS.md`,
"Reported exceptions carry no values"). Never put document text into an exception message or a log context. `perform()` calls an action; it holds no rule of its own. The panel
must offer the same operation (`CmsParityTest`).

## Tests

`tests/Feature/Cms/` (commands through real stdin and database, documents), `tests/Unit/Cms/`,
`tests/Concerns/RunsCmsCommands.php`, bundled fixture `tests/Fixtures/cms-bundled/`.
They also pass on MySQL 9.7 (2026-12-23). Keep them independent of the driver: MySQL reorders the keys of a JSON column
(`actor`, `details`) and quotes names with backticks, and SQLite reads an unknown quoted column in a `where` as text, so a
wrong column name finds nothing there and does not fail.
