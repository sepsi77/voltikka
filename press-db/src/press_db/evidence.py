"""Private byline evidence between daily ingestion and the weekly `press-db match` (VOL-125).

Table `pending_bylines` is a queue: one row per reading, which is what one enrichment of a price-relevant
article found out about its authors. Readings are never merged. `match` replays them in `id` order, so the
links, the observation times and the active namesake come out as if each reading had been linked at once.

A reading that names a suppressed or erased person loses the person, its whole raw byline and all its author
URLs. Nothing is cut out of the text and no URL is judged on its own: a person's name has more spellings and
neighbours than a rule can list, and a co-author's link can lead to the person's page. Every caller holds
the write transaction, so a suppression is either seen here or finds the row that was just written.
"""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, replace

from .bylines import parts, surname_first
from .db import jdump, jload
from .text import fold, name_hash, name_key

_WORD = re.compile(r"[^\W_]+")          # letters and digits: every other character is a boundary
_NAME_END = re.compile(r"[._'’\-]*")    # what bylines.parse can leave at the end of a name
_MAIL_NAME = re.compile(r"(\S+)@")       # the part of an e-mail address that can spell a name
_MAX_WORDS = 15                         # five names of up to three parts ("Anna-Liisa", "O'Brien")


@dataclass(frozen=True)
class Reading:
    """What one page said about the authors."""
    observed_at: str          # the page's publication time, else the time it was read
    people: list[dict]        # [{"name", "url"}] as the page gave them
    byline_raw: str | None

    @property
    def names(self) -> list[str]:
        return [p["name"] for p in self.people]

    @property
    def urls(self) -> dict[str, str | None]:
        return {p["name"]: p["url"] for p in self.people}

    def without(self, hashes: set[str], name: str | None = None) -> "Reading":
        """Without the people whose text.name_hash is in hashes; the same object when it names none of
        them. Of a suppressed person only the hash is stored. A caller that knows the name gives it too:
        the raw byline is then also compared folded, which finds spellings the hash does not."""
        gone = [p for p in self.people if name_hash(p["name"]) in hashes]
        if not gone and not _names(self.byline_raw, hashes, name):
            return self
        return replace(self, byline_raw=None, people=[{**p, "url": None} for p in self.people if p not in gone])


def _has(text: str | None, name: str) -> bool:
    """The folded name is in the folded text, as whole words."""
    return bool(fold(name)) and f" {fold(name)} " in f" {fold(text)} "


def _names(raw: str | None, hashes: set[str], name: str | None) -> bool:
    """The raw byline holds one of the hashed names (or name, when it is known). The text is searched as
    it is and as the parser reads it, without e-mail addresses, because an address can stand between two
    words of a name. In an address the dots separate the names and a hyphen belongs to one
    (anna-liisa.virtanen@). An entry "Virtanen, Anna" is compared as a whole, the other way round."""
    for text in {raw, *parts(raw), *(m.replace(".", " ") for m in _MAIL_NAME.findall(raw))} if raw else ():
        text = unicodedata.normalize("NFC", text)
        if name and _has(text, name):
            return True
        words = list(_WORD.finditer(text))
        for i, first in enumerate(words):
            for j, last in enumerate(words[i:i + _MAX_WORDS], i + 1):
                ends = range(last.end(), _NAME_END.match(text, last.end()).end() + 1)
                spellings = {text[first.start():end] for end in ends} | {" ".join(w[0] for w in words[i:j])}
                if any(name_hash(s) in hashes for s in spellings):
                    return True
    return any(name_hash(s) in hashes or (name and fold(s) == fold(name)) for s in surname_first(raw or ""))


def suppressed(conn) -> set[str]:
    return {r[0] for r in conn.execute("SELECT name_hash FROM suppressed_names")}


def reading(row) -> Reading:
    return Reading(row["observed_at"], jload(row["people"]), row["byline_raw"])


def waiting(conn, article_id: int) -> list[Reading]:
    """The article's readings, oldest first."""
    return [reading(r) for r in conn.execute(
        "SELECT * FROM pending_bylines WHERE article_id = ? ORDER BY id", (article_id,)).fetchall()]


def add(conn, article_id: int, found: Reading) -> None:
    """Queue one reading. One that names nobody only waits behind readings that do, as the newest raw
    byline; without them there is nobody to match, and the article gets its byline at once."""
    found = found.without(suppressed(conn))
    conn.execute("INSERT INTO pending_bylines (article_id, observed_at, people, byline_raw) VALUES (?, ?, ?, ?)",
                 (article_id, found.observed_at, jdump(found.people), found.byline_raw))
    _settle(conn, article_id)


def drop(conn, article_id: int) -> None:
    conn.execute("DELETE FROM pending_bylines WHERE article_id = ?", (article_id,))


def _settle(conn, article_id: int) -> None:
    """When no reading of the article names anyone, it waits for nobody: it gets the newest raw byline."""
    readings = waiting(conn, article_id)
    if readings and not any(r.people for r in readings):
        conn.execute("UPDATE articles SET byline_raw = ? WHERE id = ?", (readings[-1].byline_raw, article_id))
        drop(conn, article_id)


def naming(conn, name: str) -> list[tuple[int, int]]:
    """(article_id, outlet_id) of the waiting articles that name this person as an author."""
    key = name_key(name)
    return list(dict.fromkeys((r["article_id"], r["outlet_id"]) for r in conn.execute(
        "SELECT p.*, a.outlet_id FROM pending_bylines p JOIN articles a ON a.id = p.article_id ORDER BY p.id").fetchall()
        if key in map(name_key, reading(r).names)))


def take(conn, article_id: int, name: str) -> list[Reading]:
    """Take this person out of the article's waiting readings: what each reading said about them alone,
    oldest first. The colleagues keep waiting."""
    key, hashes, taken = name_key(name), suppressed(conn), []
    for row in conn.execute("SELECT * FROM pending_bylines WHERE article_id = ? ORDER BY id", (article_id,)).fetchall():
        found = reading(row).without(hashes)
        own = [p for p in found.people if name_key(p["name"]) == key]
        if own:
            taken.append(replace(found, people=own))
            conn.execute("UPDATE pending_bylines SET people = ?, byline_raw = ? WHERE id = ?",
                         (jdump([p for p in found.people if p not in own]), found.byline_raw, row["id"]))
    _settle(conn, article_id)
    return taken


def remove(conn, name: str, article_ids: list[int] | None = None) -> None:
    """Remove this person from the waiting readings (of these articles only, when given)."""
    changed = []
    for row in conn.execute("SELECT * FROM pending_bylines ORDER BY id").fetchall():
        if article_ids is not None and row["article_id"] not in article_ids:
            continue
        before = reading(row)
        after = before.without({name_hash(name)}, name)
        if after is not before:
            conn.execute("UPDATE pending_bylines SET people = ?, byline_raw = ? WHERE id = ?",
                         (jdump(after.people), after.byline_raw, row["id"]))
            changed.append(row["article_id"])
    for article_id in changed:   # only now: the newest byline itself can have named the person
        _settle(conn, article_id)
