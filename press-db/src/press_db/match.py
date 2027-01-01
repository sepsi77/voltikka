"""`press-db match`, the weekly local step after ingestion (VOL-125): link the waiting bylines to
journalists, then link syndicated copies. SQLite only: no fetch, no model call, no secrets.

The waiting readings (evidence.py) are replayed in the order they were stored, over all articles, so the
first reading of a new name decides which outlet's journalist is active (people.link_authors). A reading
that fails loses its place to the other articles, as an article whose storing failed did before VOL-125.

Work is bounded by one cutoff taken at the start: the queue as it was then, and articles enriched until
then. What a daily run stores meanwhile waits for the next pass. A listed reading keeps its place also
when its article is read again meanwhile; that article is then grouped by the next pass. Each reading is
its own transaction. One failure stops neither the other articles nor the grouping, but the job then ends
`failed`: an `ok` run means that every reading up to its start is matched, and every article that was not
read again meanwhile is grouped. What failed stays in the queue and is retried by the next run.
"""

from __future__ import annotations

from datetime import date

from . import evidence
from .db import jload, now
from .people import link_authors
from .text import fold, similar


def run(conn, settings, ledger) -> None:
    # Under the write lock no article is stored between the two lines: the queue and the cutoff agree.
    conn.execute("BEGIN IMMEDIATE")
    topic, cutoff = settings.topic.key, now()
    queue = conn.execute(
        "SELECT p.id, p.article_id FROM pending_bylines p JOIN articles a ON a.id = p.article_id "
        "WHERE a.topic = ? AND a.enriched_at <= ? ORDER BY p.id", (topic, cutoff)).fetchall()
    conn.execute("COMMIT")
    failed: set[int] = set()
    for reading_id, article_id in queue:
        if article_id in failed:
            continue   # its later readings stay behind the failed one: the first link and the last byline win
        linked = _transaction(conn, ledger, f"article {article_id} match",
                              lambda: match_reading(conn, reading_id))
        if linked is False:
            failed.add(article_id)
        elif linked is not None:
            ledger.count("matched")
            ledger.count("authors_linked", linked)
    grouped = _transaction(conn, ledger, "syndication", lambda: link_syndication(conn, topic, cutoff))
    if grouped is not False:
        ledger.count("syndicated_copies", grouped)
    if errors := ledger.counts.get("errors"):
        ledger.fail(f"match is not complete: {errors} of {len(queue) + 1} steps failed ({len(queue)} waiting "
                    "readings and the grouping); the next run tries them again")


def _transaction(conn, ledger, what: str, work):
    """work() in one write transaction; False after a failure, which is recorded and rolled back."""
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
        return False


def match_reading(conn, reading_id: int) -> int | None:
    """Move one reading to the article's author links and byline (inside the caller's transaction). The
    number of its authors that are linked; None when there was nothing to match."""
    row = conn.execute("SELECT p.*, a.outlet_id, a.is_relevant, a.content_type FROM pending_bylines p "
                       "JOIN articles a ON a.id = p.article_id WHERE p.id = ?", (reading_id,)).fetchone()
    if row is None:
        return None   # erased, folded into another row or not a price story any more since the run listed it
    if not row["is_relevant"] or row["content_type"] != "article":
        evidence.drop(conn, row["article_id"])   # not price journalism any more: the evidence only goes
        return None
    found = evidence.reading(row).without(evidence.suppressed(conn))
    conn.execute("DELETE FROM pending_bylines WHERE id = ?", (reading_id,))
    conn.execute("UPDATE articles SET byline_raw = ? WHERE id = ?", (found.byline_raw, row["article_id"]))
    return len(link_authors(conn, row["article_id"], row["outlet_id"], found.observed_at, found.names, found.urls,
                            found.byline_raw))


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
    by_day: dict[int, list[dict]] = {}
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
            for other in by_day.get(r["day"] + delta, []):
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


def _day(published_at: str) -> int | None:
    """A day number, because the first and the last day of the calendar have no neighbour as a date."""
    try:
        return date.fromisoformat(published_at[:10]).toordinal()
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
