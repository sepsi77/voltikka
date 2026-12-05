"""CSV export of journalists. The suppression list and suppressed names are always applied."""

from __future__ import annotations

import csv
from datetime import UTC, datetime, timedelta

from .db import jload
from .people import name_hash

STATUS_RANK = {"verified": 0, "found_on_page": 1, "pattern_generated": 2}
_FORMULA_START = ("=", "+", "-", "@", "\t", "\r")


def _safe(cell):
    """A text cell that a spreadsheet would read as a formula gets a leading apostrophe."""
    return "'" + cell if isinstance(cell, str) and cell.startswith(_FORMULA_START) else cell


def journalists_csv(conn, out_path: str, *, min_articles: int = 3, window_days: int = 365,
                    angle: str | None = None, outlet_type: str | None = None,
                    active_within_days: int | None = None, min_score: float | None = None) -> int:
    current = datetime.now(UTC)
    since = (current - timedelta(days=window_days)).strftime("%Y-%m-%dT%H:%M:%SZ")
    until = current.strftime("%Y-%m-%dT%H:%M:%SZ")   # a future-dated article does not count
    suppressed = {r[0] for r in conn.execute("SELECT email FROM suppression_list")}
    suppressed_names = {r[0] for r in conn.execute("SELECT name_hash FROM suppressed_names")}
    rows = conn.execute(
        """SELECT j.*, o.name AS outlet, o.type AS outlet_type FROM journalists j
           JOIN outlets o ON o.id = j.primary_outlet_id ORDER BY j.topic_score_365d DESC, j.full_name""").fetchall()
    written = 0
    with open(out_path, "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["journalist_id", "full_name", "outlet", "outlet_type", "status", "title", "desk",
                    "relevant_articles", "topic_score_365d", "angles", "best_contact", "contact_type",
                    "contact_status", "contact_source_url", "contact_collected_at",
                    "article_1_title", "article_1_url", "article_1_date",
                    "article_2_title", "article_2_url", "article_2_date",
                    "article_3_title", "article_3_url", "article_3_date"])
        for j in rows:
            if outlet_type and j["outlet_type"] != outlet_type:
                continue
            if min_score is not None and j["topic_score_365d"] < min_score:
                continue
            if name_hash(j["full_name"]) in suppressed_names:
                continue   # an erased person, e.g. a row re-created before the deletion
            contacts = conn.execute("SELECT * FROM contacts WHERE journalist_id = ?", (j["id"],)).fetchall()
            if any(c["type"] == "email" and c["value"].lower() in suppressed for c in contacts):
                continue   # the person asked not to be contacted
            # The newest copy represents a syndicated story; same date: the lower article id
            # (the Laravel admin page uses the same rule).
            articles = conn.execute(
                """SELECT COALESCE(a.syndication_of, a.id) AS story, a.title, a.canonical_url, a.published_at, a.angles
                   FROM article_authors aa JOIN articles a ON a.id = aa.article_id
                   WHERE aa.journalist_id = ? AND a.is_relevant = 1 AND a.published_at >= ? AND a.published_at <= ?
                   ORDER BY a.published_at DESC, a.id""", (j["id"], since, until)).fetchall()
            stories, seen = [], set()
            for a in articles:
                if a["story"] not in seen:
                    seen.add(a["story"])
                    stories.append(a)
            if len(stories) < min_articles:
                continue
            angles: dict[str, int] = {}
            for a in stories:
                for ang in jload(a["angles"], []):
                    angles[ang] = angles.get(ang, 0) + 1
            if angle and angle not in angles:
                continue
            if active_within_days is not None:
                cutoff = (current - timedelta(days=active_within_days)).strftime("%Y-%m-%dT%H:%M:%SZ")
                if not stories or stories[0]["published_at"] < cutoff:
                    continue
            best = best_contact(contacts)
            row = [j["id"], j["full_name"], j["outlet"], j["outlet_type"], j["status"], j["title"], j["desk"],
                   len(stories), j["topic_score_365d"],
                   " ".join(a for a, _ in sorted(angles.items(), key=lambda x: -x[1])),
                   best["value"] if best else "", best["type"] if best else "", best["status"] if best else "",
                   best["source_url"] if best else "", best["collected_at"] if best else ""]
            for a in stories[:3]:
                row += [a["title"], a["canonical_url"], (a["published_at"] or "")[:10]]
            row += [""] * (24 - len(row))
            w.writerow([_safe(c) for c in row])
            written += 1
    return written


def best_contact(contacts):
    emails = sorted((c for c in contacts if c["type"] == "email"), key=lambda c: STATUS_RANK.get(c["status"], 9))
    if emails:
        return emails[0]
    for kind in ("author_page", "social", "phone"):
        for c in contacts:
            if c["type"] == kind:
                return c
    return None
