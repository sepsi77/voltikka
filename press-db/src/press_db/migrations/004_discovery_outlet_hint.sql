-- The publisher a Google result names (news: `source`, organic: `domain`). Part of the promote
-- dedupe key: two outlets can carry the same wire story with identical title and snippet.
ALTER TABLE discoveries ADD COLUMN outlet_hint TEXT;
