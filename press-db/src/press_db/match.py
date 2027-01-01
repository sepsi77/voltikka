"""`press-db match`, the weekly local step after ingestion (VOL-125): link the waiting bylines to
journalists, then link syndicated copies. SQLite only: no fetch, no model call, no secrets.

Work is bounded by one cutoff taken at the start, so articles that a daily run stores meanwhile wait
for the next pass. Each article is its own transaction and one failure stops neither the others nor
the grouping, but the job then ends `failed`: an `ok` run means that everything up to its start is
matched and grouped. What failed keeps its evidence and is retried by the next run.
"""

from __future__ import annotations

from datetime import date, timedelta

from . import evidence
from .db import jload, now
from .people import link_authors
from .text import fold, similar


def run(conn, settings, ledger) -> None:
    topic, cutoff = settings.topic.key, now()
    # In the order they were read: the first article with a new name decides which outlet's journalist is
    # active and which namesake is a possible_move (people.link_authors).
    waiting = [r[0] for r in conn.execute(
        "SELECT p.article_id FROM pending_bylines p JOIN articles a ON a.id = p.article_id "
        "WHERE a.topic = ? AND a.enriched_at <= ? ORDER BY a.enriched_at, p.article_id", (topic, cutoff))]
    for article_id in waiting:
        linked = _transaction(conn, ledger, f"article {article_id} match",
                              lambda: match_article(conn, article_id, cutoff))
        if linked is not None:
            ledger.count("matched")
            ledger.count("authors_linked", linked)
    grouped = _transaction(conn, ledger, "syndication", lambda: link_syndication(conn, topic, cutoff))
    if grouped is not None:
        ledger.count("syndicated_copies", grouped)
    if failed := ledger.counts.get("errors"):
        ledger.fail(f"match is not complete: {failed} of {len(waiting) + 1} steps failed ({len(waiting)} waiting "
                    "articles and the grouping); the next run tries them again")


def _transaction(conn, ledger, what: str, work):
    """work() in one write transaction; None after a failure, which is recorded and rolled back."""
    try:
        conn.execute("BEGIN IMMEDIATE")
        result = work()
        conn.execute("COMMIT")
        return result
    except Exception as exc:
        if conn.in_transaction:
            conn.execute("ROLLBACK")
        ledger.count("errors")
        ledger.error(f"{what}: {type(exc).__name__}: {exc}")
        return None


def match_article(conn, article_id: int, cutoff: str) -> int | None:
    """Move one article's evidence to its author links and byline (inside the caller's transaction).
    The number of authors linked; None when nothing was left to match."""
    row = conn.execute("SELECT outlet_id, published_at, enriched_at, is_relevant, content_type FROM articles "
                       "WHERE id = ? AND enriched_at <= ?", (article_id, cutoff)).fetchone()
    found = evidence.load(conn, article_id)
    if row is None or found is None:
        return None   # erased, folded into another row or enriched again since the run selected it
    evidence.store(conn, article_id, None)
    if not row["is_relevant"] or row["content_type"] != "article":
        return None   # not price journalism any more: the evidence only goes
    found = found.redacted(evidence.suppressed(conn))
    conn.execute("UPDATE articles SET byline_raw = ? WHERE id = ?", (found.byline_raw, article_id))
    # An article without a publication date was observed when it was read, not when it is matched.
    seen = row["published_at"] or row["enriched_at"]
    return sum(len(link_authors(conn, article_id, row["outlet_id"], seen, [p.name], {p.name: p.url}, p.byline_raw))
               for p in found.people)


def link_syndication(conn, topic: str, cutoff: str) -> int:
    """Link syndicated copies to one canonical article (the earliest found).

    A pair is a copy when titles are at least 90 % similar, publication dates are at most one day
    apart, and the bylines agree: the same people, or the same agency when neither names a person,
    or no byline on either side with titles at least 97 % similar. Every copy keeps its own URL and
    outlet; syndication_of points to the canonical one.

    Left out: articles whose byline still waits (their people are unknown, so they would look like
    articles without one), archive-only articles, and articles enriched after the cutoff. Groups stay
    flat: an article matched late can be older than an existing group's canonical article, which then
    becomes a copy itself and takes its copies along. Readers use COALESCE(syndication_of, id), so a
    chain would count one story twice. A chain that was stored before this rule is not repaired.

    An article with an impossible publication date (2027-02-30, stored by earlier versions) is left out
    like one without a date.
    """
    rows = [dict(r) for r in conn.execute(
        "SELECT a.id, a.title, a.published_at, a.agency_bylines, a.syndication_of, "
        "(SELECT group_concat(journalist_id) FROM (SELECT journalist_id FROM article_authors "
        " WHERE article_id = a.id ORDER BY journalist_id)) AS people "
        "FROM articles a WHERE a.topic = ? AND a.status = 'enriched' AND a.title IS NOT NULL "
        "AND a.published_at IS NOT NULL AND (a.enriched_at IS NULL OR a.enriched_at <= ?) "
        "AND NOT (a.in_archive = 1 AND a.is_relevant = 0) "
        "AND NOT EXISTS (SELECT 1 FROM pending_bylines p WHERE p.article_id = a.id) ORDER BY a.id", (topic, cutoff))]
    by_day: dict[date, list[dict]] = {}
    for r in rows:
        r["day"] = _day(r["published_at"])
    rows = [r for r in rows if r["day"]]
    for r in rows:
        by_day.setdefault(r["day"], []).append(r)
    linked = 0
    for r in rows:
        if r["syndication_of"]:
            continue
        for delta in (-1, 0, 1):
            for other in by_day.get(r["day"] + timedelta(days=delta), []):
                if other["id"] >= r["id"] or other["syndication_of"] == r["id"]:
                    continue
                if not _same_story(r, other):
                    continue
                root = other["syndication_of"] or other["id"]
                conn.execute("UPDATE articles SET syndication_of = ? WHERE id = ? OR syndication_of = ?",
                             (root, r["id"], r["id"]))
                for copy in rows:
                    if copy["syndication_of"] == r["id"]:
                        copy["syndication_of"] = root
                r["syndication_of"] = root
                linked += 1
                break
            if r["syndication_of"]:
                break
    return linked


def _day(published_at: str) -> date | None:
    try:
        return date.fromisoformat(published_at[:10])
    except ValueError:
        return None


def _same_story(a: dict, b: dict) -> bool:
    # The bylines first: comparing titles is slow, and the run holds SQLite's write lock.
    if a["people"] or b["people"]:
        return a["people"] == b["people"] and similar(a["title"], b["title"], 0.9)
    agencies_a = {fold(x) for x in jload(a["agency_bylines"], [])}
    agencies_b = {fold(x) for x in jload(b["agency_bylines"], [])}
    if agencies_a or agencies_b:
        return agencies_a == agencies_b and similar(a["title"], b["title"], 0.9)
    return similar(a["title"], b["title"], 0.97)
