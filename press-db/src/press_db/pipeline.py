"""fetch_and_enrich: fetch each new article, extract metadata and byline, enrich with one LLM call,
store the result, link journalists, then link syndicated copies.

Workers do network work only (fetch, extract, LLM); the main thread does every database write.
Full article text stays in memory for the duration of one article and is never stored.
"""

from __future__ import annotations

from concurrent.futures import FIRST_COMPLETED, ThreadPoolExecutor, wait
import re
from dataclasses import dataclass, field
from datetime import datetime, timedelta

from .apis import LLM
from .bylines import is_person_name
from .db import jdump, jload, now
from .discover import _date as iso_utc
from .enrich import build_prompt, clean
from .extract import Extracted, extract
from .ledger import BudgetExceeded
from .net import FetchError, Net, RobotsDisallowed, RobotsUnavailable
from .outlets import Outlets
from .people import link_authors
from .text import fold, similarity
from .urls import normalize_url


@dataclass
class Outcome:
    article_id: int
    retry: bool = False
    error: str | None = None
    fetch_method: str = "none"
    final_url: str | None = None
    ext: Extracted | None = None
    title: str | None = None
    description: str | None = None
    published_at: str | None = None
    llm_scope: str = "none"
    enriched: dict = field(default_factory=dict)


def fetch_and_enrich(conn, settings, ledger, limit: int | None = None, retry_no_author: bool = False) -> None:
    sections = settings.get("content_types") or {}
    outlets = Outlets(conn)
    net = Net(settings, ledger)
    llm = LLM(settings, ledger)
    agency_names = settings.topic.agencies + outlets.names()
    max_attempts = int(settings.get("max_attempts", 3))
    limit = limit or settings.get("max_articles_per_run")
    sql = ("SELECT * FROM articles WHERE topic = ? AND (status = 'new' OR (status = 'failed' AND attempts < ?)) "
           "ORDER BY published_at IS NULL, published_at DESC")
    params: list = [settings.topic.key, max_attempts]
    if limit:
        sql += " LIMIT ?"
        params.append(int(limit))
    if retry_no_author:
        # Re-read relevant pages that were fetched but gave no byline (after a selector fix).
        conn.execute("UPDATE articles SET status = 'new', attempts = 0 WHERE topic = ? AND status = 'enriched' "
                     "AND is_relevant = 1 AND author_source = 'none' "
                     "AND content_type = 'article'", (settings.topic.key,))
    rows = [dict(r) for r in conn.execute(sql, params)]

    def work(row: dict) -> Outcome:
        outlet = outlets.get(row["outlet_id"])
        cfg = outlet["config"]
        out = Outcome(row["id"])
        page = None
        try:
            page = net.fetch_page(row["canonical_url"])
        except RobotsDisallowed:
            out.error = "robots.txt disallows"
        except RobotsUnavailable as exc:
            # Never fetched and never head-only: a failed attempt even at the limit, where the
            # selector stops retrying.
            out.error = str(exc)[:300]
            out.retry = True
            return out
        except FetchError as exc:
            out.error = str(exc)[:300]
            if row["attempts"] + 1 < max_attempts:
                out.retry = True
                return out
        if page:
            out.fetch_method, out.final_url = page.method, page.url
            out.ext = extract(page.html, page.url, agency_names, cfg.get("byline_selector"),
                              max_text=int(settings.get("llm.max_body_chars", 6000)) + 2000)
        ext = out.ext
        out.title = (ext.title if ext else None) or row["title"]
        out.description = (ext.description if ext else None) or row["description"]
        out.published_at = iso_utc((ext.published_at if ext else None) or row["published_at"])
        restricted = bool(cfg.get("ai_restricted"))
        body = None
        if ext and not restricted and ext.text:
            body = ext.text[: int(settings.get("llm.max_body_chars", 6000))]
        out.llm_scope = "body" if body else "head"
        want_byline = bool(body) and not ext.people and not ext.agencies
        system, user = build_prompt(
            settings, outlet=outlet["name"], title=out.title, description=out.description,
            published=out.published_at, url=row["canonical_url"], tags=ext.tags if ext else [],
            body=body, want_byline=want_byline)
        result = llm.json(system, user)
        shown = "\n".join(filter(None, [out.title, out.description, " ".join(ext.tags if ext else []), body]))
        out.enriched = clean(settings, result, shown_text=shown,
                             byline_text=(body or "")[: int(settings.get("llm.byline_chars", 2000))]
                             if want_byline else "",
                             agency_names=agency_names)
        return out

    stopped = None
    with ThreadPoolExecutor(max_workers=int(settings.get("workers", 6))) as pool:
        pending = {pool.submit(work, r): r for r in rows}
        while pending:
            done, _ = wait(pending, return_when=FIRST_COMPLETED)
            for fut in done:
                row = pending.pop(fut)
                try:
                    outcome = fut.result()
                except BudgetExceeded as exc:
                    stopped = str(exc)
                    continue
                except Exception as exc:   # one bad article must not stop the run
                    if not _enriched_this_run(conn, row):
                        conn.execute("UPDATE articles SET status = 'failed', attempts = attempts + 1, fetch_error = ? "
                                     "WHERE id = ?", (f"{type(exc).__name__}: {exc}"[:300], row["id"]))
                    ledger.count("errors")
                    ledger.outcome("article", False)
                    ledger.error(f"article {row['id']}: {type(exc).__name__}: {exc}")
                    continue
                try:
                    ledger.outcome("article", apply(conn, outlets, row, outcome, ledger, sections))
                except Exception as exc:   # one bad row must not stop the run or leave a transaction open
                    if conn.in_transaction:
                        conn.execute("ROLLBACK")
                    if not _enriched_this_run(conn, row):
                        conn.execute("UPDATE articles SET status = 'failed', attempts = attempts + 1, fetch_error = ? "
                                     "WHERE id = ?", (f"store: {type(exc).__name__}: {exc}"[:300], row["id"]))
                    ledger.count("errors")
                    ledger.outcome("article", False)
                    ledger.error(f"article {row['id']} store: {type(exc).__name__}: {exc}")
            ledger.flush()
            if stopped:
                for fut in pending:
                    fut.cancel()
                pending = {f: r for f, r in pending.items() if not f.cancelled() and not f.done()}
                wait(pending)
                pending = {}
    link_syndication(conn, settings.topic.key)
    if stopped:
        ledger.error(stopped)
        raise BudgetExceeded(stopped)


def _enriched_this_run(conn, row: dict) -> str | None:
    """The llm_scope of an article that an alias URL's result enriched earlier in this run (the row
    was selected unenriched and is enriched now), else None."""
    current = conn.execute("SELECT status, llm_scope FROM articles WHERE id = ?", (row["id"],)).fetchone()
    if current and current["status"] == "enriched" and row["status"] != "enriched":
        return current["llm_scope"] or "none"
    return None


def apply(conn, outlets: Outlets, row: dict, o: Outcome, ledger, sections: dict) -> bool:
    """Store one outcome. Returns False for a retry (the article is not enriched this run)."""
    already = _enriched_this_run(conn, row)
    if o.retry:
        if already:   # an alias already enriched this article in this run: do not mark it failed
            ledger.count("retry_after_alias_enriched")
            return True
        conn.execute("UPDATE articles SET status = 'failed', attempts = attempts + 1, fetch_error = ? WHERE id = ?",
                     (o.error, row["id"]))
        ledger.count("fetch_retry")
        return False
    if already == "body" and o.llm_scope != "body":
        # A body-scope enrichment from an alias this run beats this head-only one; keep only the URLs.
        for url in filter(None, [o.final_url, o.ext.canonical if o.ext else None]):
            conn.execute("INSERT OR IGNORE INTO article_urls (url, article_id) VALUES (?, ?)",
                         (normalize_url(url), row["id"]))
        ledger.count("head_only_after_alias_enriched")
        return True
    conn.execute("BEGIN")
    article_id = row["id"]
    canonical = row["canonical_url"]
    if o.ext:
        for url in filter(None, [o.final_url, o.ext.canonical]):
            key = normalize_url(url)
            owner = conn.execute("SELECT article_id FROM article_urls WHERE url = ?", (key,)).fetchone()
            if owner and owner[0] != article_id:
                # The page is an article we already have under another URL: fold this row into it.
                target = owner[0]
                conn.execute("UPDATE OR IGNORE article_urls SET article_id = ? WHERE article_id = ?", (target, article_id))
                conn.execute("UPDATE discoveries SET article_id = ? WHERE article_id = ?", (target, article_id))
                conn.execute("DELETE FROM articles WHERE id = ?", (article_id,))
                ledger.count("merged_duplicate_url")
                survivor = conn.execute("SELECT status, canonical_url FROM articles WHERE id = ?", (target,)).fetchone()
                if survivor["status"] not in ("new", "failed"):
                    conn.execute("COMMIT")
                    return True
                # The surviving article has no enrichment yet: store this one on it.
                article_id, canonical = target, survivor["canonical_url"]
                continue
            if not owner:
                conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (key, article_id))
        if o.ext.canonical:
            canonical = normalize_url(o.ext.canonical)
    outlet_id = outlets.for_url(canonical)
    e = o.enriched
    ext = o.ext
    relevant = e["is_relevant"]
    people = (ext.people if ext and ext.people else e["byline_people"])
    agencies = list(dict.fromkeys((ext.agencies if ext else []) + e["byline_agencies"]))
    if ext and (ext.people or ext.agencies):
        author_source = ext.author_source
    elif e["byline_people"] or e["byline_agencies"]:
        author_source = "llm"
    else:
        author_source = "none"
    byline_raw = (ext.byline_raw if ext and ext.byline_raw else ", ".join(e["byline_people"] + e["byline_agencies"])) or None
    content_type = "article"
    for title in [o.title] + (ext.alt_titles if ext else []):
        content_type = classify(sections, title, canonical)
        if content_type != "article":
            break   # "Vieraskynä | …" often appears only in og:title
    guest = content_type != "article"
    if guest:
        ledger.count(f"content_{content_type}")
    conn.execute(
        """UPDATE articles SET canonical_url = ?, outlet_id = ?, title = ?, description = ?, published_at = ?,
           status = 'enriched', attempts = attempts + 1, fetch_method = ?, fetch_error = ?, author_source = ?,
           byline_raw = ?, agency_bylines = ?, is_relevant = ?, angles = ?, summary_fi = ?,
           mentions_voltikka = ?, competitors_mentioned = ?, llm_scope = ?, enriched_at = ?, content_type = ?,
           voltikka_alias_match = ?, links_voltikka = ?
           WHERE id = ?""",
        (canonical, outlet_id, o.title, (o.description or "")[:600] or None, o.published_at, o.fetch_method,
         o.error, author_source, byline_raw if relevant else None, jdump(agencies), int(relevant),
         jdump(e["angles"]), e["summary_fi"], int(e["mentions_voltikka"]), jdump(e["competitors_mentioned"]),
         o.llm_scope, now(), content_type, _flag(e.get("voltikka_alias_match")), _links(o), article_id),
    )
    conn.execute("DELETE FROM quoted_sources WHERE article_id = ?", (article_id,))
    if relevant:
        conn.executemany(
            "INSERT INTO quoted_sources (article_id, organisation, person_name, person_title) VALUES (?, ?, ?, ?)",
            [(article_id, q["organisation"], q["person_name"], q["person_title"]) for q in e["quoted_sources"]])
        if not guest:
            link_authors(conn, article_id, outlet_id, o.published_at, people,
                         ext.author_urls if ext else {}, byline_raw)
    conn.execute("COMMIT")
    ledger.count("enriched")
    ledger.count("relevant" if relevant else "not_relevant")
    return True


def _flag(value) -> int | None:
    return None if value is None else int(bool(value))


def _links(o: Outcome) -> int | None:
    """links_voltikka: 1/0 when the content root was read and used (body scope); NULL for a head-only
    enrichment (ai_restricted outlet, no body text) or no page."""
    return int(o.ext.links_voltikka) if o.ext and o.llm_scope == "body" else None


def classify(content_types: dict, title: str | None, url: str) -> str:
    """Content type from settings.content_types: {type: {title: regex, url: regex}}.

    Titles are matched ASCII-folded; URLs in full (host and path), lowercased. Default "article".
    """
    for kind, rules in content_types.items():
        if rules.get("title") and re.search(rules["title"], fold(title or "")):
            return kind
        if rules.get("url") and re.search(rules["url"], url.lower()):
            return kind
    return "article"


def reclassify(conn, settings) -> dict:
    """Re-map outlets and apply settings.content_types to stored articles (after config edits).
    Non-article pages lose their author links;
    a journalist left with no article at all is removed (their rows came only from such pages).

    A journalist with an outreach conversation is never hard-deleted here (VOL-58 review M1):
    SQLite can give a deleted highest id to the next new journalist, who would then inherit the
    conversation. The row stays with status `invalid_name` (name rules tightened; author links
    removed) or `orphan` (no article left), which `outreach.first_message_block` blocks. GDPR
    erasure stays `people.delete`."""
    types = settings.get("content_types") or {}
    outlets = Outlets(conn)
    changed = _clean_names(conn)
    conn.execute("BEGIN")
    for r in conn.execute("SELECT id, title, canonical_url, content_type, outlet_id FROM articles "
                          "WHERE status = 'enriched'").fetchall():
        outlet_id = outlets.index.find(r["canonical_url"])
        if outlet_id and outlet_id != r["outlet_id"]:
            conn.execute("UPDATE articles SET outlet_id = ? WHERE id = ?", (outlet_id, r["id"]))
            changed += 1
        kind = classify(types, r["title"], r["canonical_url"])
        if kind != r["content_type"]:
            conn.execute("UPDATE articles SET content_type = ? WHERE id = ?", (kind, r["id"]))
            changed += 1
        if kind != "article":
            conn.execute("DELETE FROM article_authors WHERE article_id = ?", (r["id"],))
    outreach = "SELECT journalist_id FROM outreach_threads WHERE journalist_id IS NOT NULL"
    kept = {r[0] for r in conn.execute(outreach)}
    for j in conn.execute("SELECT id, full_name, status FROM journalists").fetchall():
        if not is_person_name(j["full_name"]):   # name rules tightened since the row was created
            if j["id"] not in kept:
                conn.execute("DELETE FROM journalists WHERE id = ?", (j["id"],))
            elif j["status"] != "invalid_name":
                conn.execute("DELETE FROM article_authors WHERE journalist_id = ?", (j["id"],))
                conn.execute("UPDATE journalists SET status = 'invalid_name' WHERE id = ?", (j["id"],))
            else:
                continue
            changed += 1
    orphans = conn.execute("DELETE FROM journalists WHERE id NOT IN (SELECT journalist_id FROM article_authors) "
                           f"AND id NOT IN ({outreach})").rowcount
    changed += conn.execute("UPDATE journalists SET status = 'orphan' WHERE status NOT IN ('invalid_name', 'orphan') "
                            "AND id NOT IN (SELECT journalist_id FROM article_authors) "
                            f"AND id IN ({outreach})").rowcount
    conn.execute("COMMIT")
    return {"reclassified": changed, "journalists_removed": orphans}


def _clean_names(conn) -> int:
    """Rename journalists whose stored name carries a newsroom code ("Anni Lassila HS"), merging into
    an existing row of the clean name at the same outlet or owner group."""
    from .bylines import parse
    from .people import merge
    from .text import name_key

    fixed = 0
    for j in conn.execute("SELECT j.id, j.full_name, j.primary_outlet_id, o.grp FROM journalists j "
                          "JOIN outlets o ON o.id = j.primary_outlet_id").fetchall():
        people = parse(j["full_name"], []).people
        if len(people) != 1 or people[0] == j["full_name"]:
            continue
        clean = people[0]
        other = conn.execute(
            "SELECT j2.id FROM journalists j2 JOIN outlets o2 ON o2.id = j2.primary_outlet_id "
            "WHERE j2.name_key = ? AND j2.id != ? AND (j2.primary_outlet_id = ? OR (o2.grp IS NOT NULL AND o2.grp = ?)) "
            "ORDER BY j2.id LIMIT 1", (name_key(clean), j["id"], j["primary_outlet_id"], j["grp"])).fetchone()
        if other:
            merge(conn, other[0], j["id"])
        else:
            conn.execute("UPDATE journalists SET full_name = ?, name_key = ? WHERE id = ?",
                         (clean, name_key(clean), j["id"]))
        fixed += 1
    return fixed


def link_syndication(conn, topic: str) -> int:
    """Link syndicated copies to one canonical article (the earliest found).

    A pair is a copy when titles are at least 90 % similar, publication dates are at most one day
    apart, and the bylines agree: the same people, or the same agency when neither names a person,
    or no byline on either side with titles at least 97 % similar. Every copy keeps its own URL and
    outlet; syndication_of points to the canonical one.
    """
    rows = [dict(r) for r in conn.execute(
        "SELECT a.id, a.title, a.published_at, a.agency_bylines, a.syndication_of, "
        "(SELECT group_concat(journalist_id) FROM (SELECT journalist_id FROM article_authors "
        " WHERE article_id = a.id ORDER BY journalist_id)) AS people "
        "FROM articles a WHERE a.topic = ? AND a.status = 'enriched' AND a.title IS NOT NULL "
        "AND a.published_at IS NOT NULL ORDER BY a.id", (topic,))]
    by_day: dict[str, list[dict]] = {}
    for r in rows:
        by_day.setdefault(r["published_at"][:10], []).append(r)
    linked = 0
    for r in rows:
        if r["syndication_of"]:
            continue
        day = datetime.fromisoformat(r["published_at"][:10])
        for delta in (-1, 0, 1):
            for other in by_day.get((day + timedelta(days=delta)).date().isoformat(), []):
                if other["id"] >= r["id"] or other["syndication_of"] == r["id"]:
                    continue
                if not _same_story(r, other):
                    continue
                root = other["syndication_of"] or other["id"]
                conn.execute("UPDATE articles SET syndication_of = ? WHERE id = ?", (root, r["id"]))
                r["syndication_of"] = root
                linked += 1
                break
            if r["syndication_of"]:
                break
    return linked


def _same_story(a: dict, b: dict) -> bool:
    sim = similarity(a["title"], b["title"])
    if sim < 0.9:
        return False
    if a["people"] or b["people"]:
        return a["people"] == b["people"]
    agencies_a = {fold(x) for x in jload(a["agency_bylines"], [])}
    agencies_b = {fold(x) for x in jload(b["agency_bylines"], [])}
    if agencies_a or agencies_b:
        return agencies_a == agencies_b
    return sim >= 0.97
