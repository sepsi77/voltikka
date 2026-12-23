# Content management (VOL-62)

Articles, categories and monthly reviews as data. Agents are the main users (JSON Artisan commands);
Filament uses the same actions. Plan and architecture: Task Buddy, Space `voltikka`,
`tasks/VOL-62/plan.md` and `tasks/VOL-62/architecture.md`.

Built so far: content identity, revisions, history, compare, restore, the document schema and the
private CLI operations. Not built yet: publication and public URLs, rendering and preview, media,
review imports, Filament. Nothing here changes a public page yet.

## Files

- `ContentRepository`: the only way to read. `BundledContent`: initial content from files.
- `ContentWriter`: the lock, the version check, materialization and the new revision. `Actions/`: the
  only writers (`CreateContent`, `SaveContent`, `RestoreRevision`).
- `Documents/DocumentSchema`: the one definition of types and blocks. `Field`: one typed field.
  `FieldValidator` walks the definitions; `DocumentValidator` adds the rules between fields.
  `Widgets`: the closed widget list.
- `References/`: checkers for ids in a document. `Markdown/`: safe Markdown and the link policy.
- `ContentView`, `ContentSearch`, `ContentHistory`, `RevisionComparison`: the read operations.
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
  optional nulls, optional lists as `[]`. Comparison and the repeated-create check depend on it. The
  column is `longText`, not `json`, because MySQL reorders the keys of a JSON column.
- **Limit: 512 KiB for one encoded document**, 300 blocks, and a limit for each field. A longer value is
  refused with a message, never cut.
- **Unknown means refused.** An unknown field, block type, widget, link form or reference kind is an
  error. A reference kind without a registered checker (now `asset` and `review_bundle`) is refused
  too. A new slice registers its checker in `AppServiceProvider` (`ReferenceCheckers`).
- **Widgets take no input** and appear at most once. Add an id to `Widgets` only together with its
  component. Categories and reviews take no widgets; a published review is frozen.
- **Markdown is an allow-list of elements** (paragraphs, lists, quotes, bold, emphasis, links).
  Headings and images have their own blocks, so that the section list, anchors and alt text work.
  `LinkPolicy` is an allow-list of link forms. Rendering applies both again and does not trust an
  earlier validation. A managed link is `cms:<content-id>`, optionally with `#anchor`; the renderer
  gives a resolver, and a link without a public target keeps only its text.
- **A restore makes a new working revision** and never changes published state or paths. It validates
  again, because the schema or a referenced content can have changed.
- **A repeated create** (same `request_id`) returns the first result with version 1, not the current
  version, so that a caller cannot overwrite a later change that it has not read.
- Ids are lowercase (generated ULIDs too). Bundled ids start with their type, so they cannot equal a ULID.
- A draft can refer to another draft. Category cycles, slug and month collisions and the public state of
  references are publication checks: they need the current paths, which a save does not decide.
- Every `cms_*` table is outside the local production sync (`DevelopmentDatabase`), by prefix.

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
| `cms:save` | create: `type`, `document`, `request_id?`; save: `id`, `expected_version`, `document` |
| `cms:history` | `id` |
| `cms:compare` | `id`, `from`, `to` |
| `cms:restore` | `id`, `revision`, `expected_version` |

Every write also needs `actor {name, session, assignment}` and `environment`, which must equal the
environment of the application. A command with `ACCESS = PUBLISH` needs `authority: "publish"` too. These
are auditable statements of a trusted operator, not proof of identity; the shell access is the
protection. There is no public write endpoint.

```bash
cd laravel
echo '{}' | php artisan cms:schema
cat > /tmp/create.json <<'JSON'
{"environment": "local", "actor": {"name": "Claude", "session": "<session>", "assignment": "VOL-…"},
 "type": "article", "request_id": "vol-xx-draft-1",
 "document": {"title": "…", "lead": "…", "slug": "esimerkki", "seo_title": "…", "seo_description": "…",
   "blocks": [{"id": "intro", "type": "prose", "markdown": "Teksti ja [linkki](/spot-price)."}]}}
JSON
php artisan cms:save < /tmp/create.json          # → id, version 1
echo '{"id": "<id>"}' | php artisan cms:show     # change the document, then save it with expected_version
echo '{"id": "<id>", "from": 1, "to": "working"}' | php artisan cms:compare
echo '{"id": "<id>"}' | php artisan cms:history
```

Deployed application: `ssh breezily-vps docker exec -i <web container> php artisan cms:show < request.json`
(`-i` passes stdin). **Any production write, also a private draft, needs an assignment that names
production, the content and the write.** Without it, stop before the command. Nothing here grants a
standing production authorization.

A new command extends `CmsCommand`: declare `ACCESS`, `fields()` and `perform()`. The base validates the
request, checks the declarations, turns every exception into JSON (an unexpected one without its message)
and prints without console styling. `perform()` calls an action; it holds no rule of its own.

## Tests

`tests/Feature/Cms/` (commands through real stdin and database, documents), `tests/Unit/Cms/`,
`tests/Concerns/RunsCmsCommands.php`, bundled fixture `tests/Fixtures/cms-bundled/`.
