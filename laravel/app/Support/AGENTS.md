# Application support

## Import failure reporting

`DataFetchFailureReporter` belongs to one command invocation. Contracts, EEX, and Spot collect failures and send one aggregate message Issue and one Laravel log at the outcome boundary. Optional stages and recovered retries do not alert. `report($terminal, issue: false)` writes only the log line; `spot:fetch --no-failure-issue` uses it for a failed exit, because its Temporal caller retries and reports once. The fingerprint stays `data-fetch-failure` plus the import name. The Sentry scope is cleared before capture, then restored.

Only controlled stage/count names, numeric counts, exception classes, and closed reason codes may enter context. Never send exception messages, traces, URLs, query strings, SQL, response bodies, headers, seller text, tokens, or raw Throwable objects to Log or Sentry. Never call captureException for an aggregate import failure.

`fail()` accepts the caught Throwable only to read its class and, for the final cache conflict/storage exception classes, its closed reason. Their private constructors and named factories limit reasons to `evidence_changed`, `generation_changed`, `cache_write_failed`, and `cache_readback_failed`. `ContractImportCompletionStopped` also exposes a closed reason: its constructor maps unknown input to `unexpected`. Allowed reasons are `ownership_changed`, `date_expired`, `superseded`, `publication_missing`, `active_set_empty`, `waiting`, `deadline_exhausted`, `checks_exhausted`, and `interrupted_execution`. This keeps required completion failures diagnostic without exposing raw constructor input. An Illuminate HTTP `RequestException` with a response gets `http_<status>` (for example `http_400`): the integer status only, never the body or URL. All other Throwable classes get `unexpected`; no exception-message matching is permitted. Reasons are counted per required stage. `ContractPostImportResult::requiredExceptions` preserves the original required-stage Throwable until the command passes it through this safe boundary. The compatibility message map is not diagnostic context.

Staged imports (`../Services/ImportPayload/AGENTS.md`): `step('fetch'|'store')` names the step of the following failures, and the context gains `steps` (stage => step) once a step is set. A `QueryException` anywhere in the Throwable chain gets the reason `sqlstate_<SQLSTATE>` and a flat `store_error` context (`sqlstate`, `driver_code`, `table`). `storeError()` reads SQLSTATE and driver code from `errorInfo` and the table from the placeholder SQL text (`getSql()`, never `getRawSql()`, the message or bindings); the `StagedImport` trait uses the same method for its JSON line and safe log.

Tests: `DataFetchFailureReporterTest`, `FetchContractsCommandTest`, `FetchEexFuturesCommandTest`, and `FetchSpotCommandTest`. Secret-bearing exception messages must not enter the aggregate log or Issue.

## Duplicate scheduler exception for imports

The scheduler throws a plain `Exception` ("Scheduled command [...] failed with exit code [N].") for each non-zero foreground exit and reports it, so one failed import made two Issues. `SelfReportedScheduledImportFailure` matches only that exception for `spot:fetch`, `futures:fetch-eex` and `contracts:fetch` with exit code 1, and `bootstrap/app.php` does not report it. These commands catch every Throwable and return 1 only after a reporter `fail()` call; keep that true for each new `FAILURE` path, or that failure has no Issue. Exit 255 (PHP fatal error) or a killed process stays reportable, because the command did not send its own Issue. The scheduler log listeners still run. Tests: `SelfReportedScheduledImportFailureTest`.

## Database connection loss

`DatabaseConnectionLost` decides whether a Throwable means "database unreachable" (only `QueryException`/`PDOException` in the previous chain, matched with Laravel's lost-connection phrases). `bootstrap/app.php` uses it for a retryable 503 and `config/sentry.php` `before_send` uses it for the one `database-connection-lost` fingerprint. Do not widen it to other exception classes: the phrase list contains generic socket text such as `reset by peer`. Tests: `DatabaseConnectionLostTest`. See `../../AGENTS.md#database-unavailability`.

## Finnish holidays

`FinnishHolidays` calculates Finnish holidays in code for demand-model features (no table, no external service, no PHP calendar extension). `forYear()`, `between()` (inclusive) and `on()` return `Y-m-d` => name + kind. Kind `public_holiday` is the 13 legal public holidays; kind `eve` is only juhannusaatto and jouluaatto, the de facto non-working days. Uudenvuodenaatto and vappuaatto are normal working days for most workplaces, and pääsiäislauantai is always a Saturday, so they are deliberately not included. Easter uses the anonymous Gregorian algorithm. Years before 1991 are rejected, because in 1973–1990 loppiainen and helatorstai were moved to Saturdays. Tests: `tests/Unit/FinnishHolidaysTest.php` (sources for the 2023–2027 dates are in its doc comment).

## Local SQLite database guard

`LocalSqliteDatabaseGuard` (called first in `AppServiceProvider::boot()`) stops every local request and Artisan command when the default connection is SQLite and its file resolves outside this checkout's `laravel/` directory. Reason (VOL-57): a git worktree gets a copy of `laravel/.env`, whose `DB_DATABASE` is an absolute path into the main checkout, so the worktree's commands, migrations included, wrote to the main database. It resolves the path like `SQLiteConnector` (working directory first, then the base path; a missing relative file against the working directory, where `migrate --force` creates it with `touch()`) and skips `:memory:`, `file:` URIs, other drivers and every environment except `local`, so production (MySQL), tests (`:memory:`) and the production-database sync wrapper (temporary file in `laravel/database`) are unaffected. A `DB_URL` that sets a SQLite path is not checked. Tests: `tests/Unit/LocalSqliteDatabaseGuardTest.php`.

## Default-supply areas

`DefaultSupplyAreas` reads `resources/default-supply/areas.php` (VOL-77, `/postinumerolotto`). It validates the data on construction and builds the one row projection that the page, the CSV and the location card share: `rows()` (most expensive first at 5,000 kWh), `forMunicipality()`, `referenceDate()`, `comparator()`, and `euros()` as the single rounding helper. See `../../resources/default-supply/AGENTS.md`.
