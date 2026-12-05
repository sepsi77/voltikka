-- What kind of page an article row is. Only "article" counts as journalism for author metrics and
-- journalist creation: reader letters, guest columns, sponsored content, e-paper index pages and
-- broadcast clips keep their row but create no journalist.
ALTER TABLE articles ADD COLUMN content_type TEXT NOT NULL DEFAULT 'article';
