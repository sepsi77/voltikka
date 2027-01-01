# Private Filament administration

This subtree contains the private `/admin` panel. Read `../../AGENTS.md` and `../Services/Analytics/AGENTS.md` first.

## Access

The panel uses the existing `App\Models\User` model. `User::canAccessPanel()` permits only the `admin` panel and only when `users.is_admin` is true. The database default is false. A valid email and password do not give access to a non-admin user.

The panel has login and logout. It has no public registration route. Do not create an admin user in a migration, seeder, deployment command, or normal release process.

Admin provisioning is an explicit operational data change:

1. Get approval for the target environment.
2. Run `php artisan make:filament-user` in that environment. Use its hidden password prompt.
3. Run `php artisan tinker` in the same environment.
4. Find the exact user by email, set `$user->is_admin = true`, and call `$user->save()`.
5. Confirm access, then end the shell session.

A production user create, role grant, or role removal is a production mutation. It always needs separate confirmation. Never put a password on a command line or in shell history.

## Contract-order-click resource

`Resources/ContractOrderClicks/ContractOrderClickResource.php` has only an index page. Its create, edit, delete, force-delete, restore, replicate, and reorder authorization methods all return false.

`Tables/ContractOrderClicksTable.php` has no record actions or toolbar actions. It is newest first and uses database pagination. Native pagination shows the count for the selected result set. Search covers company, contract name, and contract ID. Native filters cover date range, company, contract, source, medium, campaign, and CTA location. String filters use exact text input instead of loading every distinct value from the indefinitely retained event table.

The list page has one non-mutating header action, `Vie kaikki CSV-tiedostoon`. It uses the panel-authenticated `filament.admin.contract-order-clicks.export` route and `Exports/ContractOrderClickCsvExport.php`. The response streams all stored rows in bounded chunks, reads the table column list at request time, and writes every column. The response is private and not cacheable. Do not change it to a public route or limit it to the visible pagination page.

Do not add create, edit, view-with-mutation, delete, bulk delete, restore, relation-manager mutation, import, or inline editable actions to this analytics resource. Analytics rows are evidence and are read-only in the panel.

## Page-feedback resource

`Resources/PageFeedback/PageFeedbackResource.php` follows the same read-only rules as the click resource: only an index page, every mutation authorization returns false. `Tables/PageFeedbackTable.php` shows reason and goal labels from `PageFeedbackCatalog` with the free text as the description, shows the session source, medium and landing page (campaign is a hidden column), and filters by date, page type, vote, reason, goal and "has text". The header action `Vie kaikki CSV-tiedostoon` uses `filament.admin.page-feedback.export` (`Exports/PageFeedbackCsvExport.php`). Both exports share `Exports/AnalyticsTableCsvExport.php`.

## CMS

Contents (`Resources/CmsContents/`: articles, categories, market reviews) and the media library
(`Resources/CmsMedia/`) are edited here with the same actions as the `cms:*` commands. The rules are in
`../Services/Cms/AGENTS.md`; the panel holds none of its own.

- **No Eloquent write from a form.** Every write calls a class of `App\Services\Cms\Actions` with
  `CurrentAdmin::actor()`. The model classes of the resources are only labels for Filament: the lists read
  `ContentSearch` and `AssetRepository` through `->records()`, because bundled content has no row. Do not add
  Filament's own create, edit or delete actions or pages: they save through the model.
- **Forms come from the schema.** `Cms/DocumentForm` builds the fields and the block builder from
  `DocumentSchema` and `Field`; `Cms/DocumentState` converts a document to the form state and back, and finds
  the form field of an error path such as `blocks[3].rows[1][2]`. A new block type or field needs only its
  Finnish label (and hint) in `Cms/CmsLabels`; a new reference kind needs its options in
  `Cms/ReferenceOptions`. The test `a real page saves unchanged` opens and saves every bundled document.
- **A refused save keeps the text.** `Cms/SavesThroughCmsAction` holds the version that the person read. That
  version is the lock, not a revision number: a publication or a move of a parent also raises it. So the texts
  say that the content changed, not that somebody saved, and show no version number. A conflict offers the
  comparison, "Jatka omalla tekstilläni" (the next save replaces the other version) and "Hylkää
  tekstini ja lataa uusin". Validation errors show at their field and in a list at the top.
- **Publication** (`Pages/PublishCmsContent`, also for unpublishing) shows the impact and sends its digest
  with the confirmation, so a change after the page was opened is refused. Its heading has the title of the
  revision that is published or removed, not of the newest one.
- **Files come with a normal multipart form**, never with Livewire or a Filament `FileUpload`:
  `config/livewire.php` refuses every Livewire upload, and `LivewireTemporaryUploadTest` keeps it so. The
  panel routes with CSRF are `filament.admin.cms-media-upload` and `filament.admin.cms-review-import`
  (`Http/Controllers/Cms/Admin*Controller`). `filament.admin.cms-media-file` shows an image that is not public,
  as `private, no-store`.
- **Upload limits.** `php-uploads.ini` at the repository root (copied by the `Dockerfile`, listed in
  `.dockerignore`) sets 10 MiB for a file and 11 MiB for a form: just above the largest image
  (`ImageProcessor::MAX_BYTES`) and the four bundle files (`BundleValidator::MAX_FILE_BYTES` each). A larger file
  gets an error in the form; a larger form gets the plain 413 answer of `bootstrap/app.php`. Local PHP keeps its own
  limits, normally 2 MiB.
- **The form is smaller than the document limit of 512 KiB.** The page takes about 0.05 MB of memory for each entry
  of the blocks in the form state, and production PHP has 128 MB, so a document above `DocumentForm::MAX_ENTRIES`
  (1000) shows a note instead of the form and is edited with `cms:save`. Long text is no problem: a document of
  500 KiB of prose opens and saves with a request of about 0.7 MiB. Only when most of such a text changes at once does the request
  pass the 1 MiB of Livewire (`livewire.payload.max_size`); it gets 413, and the panel says that nothing was
  saved and keeps the text. Do not raise that limit: it holds for every public Livewire page.
- **Parity.** `tests/Feature/Cms/CmsParityTest.php` maps each command to its place in the panel and compares
  the services that both sides use. A new command or action fails it until the panel offers it too.

## CMS preview

`filament.admin.cms-preview` (`/admin/cms-preview/{content}/{revision?}`, `Http/Controllers/Cms/PreviewController`) shows one revision (a number, `working` or `published`) as a complete page of its own, outside the panel layout. It is an authenticated panel route, so a visitor goes to the login and a non-admin gets 403. The response is `private, no-store` and has a closed content security policy. Rules: `../Services/Cms/AGENTS.md`, "Rendering".

## Press journalists resource

`Resources/PressJournalists/PressJournalistResource.php` ("Toimittajat", VOL-51) reads the press-db journalist database. **press-db owns that data**: the Python press-db worker (`press-db/` at the repository root) creates, migrates and writes the SQLite file, `/app/storage/app/press-db/press.db` on the shared storage volume in production. Laravel only reads it through the `press` connection in `config/database.php` (`PRESS_DB_DATABASE`, default `storage_path('app/press-db/press.db')`). A file database is opened with `Pdo\Sqlite::OPEN_READONLY`, and the models in `app/Models/Press/` throw on every save and delete (`PressModel`). Never add a Laravel migration, seeder or write for this connection; schema changes go into `press-db/src/press_db/migrations/`.

- **Pages**: index and view only; every create, edit, delete, restore, replicate and reorder authorization returns false, and the table has no record or toolbar actions. The view page shows the journalist, all contacts (type, value, status, source link, collection date) and the relevant articles.
- **Metrics mirror `press-db/src/press_db/export.py`** in SQL (`Journalist` scopes), so sort and pagination stay in the database: relevant articles are distinct `COALESCE(syndication_of, id)` stories with `is_relevant = 1` and `published_at` in the last 365 days up to the current UTC instant (press-db's UTC text format; a misdated future article never counts as recent, and "Viimeisin juttu" also ignores future dates); the best contact is a verified email, then an email found on a page, then a pattern-generated email, then author page, social profile and phone. `pattern_generated` reads "Arvattu kaavasta, ei vahvistettu" and must never look confirmed. "Viimeisin juttu" is the newest relevant article of any age. The angle filter reads each story's representative (its newest copy, ties: lower id), as the export does. The default filter shows journalists with at least 1 relevant article (press-db's own export default is 3); the default sort is relevant articles descending.
- **GDPR**: a journalist with any email in `suppression_list` (case-insensitive) or whose `sha256(name_key)` is in `suppressed_names` is never listed, viewed (404) or exported, and a suppressed email is never chosen as the best contact. Deletion is not possible here: it runs in press-db (`press-db delete-journalist <id> --reason ...`), which the view page states.
- **CSV**: the header action `Vie suodatettu lista CSV-tiedostoon` links to `filament.admin.press-journalists.export` (path `/admin/press-journalists-export`, outside `/press-journalists/` because the view route `/{record}` would match it) with the applied filters and search as flat query parameters (`ListPressJournalists::exportParameters()`); `Exports/PressJournalistCsvExport.php` applies them through the same model scopes and streams press-db's export columns, private and not cacheable. Its search splits words like Filament's table search (every word must match `full_name`). A text cell that starts with `=`, `+`, `-`, `@`, tab or CR gets a leading single quote (formula injection; this also marks phone numbers like `'+358…`); the id, count and score cells stay numeric.
- **Missing file**: when the press database file does not exist, `canAccess()` is false, so the navigation item is hidden, the pages answer 403 (the view page checks access before it resolves the record) and the CSV route 404. The admin panel itself keeps working.
- **Backup**: `config/backup.php` adds the `press` connection to the database backup only when the file exists when the config is loaded (`config:cache` at container start), so a missing file never breaks the nightly MySQL backup. A file created later is backed up after the next container start. The SQLite dump needs the `sqlite3` CLI in the image.
- Tests: `tests/Feature/PressJournalistAdminTest.php` builds the schema from the press-db migration files on an in-memory `press` connection (`PRESS_DB_DATABASE=:memory:` in `phpunit.xml`).

## Assets and dependencies

The application uses Filament 5 with Livewire 4. Composer runs `php artisan filament:upgrade` after autoload generation. The production Docker build runs Composer inside the image, so it publishes the required Filament files to `public/css/filament`, `public/js/filament`, and `public/fonts/filament` during the build. These generated package assets are not source files and are not tracked in this repository. Do not hand-edit them or copy files from `vendor` into source control.

## News archive (VOL-127)

The read-only Uutiset index at `/admin/uutiset` (`Resources/PressArticles/PressArticleResource.php`) uses the same archive membership rules as `press-db news` (`status = 'enriched'`, `in_archive = 1 OR is_relevant = 1`, `anonymised = 0`), independent of journalist links. Unlike the CLI's UTC `enriched_at` window, the index shows the whole archive and its date filter selects Helsinki publication days (`published_at`); the filter shows one removable indicator per bound. Undated stories stay last in both sort directions. Keep topic labels in sync with `press-db/config/topics/electricity_prices.yaml`. Without press migration 008 the resource stays hidden. An unreadable or corrupt press file hides only this resource: `canAccess()` reports the database error and returns false, and the rest of the panel keeps working. Do not expose byline evidence or contact fields here.
