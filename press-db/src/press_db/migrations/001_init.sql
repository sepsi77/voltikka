-- press-db schema v1 (VOL-51). SQLite. JSON lists are stored as TEXT.

CREATE TABLE outlets (
    id INTEGER PRIMARY KEY,
    key TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    domains TEXT NOT NULL DEFAULT '[]',
    type TEXT NOT NULL DEFAULT 'other',          -- national | regional | trade | broadcast | other
    language TEXT,
    grp TEXT,                                    -- owner group, used for syndication rules
    core INTEGER NOT NULL DEFAULT 0,             -- 1 = configured seed outlet
    rss_urls TEXT NOT NULL DEFAULT '[]',
    sitemap_urls TEXT NOT NULL DEFAULT '[]',
    email_pattern TEXT,
    email_pattern_source TEXT,
    notes TEXT,
    config TEXT NOT NULL DEFAULT '{}'            -- the full outlets.yaml entry (selectors, archive, flags)
);

-- Every raw discovery result, kept even when screening drops it.
CREATE TABLE discoveries (
    id INTEGER PRIMARY KEY,
    topic TEXT NOT NULL,
    source TEXT NOT NULL,                        -- query | rss | sitemap | archive
    detail TEXT NOT NULL,                        -- the query text or the feed/sitemap URL
    raw_url TEXT NOT NULL,
    title TEXT,
    snippet TEXT,
    published_at TEXT,
    found_at TEXT NOT NULL,
    screen TEXT NOT NULL DEFAULT 'pending',      -- pending | strong | llm_yes | llm_no | no_match
    article_id INTEGER REFERENCES articles(id) ON DELETE SET NULL,
    resolve_error TEXT,
    UNIQUE (topic, source, detail, raw_url)
);

CREATE TABLE articles (
    id INTEGER PRIMARY KEY,
    topic TEXT NOT NULL,
    canonical_url TEXT NOT NULL UNIQUE,
    outlet_id INTEGER REFERENCES outlets(id),
    title TEXT,
    description TEXT,                            -- the outlet's own short description, used for screening
    published_at TEXT,
    discovered_at TEXT NOT NULL,
    discovered_via TEXT NOT NULL,                -- first source: query | rss | sitemap | archive
    status TEXT NOT NULL DEFAULT 'new',          -- new | enriched | failed | blocked
    attempts INTEGER NOT NULL DEFAULT 0,
    fetch_method TEXT,                           -- direct | firecrawl | decodo | none
    fetch_error TEXT,
    author_source TEXT,                          -- jsonld | meta | html | llm | none
    byline_raw TEXT,
    agency_bylines TEXT NOT NULL DEFAULT '[]',
    is_relevant INTEGER,
    angles TEXT NOT NULL DEFAULT '[]',
    summary_fi TEXT,
    mentions_voltikka INTEGER,
    competitors_mentioned TEXT NOT NULL DEFAULT '[]',
    llm_scope TEXT,                              -- body | head (outlet blocks AI agents) | none
    syndication_of INTEGER REFERENCES articles(id) ON DELETE SET NULL,
    anonymised INTEGER NOT NULL DEFAULT 0,
    enriched_at TEXT
);
CREATE INDEX articles_outlet ON articles(outlet_id, published_at);
CREATE INDEX articles_status ON articles(status);

CREATE TABLE article_urls (                      -- alt_urls: every URL seen for an article
    url TEXT PRIMARY KEY,
    article_id INTEGER NOT NULL REFERENCES articles(id) ON DELETE CASCADE
);

CREATE TABLE journalists (
    id INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL,
    name_key TEXT NOT NULL,
    primary_outlet_id INTEGER NOT NULL REFERENCES outlets(id),
    status TEXT NOT NULL DEFAULT 'active',       -- active | inactive_at_outlet | possible_move
    title TEXT,
    desk TEXT,
    first_seen TEXT,
    last_seen TEXT,
    articles_90d INTEGER NOT NULL DEFAULT 0,
    articles_365d INTEGER NOT NULL DEFAULT 0,
    topic_score_90d REAL NOT NULL DEFAULT 0,
    topic_score_365d REAL NOT NULL DEFAULT 0,
    UNIQUE (name_key, primary_outlet_id)
);

CREATE TABLE journalist_reviews (                -- same name at another outlet: never merged automatically
    id INTEGER PRIMARY KEY,
    journalist_id INTEGER NOT NULL REFERENCES journalists(id) ON DELETE CASCADE,
    other_journalist_id INTEGER NOT NULL REFERENCES journalists(id) ON DELETE CASCADE,
    reason TEXT NOT NULL,
    created_at TEXT NOT NULL,
    resolved_at TEXT,
    UNIQUE (journalist_id, other_journalist_id)
);

CREATE TABLE article_authors (
    article_id INTEGER NOT NULL REFERENCES articles(id) ON DELETE CASCADE,
    journalist_id INTEGER NOT NULL REFERENCES journalists(id) ON DELETE CASCADE,
    byline_raw TEXT,
    author_url TEXT,                             -- author page linked from the article, if any
    PRIMARY KEY (article_id, journalist_id)
);

CREATE TABLE quoted_sources (
    id INTEGER PRIMARY KEY,
    article_id INTEGER NOT NULL REFERENCES articles(id) ON DELETE CASCADE,
    organisation TEXT,
    person_name TEXT,
    person_title TEXT
);

CREATE TABLE contacts (
    id INTEGER PRIMARY KEY,
    journalist_id INTEGER NOT NULL REFERENCES journalists(id) ON DELETE CASCADE,
    type TEXT NOT NULL,                          -- email | phone | social | author_page
    value TEXT NOT NULL,
    status TEXT NOT NULL,                        -- pattern_generated | found_on_page | verified | linked_from_outlet
    source_url TEXT NOT NULL,
    collected_at TEXT NOT NULL,
    UNIQUE (journalist_id, type, value)
);

CREATE TABLE suppression_list (
    email TEXT PRIMARY KEY,
    reason TEXT NOT NULL,
    added_at TEXT NOT NULL
);

-- sha256 of a deleted person's name key: their future bylines are not turned into journalists again.
CREATE TABLE suppressed_names (
    name_hash TEXT PRIMARY KEY,
    reason TEXT NOT NULL,
    added_at TEXT NOT NULL
);

CREATE TABLE runs (
    id INTEGER PRIMARY KEY,
    job TEXT NOT NULL,
    started_at TEXT NOT NULL,
    finished_at TEXT,
    status TEXT NOT NULL DEFAULT 'running',      -- running | ok | budget_stopped | failed
    counts TEXT NOT NULL DEFAULT '{}',
    errors TEXT NOT NULL DEFAULT '[]',
    api_cost_estimate REAL NOT NULL DEFAULT 0
);

CREATE TABLE api_calls (
    id INTEGER PRIMARY KEY,
    run_id INTEGER REFERENCES runs(id),
    job TEXT NOT NULL,
    service TEXT NOT NULL,                       -- dataforseo | firecrawl | decodo | openrouter
    endpoint TEXT,
    ok INTEGER NOT NULL,
    cost_usd REAL NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);
CREATE INDEX api_calls_job_month ON api_calls(job, created_at);
