-- News archive (VOL-125). in_archive: 1 = the article belongs to the reusable electricity news
-- archive. Every price-relevant article does (is_relevant = 1). is_relevant keeps its meaning: price,
-- contract and bill stories, the only ones used for journalists, scoring and outreach.
ALTER TABLE articles ADD COLUMN in_archive INTEGER NOT NULL DEFAULT 0;
UPDATE articles SET in_archive = 1 WHERE status = 'enriched' AND is_relevant = 1;

-- Private byline evidence that `press-db match` has not linked yet: one row per reading, written in the
-- same transaction as the article, for price-relevant journalism only, and deleted in the transaction
-- that links it. The match replays the rows in id order. Until the article has no row left, its
-- byline_raw is not final and it is in no syndication group. Removal of a person: evidence.py.
-- observed_at: the publication time of the page, else the time it was read.
-- id: never given twice (AUTOINCREMENT), because a running match lists the ids it will replay.
-- people: JSON list of {name, url} as the page gave them, empty when a later page named nobody.
CREATE TABLE pending_bylines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    article_id INTEGER NOT NULL REFERENCES articles(id) ON DELETE CASCADE,
    observed_at TEXT NOT NULL,
    people TEXT NOT NULL,
    byline_raw TEXT
);
CREATE INDEX pending_bylines_article ON pending_bylines (article_id);
