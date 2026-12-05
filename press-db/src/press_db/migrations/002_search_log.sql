-- Completed backfill searches (query + month window), so a re-run does not pay for them again.
CREATE TABLE search_log (
    detail TEXT PRIMARY KEY,
    items INTEGER NOT NULL,
    done_at TEXT NOT NULL
);
