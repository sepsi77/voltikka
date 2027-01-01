"""Discovery: Google News (DataForSEO), outlet RSS and news sitemaps, and archive sitemaps.

Every raw result is stored in `discoveries`. Screening marks each one strong / llm_yes / llm_no /
no_match, and only strong and llm_yes items become `articles`.
"""

from __future__ import annotations

import calendar
from concurrent.futures import ThreadPoolExecutor
import xml.etree.ElementTree as ET
from datetime import UTC, date, datetime, timedelta
from email.utils import parsedate_to_datetime

from .apis import ApiError, GoogleNews
from .db import now
from .ledger import BudgetExceeded
from .net import FetchError, Net, RobotsDisallowed
from .outlets import Outlets
from .text import screen
from .urls import normalize_url, slug_text

# A failed link is tried again in every run for 9 days. The tries go straight to Google and cost
# nothing; the span outlasts a week without a working run.
RESOLVE_RETRY_DAYS = 9

SCREEN_SYSTEM = (
    "You screen news headlines for a media-monitoring database. Topic:\n{topic}\n\n"
    "For each numbered item (headline, optional snippet or URL words) decide whether the article is "
    "probably mainly about this topic. Be inclusive when the headline is ambiguous but plausibly on "
    "topic; reject items where the topic would only be a passing mention. "
    'Answer with JSON: {{"relevant": [list of item numbers]}}.'
)


# Count of a run that is `failed` only because every wider archive search failed. The failure stays visible
# (status, exit code, Sentry Issue), but the outreach tally accepts the run like an `ok` one. As in an `ok`
# run, some of the price searches, feeds or links can have failed, but no kind of them failed completely.
PRICE_NEWS_COMPLETE = "price_news_complete"


# -- recording ------------------------------------------------------------------------------
def record(conn, topic: str, source: str, detail: str, url: str, title: str | None,
           snippet: str | None, published_at: str | None, outlet_hint: str | None = None) -> bool:
    cur = conn.execute(
        "INSERT OR IGNORE INTO discoveries (topic, source, detail, raw_url, title, snippet, published_at, found_at, "
        "outlet_hint) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        (topic, source, detail, url, (title or "").strip() or None, (snippet or "").strip()[:600] or None,
         published_at, now(), (outlet_hint or "").strip().lower() or None),
    )
    return cur.rowcount == 1


# -- Google News ----------------------------------------------------------------------------
def google_news(conn, settings, ledger, windows: list[tuple[str, str | None]], depth: int,
                site_queries: bool = False, outlets: Outlets | None = None) -> None:
    """windows: list of (label, tbs) pairs; tbs None means no date filter. The topic's broad queries
    run only in the daily window: a backfill covers the price queries alone."""
    gn = GoogleNews(settings, ledger)
    topic = settings.topic
    # (query, language, kind): narrow (the topic's queries), broad or site.
    jobs: list[tuple[str, str, str]] = [(q, lang, "narrow") for lang, qs in topic.queries.items() for q in qs]
    jobs += [(q, lang, "broad") for lang, qs in topic.broad_queries.items() for q in qs]
    if site_queries and outlets:
        seen = set()
        for o in outlets.core():
            domain = o["domains"][0]
            if domain in seen or o["config"].get("path_prefixes"):
                continue
            seen.add(domain)
            lang = o.get("language") or "fi"
            jobs.append((f"site:{domain} {topic.site_query.get(lang, topic.site_query.get('fi'))}", lang, "site"))

    def call(args):
        (label, tbs), (query, lang, kind) = args
        search = gn.search_site if kind == "site" else gn.search
        before = ledger.thread_spent()
        try:
            return label, query, kind, search(query, lang, depth, tbs), None
        except ApiError as exc:   # one failed search must not stop the others
            return label, query, kind, [], exc
        finally:
            ledger.add_cost(f"google_{kind}_cost", ledger.thread_spent() - before)

    done = {r[0] for r in conn.execute("SELECT detail FROM search_log")}
    work = [(w, j) for w in windows for j in jobs
            if w[0] == "daily" or (j[2] != "broad" and f"{j[0]} [{w[0]}]" not in done)]
    with ThreadPoolExecutor(max_workers=int(settings.get("google_news.parallel_calls", 8))) as pool:
        futures = [pool.submit(call, w) for w in work]
        for n, fut in enumerate(futures, 1):
            label, query, kind, items, exc = fut.result()   # BudgetExceeded propagates and stops the job
            ledger.count(f"google_{kind}_calls")
            if kind != "site":
                ledger.count("google_calls")
            # Apart: a broad search that works must not hide that every price search failed.
            ledger.outcome("google_broad_search" if kind == "broad" else "google_search", exc is None)
            if exc is not None:
                ledger.count("google_errors")
                ledger.error(f"{query} [{label}]: {exc}")
                ledger.flush()
                continue
            for item in items:
                ts = _date(item.get("timestamp"))
                if record(conn, topic.key, "query", f"{query} [{label}]", item["url"], item.get("title"),
                          item.get("snippet"), ts, item.get("source") or item.get("domain")):
                    ledger.count("google_items_new")
                    ledger.count(f"google_{kind}_items_new")
            if label != "daily":
                conn.execute("INSERT OR REPLACE INTO search_log (detail, items, done_at) VALUES (?, ?, ?)",
                             (f"{query} [{label}]", len(items), now()))
            ledger.flush()
            if n % 25 == 0:
                print(f"  google: {n}/{len(work)} calls", flush=True)


def daily_window(settings) -> list[tuple[str, str | None]]:
    return [("daily", settings.get("google_news.daily_window"))]


def month_windows(months: int, today: date | None = None) -> list[tuple[str, str]]:
    today = today or datetime.now(UTC).date()
    out = []
    y, m = today.year, today.month
    for _ in range(months):
        last = calendar.monthrange(y, m)[1]
        end = min(date(y, m, last), today)
        out.append((f"{y}-{m:02d}", f"cdr:1,cd_min:{m}/1/{y},cd_max:{end.month}/{end.day}/{end.year}"))
        y, m = (y, m - 1) if m > 1 else (y - 1, 12)
    return out


# -- feeds and sitemaps -----------------------------------------------------------------------
FEED_ROOTS = {"rss", "RDF", "feed", "urlset", "sitemapindex"}


def _root(xml) -> ET.Element:
    if isinstance(xml, ET.Element):
        return xml
    return ET.fromstring(xml.encode("utf-8") if isinstance(xml, str) else xml)


def parse_feed(xml_text) -> list[dict]:
    """RSS, Atom or a (news) sitemap (text or a parsed root) → list of {url, title, text, published}."""
    root = _root(xml_text)
    tag = _local(root.tag)
    items = []
    if tag in ("rss", "RDF"):
        for item in root.iter():
            if _local(item.tag) != "item":
                continue
            fields = {_local(c.tag): (c.text or "").strip() for c in item}
            cats = [c.text or "" for c in item if _local(c.tag) in ("category", "subject")]
            items.append({
                "url": fields.get("link") or fields.get("guid"),
                "title": fields.get("title"),
                "text": " ".join([fields.get("description", "")] + cats),
                "published": _date(fields.get("pubDate") or fields.get("date")),
            })
    elif tag == "feed":
        for entry in root:
            if _local(entry.tag) != "entry":
                continue
            link = next((c.get("href") for c in entry if _local(c.tag) == "link"), None)
            fields = {_local(c.tag): (c.text or "").strip() for c in entry}
            items.append({"url": link, "title": fields.get("title"), "text": fields.get("summary", ""),
                          "published": _date(fields.get("published") or fields.get("updated"))})
    elif tag == "urlset":
        for url in root:
            loc, title, published, texts = None, None, None, []
            for el in url.iter():
                name = _local(el.tag)
                value = (el.text or "").strip()
                if name == "loc" and loc is None:
                    loc = value
                elif name == "title":
                    title = title or value
                elif name in ("publication_date", "lastmod") and value:
                    published = published or value
                elif name == "Attribute":
                    texts.append(f"{el.get('name', '')} {el.get('value') or value}")
                elif name in ("keywords", "caption") and value:
                    texts.append(value)
            items.append({"url": loc, "title": title, "text": " ".join(texts), "published": _date(published)})
    return [i for i in items if i["url"]]


def sitemap_children(xml_text) -> list[tuple[str, str | None]]:
    root = _root(xml_text)
    if _local(root.tag) != "sitemapindex":
        return []
    out = []
    for sm in root:
        fields = {_local(c.tag): (c.text or "").strip() for c in sm}
        if fields.get("loc"):
            out.append((fields["loc"], fields.get("lastmod")))
    return out


def outlet_feeds(conn, settings, ledger, net: Net, outlets: Outlets) -> None:
    for o in outlets.core():
        cfg = o["config"]
        for url in cfg.get("rss_urls", []) + cfg.get("news_sitemap_urls", []):
            source = "rss" if url in cfg.get("rss_urls", []) else "sitemap"
            _ingest(conn, settings, ledger, net, url, source, since=None)


def archives(conn, settings, ledger, net: Net, outlets: Outlets, months: int) -> None:
    today = datetime.now(UTC).date()
    since = (today.replace(day=1) - timedelta(days=31 * (months - 1))).replace(day=1)
    for o in outlets.core():
        for spec in o["config"].get("archive", []):
            for url in _archive_urls(spec, since, today):
                _ingest(conn, settings, ledger, net, url, "archive", since=since)


def _archive_urls(spec: dict, since: date, today: date) -> list[str]:
    kind, tpl = spec["kind"], spec["url"]
    if kind == "sitemap":
        return [tpl]
    urls = []
    y, m = since.year, since.month
    while (y, m) <= (today.year, today.month):
        urls.append(tpl.format(yyyy=y, mm=f"{m:02d}", m=m))
        y, m = (y + 1, 1) if m == 12 else (y, m + 1)
    return list(dict.fromkeys(urls))   # yearly templates collapse to one URL per year


def _ingest(conn, settings, ledger, net: Net, url: str, source: str, since: date | None,
            depth: int = 0) -> None:
    try:
        xml_text = net.get_text(url)
    except RobotsDisallowed:   # an explicit Disallow; an unreadable robots.txt is a failure below
        ledger.count("feed_robots_disallowed")
        return
    except BudgetExceeded:
        raise   # stops the job; only per-feed errors are isolated
    except (FetchError, Exception) as exc:   # one broken feed must not stop discovery
        ledger.count("feed_errors")
        ledger.outcome("feed", False)
        ledger.error(f"{source} {url}: {exc}")
        return
    try:
        root = _root(xml_text)
    except ET.ParseError as exc:
        root, error = None, f"XML {exc}"
    else:
        error = None if _local(root.tag) in FEED_ROOTS else f"not a feed or sitemap (<{_local(root.tag)}>)"
    if error:
        ledger.count("feed_errors")
        ledger.outcome("feed", False)
        ledger.error(f"{source} {url}: {error}")
        return
    children = sitemap_children(root)
    if children and depth < 2:
        # A sitemap index is judged by its child feeds, which record their own outcomes: an index
        # whose every child fails must not count as a working feed.
        for child, lastmod in children[:500]:
            if since and lastmod and _date(lastmod) and _date(lastmod)[:10] < since.isoformat():
                continue
            _ingest(conn, settings, ledger, net, child, source, since, depth + 1)
        return
    ledger.outcome("feed", True)   # a valid feed with no items is still a success
    items = parse_feed(root)
    topic = settings.topic
    ledger.count(f"{source}_items_seen", len(items))
    for item in items:
        if since and item["published"] and item["published"][:10] < since.isoformat():
            continue
        text = " ".join(filter(None, [item["title"], item["text"], slug_text(item["url"])]))
        if source == "archive" and not screen(text, topic.strong, topic.weak):
            continue   # archives are large: keep only keyword hits
        if record(conn, topic.key, source, url, item["url"], item["title"], item["text"], item["published"]):
            ledger.count(f"{source}_items_new")


# -- screening and promotion ----------------------------------------------------------------
def screen_pending(conn, settings, ledger, llm) -> None:
    topic = settings.topic
    weak = []
    for row in conn.execute("SELECT id, title, snippet, raw_url, source FROM discoveries "
                            "WHERE screen = 'pending' AND topic = ?", (topic.key,)).fetchall():
        text = " ".join(filter(None, [row["title"], row["snippet"],
                                      slug_text(row["raw_url"]) if row["source"] != "query" else ""]))
        result = screen(text, topic.strong, topic.weak)
        if result == "strong":
            conn.execute("UPDATE discoveries SET screen = 'strong' WHERE id = ?", (row["id"],))
        elif result == "weak" and (row["title"] or row["source"] == "archive"):
            weak.append(row)
        else:
            conn.execute("UPDATE discoveries SET screen = 'no_match' WHERE id = ?", (row["id"],))
    size = int(settings.get("llm.screen_batch_size", 60))
    system = SCREEN_SYSTEM.format(topic=topic.archive_description or topic.description)
    for start in range(0, len(weak), size):
        batch = weak[start:start + size]
        lines = []
        for n, row in enumerate(batch, 1):
            label = row["title"] or slug_text(row["raw_url"])
            extra = f" — {row['snippet'][:200]}" if row["snippet"] else ""
            lines.append(f"{n}. {label}{extra}")
        result = llm.json(system, "\n".join(lines), max_tokens=800)
        keep = {int(n) for n in result.get("relevant", []) if str(n).isdigit()}
        for n, row in enumerate(batch, 1):
            conn.execute("UPDATE discoveries SET screen = ? WHERE id = ?",
                         ("llm_yes" if n in keep else "llm_no", row["id"]))
        ledger.count("screen_llm_batches")
        ledger.flush()


def promote(conn, settings, ledger, net: Net, outlets: Outlets) -> None:
    """Turn screened-in discoveries into articles (one per normalised URL).

    Google News links are google.com/goto redirects, resolved to the outlet URL without fetching
    the article. One article found by several queries or month windows has the same title, snippet
    and date, so only one of those links is resolved and the rest reuse its article.
    """
    topic = settings.topic
    # A failed resolution is retried in every run for RESOLVE_RETRY_DAYS after its first failure.
    # (Rows that failed before resolve_failed_at existed count from found_at.)
    rows = conn.execute(
        "SELECT * FROM discoveries WHERE topic = ? AND article_id IS NULL AND screen IN ('strong', 'llm_yes') "
        "AND (resolve_error IS NULL "
        "     OR COALESCE(resolve_failed_at, found_at) > strftime('%Y-%m-%dT%H:%M:%SZ', 'now', ?))",
        (topic.key, f"-{RESOLVE_RETRY_DAYS} days")).fetchall()

    # The publisher Google names is part of the key, so two outlets' identical wire copies (same
    # title, snippet and date) stay separate. Rows from before 004 have no hint; they only match
    # each other, so a new result for an old article is resolved once more (and then merged by URL).
    def key(r):
        if r["source"] != "query":
            return None
        return (r["title"] or "", r["snippet"] or "", (r["published_at"] or "")[:10], r["outlet_hint"] or "")

    known = {key(r): r["article_id"] for r in conn.execute(
        "SELECT title, snippet, published_at, source, outlet_hint, article_id FROM discoveries "
        "WHERE topic = ? AND source = 'query' AND article_id IS NOT NULL", (topic.key,))}
    pending, later, queued = [], [], set()
    for row in rows:
        k = key(row)
        if k and k in known:
            conn.execute("UPDATE discoveries SET article_id = ? WHERE id = ?", (known[k], row["id"]))
        elif k and k in queued:
            later.append(row)
        else:
            if k:
                queued.add(k)
            pending.append(row)

    def resolve(row):
        if row["source"] != "query":
            return row, row["raw_url"], None
        try:
            return row, net.resolve_google(row["raw_url"]), None
        except Exception as exc:
            return row, None, exc

    # Threads mostly sit out Google's interstitial delays, so more of them than CPU cores is fine.
    with ThreadPoolExecutor(max_workers=int(settings.get("google_news.resolve_threads", 8))) as pool:
        for n, (row, url, exc) in enumerate(pool.map(resolve, pending), 1):
            if exc is not None:
                conn.execute("UPDATE discoveries SET resolve_error = ?, resolve_failed_at = COALESCE(resolve_failed_at, ?) "
                             "WHERE id = ?", (str(exc)[:300], now(), row["id"]))
                ledger.count("resolve_errors")
                ledger.outcome("google_link", False)
                continue
            article_id = upsert_article(conn, topic.key, url, outlets, row)
            conn.execute("UPDATE discoveries SET article_id = ?, resolve_error = NULL WHERE id = ?",
                         (article_id, row["id"]))
            if key(row):
                known[key(row)] = article_id
            ledger.count("articles_linked")
            if row["source"] == "query":   # only Google links were resolved; feed rows are not
                ledger.outcome("google_link", True)
            if n % 200 == 0:
                ledger.flush()
                print(f"  promote: {n}/{len(pending)} resolved", flush=True)
    for row in later:
        if key(row) in known:
            conn.execute("UPDATE discoveries SET article_id = ? WHERE id = ?", (known[key(row)], row["id"]))
    ledger.flush()


def upsert_article(conn, topic: str, url: str, outlets: Outlets, row) -> int:
    key = normalize_url(url)
    found = conn.execute("SELECT article_id FROM article_urls WHERE url = ?", (key,)).fetchone()
    if found:
        return found[0]
    cur = conn.execute(
        "INSERT INTO articles (topic, canonical_url, outlet_id, title, description, published_at, "
        "discovered_at, discovered_via) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        (topic, key, outlets.for_url(key), row["title"], row["snippet"], row["published_at"], now(),
         row["source"]),
    )
    conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (key, cur.lastrowid))
    return cur.lastrowid


# -- helpers ----------------------------------------------------------------------------------
def _local(tag: str) -> str:
    return tag.rsplit("}", 1)[-1]


def _date(value: str | None) -> str | None:
    if not value:
        return None
    value = value.strip()
    if len(value) == 10 and value[4] == "-":
        return value + "T00:00:00Z" if _exists(value) else None
    if len(value) >= 25 and value[10] == " ":   # DataForSEO: "2026-03-06 00:00:00 +00:00"
        value = value[:10] + "T" + value[11:19] + value[20:]
    try:
        return datetime.fromisoformat(value.replace("Z", "+00:00")).astimezone(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")
    except ValueError:
        pass
    try:
        return parsedate_to_datetime(value).astimezone(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")
    except (TypeError, ValueError):
        return value[:10] if len(value) >= 10 and value[4] == "-" and _exists(value[:10]) else None


def _exists(day: str) -> bool:
    """False for a date that no calendar has, such as 2027-02-30."""
    try:
        date.fromisoformat(day)
    except ValueError:
        return False
    return True
