"""Private byline evidence between daily ingestion and the weekly `press-db match` (VOL-125).

Table `pending_bylines`, one row per price-relevant article with a named person who is not linked to
a journalist yet. Each person keeps the author URL and the raw byline of the page that named them; the
row also has the newest raw byline of the article. A suppressed or erased name is removed from all of
them, also from the raw strings, which can name more people than were parsed. Every caller holds the
write transaction, so a name suppressed while a run is in flight never stays here.
"""

from __future__ import annotations

import re
from dataclasses import asdict, dataclass, field, replace

from .bylines import NAME_EDGE, NAME_SEPARATORS
from .db import jdump, jload
from .text import fold, name_hash, name_key

REDACTED = "[poistettu]"
# The characters of one word of a raw byline: everything but space, brackets, quotes and what ends a name
# for bylines.parse. A hyphen can be inside a name, so it is stripped from the ends of a candidate instead.
_IN_WORD = rf"[^\s()\[\]<>\"”“{re.escape(NAME_SEPARATORS + NAME_EDGE.replace('-', ''))}]"
_WORD = re.compile(rf"{_IN_WORD}*\w{_IN_WORD}*")
_EMAIL_WORD = re.compile(rf"{_IN_WORD}*@{_IN_WORD}*")
_EMAIL = re.compile(r"\S+@\S+")
_MAX_NAME_WORDS = 6   # bylines.is_person_name accepts at most 5


@dataclass(frozen=True)
class Person:
    """One author as one page named them."""
    name: str
    url: str | None = None
    byline_raw: str | None = None


@dataclass
class Evidence:
    people: list[Person] = field(default_factory=list)
    byline_raw: str | None = None

    @classmethod
    def of(cls, names: list[str], author_urls: dict[str, str], byline_raw: str | None) -> "Evidence":
        """One page's result."""
        return cls([Person(name, author_urls.get(name), byline_raw) for name in names], byline_raw)

    @property
    def names(self) -> list[str]:
        return [p.name for p in self.people]

    def added_to(self, earlier: "Evidence | None") -> "Evidence":
        """This result together with the evidence the article already has (an alias URL's result):
        both bylines' people get linked, each with the page that named them first. The newer raw
        byline is the article's."""
        if earlier is None:
            return self
        known = {name_key(name) for name in earlier.names}
        return Evidence(earlier.people + [p for p in self.people if name_key(p.name) not in known],
                        self.byline_raw or earlier.byline_raw)

    def redacted(self, hashes: set[str]) -> "Evidence":
        """Without the people whose name hash (text.name_hash) is in hashes."""
        raws = {raw: _redact_raw(raw, hashes) for raw in [self.byline_raw, *(p.byline_raw for p in self.people)]}
        removed = [p for p in self.people if name_hash(p.name) in hashes]
        names = {fold(n) for n in [p.name for p in removed] + [n for _, found in raws.values() for n in found]}
        if not names:
            return self

        def raw(value: str | None) -> str | None:
            clean = raws[value][0]
            # Safety net: a spelling the word search does not know. No raw byline is better than the name.
            return None if clean and any(n in fold(clean) for n in names) else clean

        # One link around two names gives both the same URL, which can be the removed person's page.
        urls = {p.url for p in removed}

        def url(value: str | None) -> str | None:
            return None if value in urls or any(f" {n} " in f" {fold(value)} " for n in names) else value

        return Evidence([replace(p, url=url(p.url), byline_raw=raw(p.byline_raw))
                         for p in self.people if p not in removed], raw(self.byline_raw))


def _redact_raw(raw: str | None, hashes: set[str]) -> tuple[str | None, list[str]]:
    """The raw byline with every hashed name replaced, and the names found. Only hashes of suppressed
    names are stored, so every run of up to six words is hashed and compared."""
    if not raw or not hashes:
        return raw, []
    # The parser drops an e-mail address before it reads the name, also one between its words.
    text = _EMAIL_WORD.sub(lambda m: " " * len(m[0]), raw)
    words = list(_WORD.finditer(text))
    out, names, pos, i = [], [], 0, 0
    while i < len(words):
        for j in range(min(len(words), i + _MAX_NAME_WORDS), i, -1):
            start, end = words[i].start(), words[j - 1].end()
            name = text[start:end].strip(NAME_EDGE)
            bare = name.strip(NAME_EDGE + ".'’")
            if {name_hash(name), name_hash(bare)} & hashes:
                out += [raw[pos:start], REDACTED]
                names.append(bare)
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
    row = conn.execute("SELECT people, byline_raw FROM pending_bylines WHERE article_id = ?", (article_id,)).fetchone()
    return Evidence([Person(**p) for p in jload(row[0])], row[1]) if row else None


def store(conn, article_id: int, found: Evidence | None) -> None:
    """Replace the article's evidence; None removes it. Evidence without people never waits."""
    if found is None:
        conn.execute("DELETE FROM pending_bylines WHERE article_id = ?", (article_id,))
        return
    conn.execute("INSERT OR REPLACE INTO pending_bylines (article_id, people, byline_raw) VALUES (?, ?, ?)",
                 (article_id, jdump([asdict(p) for p in found.people]), found.byline_raw))


def naming(conn, name: str) -> list[tuple[int, int]]:
    """(article_id, outlet_id) of the waiting articles that name this person as an author."""
    key = name_key(name)
    return [(r[0], r[1]) for r in conn.execute(
        "SELECT p.article_id, a.outlet_id, p.people FROM pending_bylines p JOIN articles a ON a.id = p.article_id "
        "ORDER BY p.article_id").fetchall() if key in (name_key(p["name"]) for p in jload(r[2]))]


def redact(conn, hashes: set[str], article_ids: list[int] | None = None) -> None:
    """Remove the hashed names from the waiting evidence (of these articles only, when given). When
    nobody is left to match, the article gets its redacted byline at once, as pipeline.apply does."""
    ids = [r[0] for r in conn.execute("SELECT article_id FROM pending_bylines")] if article_ids is None else article_ids
    for article_id in ids:
        found = load(conn, article_id)
        if found is None or (clean := found.redacted(hashes)) is found:
            continue
        store(conn, article_id, clean if clean.people else None)
        if not clean.people:
            conn.execute("UPDATE articles SET byline_raw = ? WHERE id = ?", (clean.byline_raw, article_id))
