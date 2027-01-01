"""`press-db news`: the news archive as JSON Lines for internal consumers (VOL-125). Read only."""

from __future__ import annotations

import argparse
import json
import re
import sqlite3
import sys
from contextlib import closing
from datetime import datetime
from pathlib import Path

from .db import jload

# The only fields a consumer gets, in output order. Never an author, contact, evidence or outreach field.
FIELDS = ("canonical_url", "title", "outlet", "published_at", "enriched_at", "summary_fi", "angles", "llm_scope",
          "price_relevant")

# is_relevant too: a price story is always in the archive, but an image from before migration 008 (a
# rollback) stores it with in_archive = 0.
QUERY = """SELECT a.canonical_url, a.title, o.name AS outlet, a.published_at, a.enriched_at, a.summary_fi, a.angles,
                  a.llm_scope, a.is_relevant AS price_relevant
           FROM articles a LEFT JOIN outlets o ON o.id = a.outlet_id
           WHERE a.status = 'enriched' AND (a.in_archive = 1 OR a.is_relevant = 1) AND a.anonymised = 0
             AND a.enriched_at >= ? AND a.enriched_at < ?
           ORDER BY a.enriched_at, a.id"""


def bound(value: str) -> str:
    """An argparse type: exactly the stored format of enriched_at, so bounds compare as strings."""
    parts = re.fullmatch(r"([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2}):([0-9]{2})Z", value)
    try:
        if parts:
            datetime(*map(int, parts.groups()))
            return value
    except ValueError:
        pass   # an impossible date or time
    raise argparse.ArgumentTypeError(f"{value!r} is not a UTC time like 2027-01-01T07:30:00Z")


def articles(database: Path, since: str, until: str) -> list[dict]:
    """The archive's articles with enriched_at in [since, until), by enriched_at, then article id."""
    uri = f"{database.resolve().as_uri()}?mode=ro"   # encoded: a # or ? in the path stays a path
    with closing(sqlite3.connect(uri, uri=True, timeout=60)) as conn:
        conn.row_factory = sqlite3.Row
        rows = conn.execute(QUERY, (since, until)).fetchall()
    return [{**{key: row[key] for key in FIELDS}, "angles": jload(row["angles"], []),
             "price_relevant": bool(row["price_relevant"])} for row in rows]


def run(database: Path, since: str, until: str) -> int:
    try:
        found = articles(database, since, until)
    except sqlite3.Error as exc:
        print(f"news: cannot read {database}: {exc} (it must exist and have migration 008; this command never "
              "creates or migrates it)", file=sys.stderr)
        return 1
    # Bytes, because the locale's encoding can be ASCII. Nothing is written before every line is ready.
    lines = "".join(json.dumps(article, ensure_ascii=False) + "\n" for article in found)
    sys.stdout.buffer.write(lines.encode("utf-8"))
    sys.stdout.buffer.flush()
    return 0
