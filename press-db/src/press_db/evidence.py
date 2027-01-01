"""Private byline evidence between daily ingestion and the weekly `press-db match` (VOL-125).

Table `pending_bylines`, one row per price-relevant article with a named person who is not linked to
a journalist yet. A suppressed or erased name is removed from all three parts: the people, the author
URLs and the raw byline string, which can name more people than were parsed from it. Every caller
holds the write transaction, so a name suppressed while a run is in flight never stays here.
"""

from __future__ import annotations

import re
from dataclasses import dataclass, field

from .db import jdump, jload
from .text import fold, name_hash, name_key

REDACTED = "[poistettu]"
_WORD = re.compile(r"[^\s,;:&+/|()\[\]<>\"”–—]+")
_EMAIL = re.compile(r"\S+@\S+")
_MAX_NAME_WORDS = 6   # bylines.is_person_name accepts at most 5


@dataclass
class Evidence:
    people: list[str] = field(default_factory=list)
    author_urls: dict[str, str] = field(default_factory=dict)
    byline_raw: str | None = None

    def added_to(self, earlier: "Evidence | None") -> "Evidence":
        """This result together with the evidence the article already has (an alias URL's result):
        both bylines' people get linked; the newer raw byline wins."""
        if earlier is None:
            return self
        return Evidence(list(dict.fromkeys(earlier.people + self.people)),
                        {**self.author_urls, **earlier.author_urls}, self.byline_raw or earlier.byline_raw)

    def redacted(self, hashes: set[str]) -> "Evidence":
        """Without the people whose name hash (text.name_hash) is in hashes."""
        raw, names = _redact_raw(self.byline_raw, hashes)
        names += [n for n in [*self.people, *self.author_urls] if name_hash(n) in hashes]
        if not names:
            return self
        removed_urls = {url for name, url in self.author_urls.items() if name_hash(name) in hashes}
        return Evidence(
            [p for p in self.people if name_hash(p) not in hashes],
            # One link around two names gives both the same URL, which can be the removed person's page.
            {name: url for name, url in self.author_urls.items() if url not in removed_urls
             and not any(f" {fold(n)} " in f" {fold(url)} " for n in names)},
            raw)


def _redact_raw(raw: str | None, hashes: set[str]) -> tuple[str | None, list[str]]:
    """The raw byline with every hashed name replaced, and the names found. Only hashes of suppressed
    names are stored, so every run of up to six words is hashed and compared."""
    if not raw or not hashes:
        return raw, []
    words = list(_WORD.finditer(raw))
    out, names, pos, i = [], [], 0, 0
    while i < len(words):
        for j in range(min(len(words), i + _MAX_NAME_WORDS), i, -1):
            start, end = words[i].start(), words[j - 1].end()
            name = raw[start:end]
            if {name_hash(name), name_hash(name.strip(".-'’"))} & hashes:
                out += [raw[pos:start], REDACTED]
                names.append(name.strip(".-'’"))
                pos, i = end, j
                break
        else:
            i += 1
    if not names:
        return raw, []
    # An e-mail address beside a removed name can be that person's.
    return _EMAIL.sub("", "".join(out) + raw[pos:]).strip(), names


def suppressed(conn) -> set[str]:
    return {r[0] for r in conn.execute("SELECT name_hash FROM suppressed_names")}


def load(conn, article_id: int) -> Evidence | None:
    row = conn.execute("SELECT people, author_urls, byline_raw FROM pending_bylines WHERE article_id = ?",
                       (article_id,)).fetchone()
    return Evidence(jload(row[0]), jload(row[1]), row[2]) if row else None


def store(conn, article_id: int, found: Evidence | None) -> None:
    """Replace the article's evidence; None removes it."""
    if found is None:
        conn.execute("DELETE FROM pending_bylines WHERE article_id = ?", (article_id,))
        return
    conn.execute("INSERT OR REPLACE INTO pending_bylines (article_id, people, author_urls, byline_raw) "
                 "VALUES (?, ?, ?, ?)", (article_id, jdump(found.people), jdump(found.author_urls), found.byline_raw))


def naming(conn, name: str) -> list[tuple[int, int]]:
    """(article_id, outlet_id) of the waiting articles that name this person as an author."""
    key = name_key(name)
    return [(r[0], r[1]) for r in conn.execute(
        "SELECT p.article_id, a.outlet_id, p.people FROM pending_bylines p JOIN articles a ON a.id = p.article_id "
        "ORDER BY p.article_id").fetchall() if key in map(name_key, jload(r[2]))]


def redact(conn, hashes: set[str], article_ids: list[int] | None = None) -> None:
    """Remove the hashed names from the waiting evidence (of these articles only, when given)."""
    ids = [r[0] for r in conn.execute("SELECT article_id FROM pending_bylines")] if article_ids is None else article_ids
    for article_id in ids:
        found = load(conn, article_id)
        if found and (clean := found.redacted(hashes)) is not found:
            store(conn, article_id, clean)
