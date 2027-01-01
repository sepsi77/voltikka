-- News archive (VOL-125). in_archive: 1 = the article belongs to the reusable electricity news
-- archive. Every price-relevant article does (is_relevant = 1). is_relevant keeps its meaning: price,
-- contract and bill stories, the only ones used for journalists, scoring and outreach.
ALTER TABLE articles ADD COLUMN in_archive INTEGER NOT NULL DEFAULT 0;
UPDATE articles SET in_archive = 1 WHERE status = 'enriched' AND is_relevant = 1;

-- Private byline evidence of an article whose authors `press-db match` has not linked yet. Written
-- in the same transaction as the article, for price-relevant journalism with a named person only, and
-- deleted in the transaction that links the authors. Until then articles.byline_raw is NULL.
-- Suppressed and erased names are never kept here, in no column (evidence.py).
-- people: JSON list of {name, url, byline_raw}, never empty: the validated name, its author page and the
-- raw byline of the page that named the person. byline_raw: the newest raw byline of the article.
CREATE TABLE pending_bylines (
    article_id INTEGER PRIMARY KEY REFERENCES articles(id) ON DELETE CASCADE,
    people TEXT NOT NULL,
    byline_raw TEXT
);
