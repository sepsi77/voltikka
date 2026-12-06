"""Article page extraction: metadata and byline from JSON-LD, meta tags and the byline element.

Only public markup is read. Paywalled body text is never worked around; when the byline is not in
the public markup the article keeps author_source = none.
"""

from __future__ import annotations

import json
import re
from dataclasses import dataclass, field
from urllib.parse import urljoin, urlsplit

from bs4 import BeautifulSoup

from .bylines import Byline, parse

ARTICLE_TYPES = {
    "NewsArticle", "Article", "ReportageNewsArticle", "AnalysisNewsArticle", "OpinionNewsArticle",
    "BackgroundNewsArticle", "ReviewNewsArticle", "BlogPosting", "LiveBlogPosting", "Report",
}
META_AUTHOR = [
    ("property", "article:author"), ("property", "og:article:author"), ("name", "author"),
    ("name", "byl"), ("name", "parsely-author"), ("name", "sailthru.author"), ("name", "dc.creator"),
]
OWN_DOMAIN = "voltikka.fi"
GENERIC_BYLINE = [
    '[itemprop="author"] [itemprop="name"]', '[rel="author"]', ".byline", '[class*="byline"]',
    '[class*="author-name"]', '[class*="authorName"]', '[class*="author__name"]',
]


@dataclass
class Extracted:
    canonical: str | None = None
    title: str | None = None
    description: str | None = None
    published_at: str | None = None
    tags: list[str] = field(default_factory=list)
    people: list[str] = field(default_factory=list)
    agencies: list[str] = field(default_factory=list)
    author_source: str = "none"          # jsonld | meta | html | llm | none
    byline_raw: str | None = None
    author_urls: dict[str, str] = field(default_factory=dict)   # person name -> author page URL
    alt_titles: list[str] = field(default_factory=list)          # og:title and <title>, for content typing
    text: str = ""                       # body text, kept in memory only
    # An <a href> in the content root points to voltikka.fi or a subdomain. Meaningful only when
    # the body text was used (pipeline stores NULL for a head-only enrichment).
    links_voltikka: bool = False


def extract(html: str, page_url: str, agency_names: list[str], byline_selector: str | None = None,
            max_text: int = 8000) -> Extracted:
    soup = BeautifulSoup(html, "lxml")
    out = Extracted()
    article = _jsonld_article(soup)

    canonical = soup.find("link", rel="canonical")
    out.canonical = (canonical.get("href") if canonical else None) or _meta(soup, "property", "og:url")
    if out.canonical:
        out.canonical = urljoin(page_url, out.canonical)
    out.title = (article or {}).get("headline") or _meta(soup, "property", "og:title") or (
        soup.title.get_text(strip=True) if soup.title else None)
    out.alt_titles = [t for t in (_meta(soup, "property", "og:title"),
                                  soup.title.get_text(strip=True) if soup.title else None) if t]
    out.description = _meta(soup, "name", "description") or _meta(soup, "property", "og:description")
    out.published_at = (article or {}).get("datePublished") or _meta(soup, "property", "article:published_time")
    out.tags = [m.get("content", "") for m in soup.find_all("meta", property="article:tag") if m.get("content")]

    combined = Byline()
    person_source: str | None = None
    sources: list[str] = []
    raws: list[str] = []

    # 1. JSON-LD
    if article:
        names, urls = _jsonld_authors(article.get("author"))
        found = Byline()
        for n in names:
            found.add(parse(n, agency_names))
        if found.people or found.agencies:
            combined.add(found)
            sources.append("jsonld")
            person_source = "jsonld" if found.people else None
            raws.append(", ".join(names))
            for person in found.people:
                if urls.get(person):
                    out.author_urls[person] = urljoin(page_url, urls[person])

    # 2. meta tags (only when JSON-LD gave no person)
    if not combined.people:
        for attr, key in META_AUTHOR:
            value = _meta(soup, attr, key)
            if value and not value.startswith("http"):
                found = parse(value, agency_names)
                if found.people or found.agencies:
                    combined.add(found)
                    sources.append("meta")
                    person_source = person_source or ("meta" if found.people else None)
                    raws.append(value)
                    break

    # 3. visible byline element
    if not combined.people:
        for selector in ([byline_selector] if byline_selector else []) + GENERIC_BYLINE:
            try:
                nodes = soup.select(selector)[:6]
            except Exception:
                continue
            found = Byline()
            texts = []
            for node in nodes:
                text = node.get_text(" ", strip=True)
                if text and len(text) <= 160:
                    texts.append(text)
                    parsed = parse(text, agency_names)
                    found.add(parsed)
                    href = node.get("href") if node.name == "a" else None
                    for person in parsed.people:
                        if href and person not in out.author_urls:
                            out.author_urls[person] = urljoin(page_url, href)
            if found.people or (found.agencies and not combined.agencies):
                combined.add(found)
                sources.append("html")
                person_source = person_source or ("html" if found.people else None)
                raws.append(" | ".join(texts))
                if found.people:
                    break

    out.people, out.agencies = combined.people, combined.agencies
    if sources:
        out.author_source = person_source or sources[0]
    out.byline_raw = " / ".join(dict.fromkeys(r for r in raws if r)) or None
    root = content_root(soup)
    out.text = _root_text(root, max_text)
    out.links_voltikka = links_to(root, page_url, OWN_DOMAIN)
    return out


def content_root(soup: BeautifulSoup):
    """The element the body text comes from (page chrome removed): <article>, else <main>, else <body>."""
    for tag in soup(["script", "style", "noscript", "nav", "header", "footer", "aside", "form", "svg"]):
        tag.decompose()
    return soup.find("article") or soup.find("main") or soup.body or soup


def links_to(root, page_url: str, domain: str) -> bool:
    """True when an http(s) <a href> under root, resolved against the page URL, has the host domain
    or a subdomain of it. The host is parsed: "voltikka.fi.evil.com" is not voltikka.fi."""
    for a in root.find_all("a", href=True):
        try:
            parts = urlsplit(urljoin(page_url, a["href"].strip()))
            host = (parts.hostname or "").rstrip(".")
        except ValueError:
            continue
        if parts.scheme in ("http", "https") and (host == domain or host.endswith("." + domain)):
            return True
    return False


def _root_text(root, max_chars: int) -> str:
    paragraphs = [p.get_text(" ", strip=True) for p in root.find_all(["h1", "h2", "p", "li"])]
    text = "\n".join(p for p in paragraphs if len(p) > 2)
    if len(text) < 200:
        text = root.get_text(" ", strip=True)
    return re.sub(r"[ \t]+", " ", text)[:max_chars]


def _meta(soup, attr: str, key: str) -> str | None:
    tag = soup.find("meta", attrs={attr: key})
    value = tag.get("content") if tag else None
    return value.strip() if value and value.strip() else None


def _jsonld_article(soup) -> dict | None:
    candidates = []
    for script in soup.find_all("script", type="application/ld+json"):
        raw = (script.string or script.get_text() or "").strip()
        if not raw:
            continue
        raw = re.sub(r"^\s*<!\[CDATA\[|\]\]>\s*$", "", raw)
        try:
            data = json.loads(raw)
        except json.JSONDecodeError:
            try:
                data = json.loads(re.sub(r",\s*([}\]])", r"\1", raw))
            except json.JSONDecodeError:
                continue
        candidates.extend(_walk(data))
    with_author = [c for c in candidates if c.get("author")]
    return (with_author or candidates or [None])[0]


def _walk(node):
    if isinstance(node, list):
        for item in node:
            yield from _walk(item)
    elif isinstance(node, dict):
        types = node.get("@type")
        types = set(types) if isinstance(types, list) else {types}
        if types & ARTICLE_TYPES:
            yield node
        for key in ("@graph", "mainEntity", "itemListElement"):
            if key in node:
                yield from _walk(node[key])


def _jsonld_authors(author) -> tuple[list[str], dict[str, str]]:
    names: list[str] = []
    urls: dict[str, str] = {}
    items = author if isinstance(author, list) else [author]
    for item in items:
        if not item:
            continue
        if isinstance(item, str):
            if not item.startswith("http"):
                names.append(item)
            continue
        if not isinstance(item, dict):
            continue
        name = item.get("name")
        if isinstance(name, list):
            name = " ".join(map(str, name))
        if not name and (item.get("givenName") or item.get("familyName")):
            name = f"{item.get('givenName', '')} {item.get('familyName', '')}".strip()
        if name:
            name = str(name).strip()
            names.append(name)
            url = item.get("url") or item.get("@id")
            if isinstance(url, str) and url.startswith("http"):
                urls[name] = url
    return names, urls
