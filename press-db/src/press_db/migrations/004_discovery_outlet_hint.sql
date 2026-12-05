-- The publisher a Google result names (news: `source`, organic: `domain`). Part of the promote
-- dedupe key: two outlets can carry the same wire story with identical title and snippet.
ALTER TABLE discoveries ADD COLUMN outlet_hint TEXT;

-- When resolving a Google link first failed. Set once, never reset: promote() retries a failed link
-- for 9 days from this time, not from found_at (a deferred row can first fail days after discovery).
ALTER TABLE discoveries ADD COLUMN resolve_failed_at TEXT;
