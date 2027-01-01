"""Read-only reports: coverage and backfill depth, author extraction, costs, spot-check sample."""

from __future__ import annotations

import csv
import random

from .db import jload

WAITS_FOR_MATCH = "(waits for match)"


def coverage(conn) -> list[dict]:
    return [dict(r) for r in conn.execute(
        """SELECT o.key AS outlet, o.core,
                  COUNT(a.id) AS articles,
                  SUM(a.is_relevant = 1) AS relevant,
                  MIN(CASE WHEN a.is_relevant = 1 THEN substr(a.published_at, 1, 10) END) AS earliest_relevant,
                  MAX(CASE WHEN a.is_relevant = 1 THEN substr(a.published_at, 1, 10) END) AS latest_relevant,
                  SUM(a.discovered_via = 'query') AS via_google,
                  SUM(a.discovered_via IN ('rss', 'sitemap')) AS via_feeds,
                  SUM(a.discovered_via = 'archive') AS via_archive
           FROM outlets o LEFT JOIN articles a ON a.outlet_id = o.id AND a.status = 'enriched'
           GROUP BY o.id HAVING o.core = 1 OR SUM(a.is_relevant = 1) > 0
           ORDER BY o.core DESC, relevant DESC""")]


def authors(conn) -> list[dict]:
    """Author extraction on relevant journalism per outlet: person named, any byline, by method.
    Reader letters, sponsored content, e-paper pages and broadcast clips are excluded. An article
    whose people still wait for `press-db match` has a person."""
    waiting = "EXISTS (SELECT 1 FROM pending_bylines p WHERE p.article_id = a.id)"
    out = []
    for r in conn.execute(
        f"""SELECT o.key AS outlet, o.core, COUNT(*) AS relevant,
                  SUM(EXISTS (SELECT 1 FROM article_authors aa WHERE aa.article_id = a.id)
                      OR (a.anonymised = 1) OR {waiting}) AS with_person,
                  SUM(a.author_source != 'none') AS with_byline,
                  SUM(a.fetch_method = 'none') AS not_fetched,
                  SUM(a.author_source = 'jsonld') AS jsonld, SUM(a.author_source = 'meta') AS meta,
                  SUM(a.author_source = 'html') AS html, SUM(a.author_source = 'llm') AS llm,
                  SUM(a.agency_bylines != '[]' AND NOT EXISTS (SELECT 1 FROM article_authors aa
                      WHERE aa.article_id = a.id) AND NOT {waiting}) AS agency_only
           FROM articles a JOIN outlets o ON o.id = a.outlet_id
           WHERE a.is_relevant = 1 AND a.content_type = 'article'
           GROUP BY o.id ORDER BY o.core DESC, relevant DESC"""):
        row = dict(r)
        row["byline_rate"] = round(row["with_byline"] / row["relevant"], 3) if row["relevant"] else None
        row["person_rate"] = round(row["with_person"] / row["relevant"], 3) if row["relevant"] else None
        out.append(row)
    return out


def costs(conn, last: int = 20) -> list[dict]:
    rows = [dict(r) for r in conn.execute(
        """SELECT r.id, r.job, r.started_at, r.status, r.api_cost_estimate,
                  (SELECT group_concat(service || '=' || printf('%.4f', c) || ' (' || n || ')', ', ') FROM
                     (SELECT service, SUM(cost_usd) AS c, COUNT(*) AS n FROM api_calls
                      WHERE run_id = r.id GROUP BY service)) AS by_service,
                  r.counts AS by_class
           FROM runs r ORDER BY r.id DESC LIMIT ?""", (last,))]
    for row in rows:
        row["by_class"] = _by_class(jload(row["by_class"], {}) or {})
    return rows


def _by_class(counts: dict) -> str | None:
    """Enriched articles per class, and new Google results per kind of query, each with its cost. Runs
    from before VOL-125 have no costs per class."""
    parts = [(label, counts.get(key), counts.get(f"cost_{key}"))
             for label, key in (("price", "relevant"), ("archive only", "archive_only"), ("unrelated", "unrelated"))]
    parts += [(kind, counts.get(f"google_{kind}_items_new", 0), counts[f"google_{kind}_cost"])
              for kind in ("narrow", "broad") if f"google_{kind}_cost" in counts]
    return ", ".join(f"{label}={n or 0}" + (f" (${cost:.4f})" if cost is not None else "")
                     for label, n, cost in parts if n or cost) or None


def spot_check_sample(conn, out_path: str, n: int = 30, seed: int | None = None) -> int:
    """Random enriched articles (relevant and not) for a manual relevance and author check. Names that
    still wait for `press-db match` are private: the file only says that somebody waits."""
    ids = [r[0] for r in conn.execute("SELECT id FROM articles WHERE status = 'enriched'")]
    sample = random.Random(seed).sample(ids, min(n, len(ids)))
    with open(out_path, "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["article_id", "outlet", "url", "title", "published", "is_relevant", "angles",
                    "author_source", "authors", "agencies", "llm_scope", "fetch_method",
                    "check_relevance_ok", "check_author_ok", "notes"])
        for article_id in sample:
            a = conn.execute(
                """SELECT a.*, o.key AS outlet,
                   (SELECT group_concat(j.full_name, '; ') FROM article_authors aa JOIN journalists j
                    ON j.id = aa.journalist_id WHERE aa.article_id = a.id) AS authors,
                   EXISTS (SELECT 1 FROM pending_bylines p WHERE p.article_id = a.id) AS waits
                   FROM articles a JOIN outlets o ON o.id = a.outlet_id WHERE a.id = ?""", (article_id,)).fetchone()
            authors = "; ".join(filter(None, [a["authors"], WAITS_FOR_MATCH if a["waits"] else None]))
            w.writerow([a["id"], a["outlet"], a["canonical_url"], a["title"], (a["published_at"] or "")[:10],
                        a["is_relevant"], a["angles"], a["author_source"], authors,
                        a["agency_bylines"], a["llm_scope"], a["fetch_method"], "", "", ""])
    return len(sample)


def table(rows: list[dict]) -> str:
    if not rows:
        return "(no rows)"
    cols = list(rows[0])
    widths = {c: max(len(c), *(len(_s(r[c])) for r in rows)) for c in cols}
    lines = [" | ".join(c.ljust(widths[c]) for c in cols), "-+-".join("-" * widths[c] for c in cols)]
    lines += [" | ".join(_s(r[c]).ljust(widths[c]) for c in cols) for r in rows]
    return "\n".join(lines)


def _s(v) -> str:
    return "" if v is None else str(v)
