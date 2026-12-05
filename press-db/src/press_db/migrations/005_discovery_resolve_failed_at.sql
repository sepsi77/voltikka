-- When resolving a Google link first failed. Set once, never reset: promote() retries a failed link
-- for 9 days from this time, not from found_at (a deferred row can first fail days after discovery).
ALTER TABLE discoveries ADD COLUMN resolve_failed_at TEXT;
