"""HTTP fetching: direct, Firecrawl and Decodo, with robots.txt and per-host politeness."""

from __future__ import annotations

import codecs
import gzip
import ipaddress
import re
import socket
import threading
import time
import urllib.robotparser
from dataclasses import dataclass
from urllib.parse import quote, urljoin, urlsplit

import httpx

from .ledger import BudgetExceeded, Ledger

TIMEOUT = httpx.Timeout(30.0, connect=10.0)
_GOOGLE_INTERSTITIAL = re.compile(r"var redirectUrl='([^']+)'")
_GOOGLE_DELAY = re.compile(r"var delayMillis=(\d+)")


@dataclass
class Page:
    url: str            # final URL after redirects
    html: str
    method: str         # direct | firecrawl | decodo
    status: int


class FetchError(RuntimeError):
    pass


class RobotsDisallowed(FetchError):
    """robots.txt explicitly disallows the URL (or the site stays closed behind a bot challenge)."""


class RobotsUnavailable(FetchError):
    """robots.txt could not be read (5xx, network error, unsafe redirect). Nothing is fetched from
    the origin in this run, but unlike an explicit Disallow this is a fetch failure: an article is
    retried on a later run and a feed counts as failed."""


class UnsafeDestination(FetchError):
    """The URL (or a redirect hop) points to a loopback, private or otherwise non-public address."""


def _refuse_internal(request: httpx.Request) -> None:
    """httpx request hook, run before every request including each redirect hop.

    The worker shares a Docker network with MySQL, Redis and other services, so a publisher URL or
    redirect must never reach a non-public address. (A DNS answer that changes between this check
    and the connection is not covered.)
    """
    host = request.url.host
    try:
        infos = socket.getaddrinfo(host, request.url.port or 443, proto=socket.IPPROTO_TCP)
    except (OSError, UnicodeError) as exc:
        raise FetchError(f"cannot resolve {host}: {exc}") from exc
    for info in infos:
        ip = ipaddress.ip_address(info[4][0].split("%", 1)[0])
        if isinstance(ip, ipaddress.IPv6Address) and ip.ipv4_mapped:
            ip = ip.ipv4_mapped
        if (ip.is_loopback or ip.is_private or ip.is_link_local or ip.is_reserved or ip.is_multicast
                or ip.is_unspecified):
            raise UnsafeDestination(f"{host} resolves to non-public address {ip}")


def _moved(requested: str, final: str) -> bool:
    a, b = urlsplit(requested), urlsplit(final)
    return (a.scheme, a.netloc.lower(), a.path) != (b.scheme, b.netloc.lower(), b.path)


class Net:
    def __init__(self, settings, ledger: Ledger | None = None):
        self.settings = settings
        self.ledger = ledger
        self.user_agent = settings.get("user_agent")
        self.obey_robots = settings.get("obey_robots", True)
        # Outlets with obey_robots: false in outlets.yaml (user decision 2026-12-05, VOL-51 option B)
        self.robots_exempt = {d for o in getattr(settings, "outlets", []) or []
                              if o.get("obey_robots") is False for d in o.get("domains", [])}
        self.interval = float(settings.get("per_host_interval_seconds", 1.0))
        self.google_max_wait = float(settings.get("google_news.max_interstitial_wait_seconds", 90))
        self.host_intervals = {"www.google.com": 0.3, "google.com": 0.3, **(settings.get("host_intervals") or {})}
        self.order = settings.get("fetch_order", ["direct"])
        self.client = httpx.Client(
            headers={"User-Agent": self.user_agent, "Accept-Language": "fi,sv;q=0.8,en;q=0.5"},
            timeout=TIMEOUT,
            follow_redirects=True,
            event_hooks={"request": [_refuse_internal]},
        )
        self._robots: dict[str, urllib.robotparser.RobotFileParser | None] = {}
        self._robots_unavailable: set[str] = set()   # origins whose robots.txt failed this run
        self._robots_lock = threading.Lock()
        self._host_next: dict[str, float] = {}
        self._host_lock = threading.Lock()
        self._disabled: set[str] = set()   # fallbacks switched off for this run (bad key)

    # -- politeness -------------------------------------------------------------------------
    def _wait_host(self, host: str) -> None:
        with self._host_lock:
            now = time.monotonic()
            slot = max(now, self._host_next.get(host, 0.0))
            self._host_next[host] = slot + self.host_intervals.get(host, self.interval)
        if slot > now:
            time.sleep(slot - now)

    def allowed(self, url: str) -> bool:
        parts = urlsplit(url)
        host = parts.netloc.lower().removeprefix("www.")
        if not self.obey_robots or any(host == d or host.endswith("." + d) for d in self.robots_exempt):
            return True
        origin = f"{parts.scheme}://{parts.netloc}"
        with self._robots_lock:
            if origin not in self._robots:
                parser = urllib.robotparser.RobotFileParser()
                try:
                    self._wait_host(parts.netloc)
                    r = self.client.get(origin + "/robots.txt")
                    if r.status_code in (401, 403):
                        # A bot challenge (Cloudflare) also hides robots.txt: read it through
                        # Firecrawl, which renders the challenge, before treating the site as closed.
                        text = self._robots_via_firecrawl(origin)
                        if text is None:
                            parser.disallow_all = True
                        else:
                            parser.parse(text.splitlines())
                    elif r.status_code >= 500:
                        parser.disallow_all = True   # server error: treat as complete disallow (RFC 9309)
                        self._robots_unavailable.add(origin)
                    elif r.status_code >= 400:
                        parser.allow_all = True      # 4xx: no robots.txt (RFC 9309)
                    else:
                        parser.parse(r.text.splitlines())
                except (httpx.HTTPError, FetchError):
                    # Unreachable robots.txt (or an unsafe redirect): complete disallow for this run
                    # (RFC 9309).
                    parser.disallow_all = True
                    self._robots_unavailable.add(origin)
                self._robots[origin] = parser
            parser = self._robots[origin]
        return parser.can_fetch(self.user_agent, url)

    def require_allowed(self, url: str) -> None:
        """Raise RobotsUnavailable or RobotsDisallowed unless robots.txt lets us fetch url."""
        if self.allowed(url):
            return
        parts = urlsplit(url)
        if f"{parts.scheme}://{parts.netloc}" in self._robots_unavailable:
            raise RobotsUnavailable(f"robots.txt unavailable for {url}")
        raise RobotsDisallowed(url)

    def _robots_via_firecrawl(self, origin: str) -> str | None:
        if "firecrawl" not in self.order or "firecrawl" in self._disabled:
            return None
        try:
            page = self._fetch_firecrawl(origin + "/robots.txt")
        except _Unavailable:
            self._disabled.add("firecrawl")
            return None
        except (FetchError, httpx.HTTPError):
            return None
        if page.status >= 400 or "<html" in page.html[:500].lower():
            return None
        return page.html

    def _get(self, client: httpx.Client, url: str, max_redirects: int = 10) -> httpx.Response:
        """GET that follows redirects itself, checking robots.txt before every hop, so a redirect
        never makes us request a disallowed URL. (The request hook still checks each hop's address.)"""
        current = url
        for _ in range(max_redirects + 1):
            self.require_allowed(current)
            self._wait_host(urlsplit(current).netloc)
            r = client.get(current, follow_redirects=False)
            location = r.headers.get("location")
            if not (r.is_redirect and location):
                return r
            current = urljoin(str(r.url), location)
        raise FetchError(f"too many redirects for {url}")

    # -- plain GET for feeds and sitemaps ---------------------------------------------------
    def get_text(self, url: str) -> str:
        r = self._get(self.client, url)
        if r.status_code >= 400:
            raise FetchError(f"HTTP {r.status_code} for {url}")
        content = r.content
        if url.endswith(".gz") and content[:2] == b"\x1f\x8b":
            content = gzip.decompress(content)
        return content.decode(r.encoding or "utf-8", errors="replace")

    # -- article pages ----------------------------------------------------------------------
    def fetch_page(self, url: str) -> Page:
        self.require_allowed(url)
        errors = []
        for method in self.order:
            if method in self._disabled:
                continue
            try:
                page = getattr(self, f"_fetch_{method}")(url)
            except (BudgetExceeded, UnsafeDestination, RobotsDisallowed, RobotsUnavailable):
                raise   # a redirect to a disallowed URL must not fall back to another fetcher
            except _Unavailable as exc:
                self._disabled.add(method)
                errors.append(f"{method}: {exc}")
                continue
            except (FetchError, httpx.HTTPError) as exc:
                errors.append(f"{method}: {exc}")
                continue
            if page is not None:
                if _moved(url, page.url):
                    # Firecrawl follows redirects remotely: at least never use a disallowed page.
                    self.require_allowed(page.url)
                return page
        raise FetchError("; ".join(errors) or "no fetch method available")

    def _fetch_direct(self, url: str) -> Page:
        r = self._get(self.client, url)
        if r.status_code >= 400:
            raise FetchError(f"HTTP {r.status_code}")
        return Page(str(r.url), r.text, "direct", r.status_code)

    def _fetch_firecrawl(self, url: str) -> Page:
        key = self.settings.secret("FIRECRAWL_API_KEY")
        if not key:
            raise _Unavailable("no FIRECRAWL_API_KEY")
        price = float(self.settings.get("prices.firecrawl_usd_per_credit", 0.0042))
        if self.ledger:
            self.ledger.check(price)
        r = self.client.post(
            "https://api.firecrawl.dev/v2/scrape",
            headers={"Authorization": f"Bearer {key}"},
            json={"url": url, "formats": ["rawHtml"], "onlyMainContent": False,
                  "location": {"country": "FI", "languages": ["fi"]}, "timeout": 30000},
            timeout=httpx.Timeout(60.0, connect=10.0),
        )
        if r.status_code in (401, 402, 403):
            if self.ledger:
                self.ledger.record("firecrawl", "scrape", False, 0.0)
            raise _Unavailable(f"Firecrawl HTTP {r.status_code}")
        body = r.json() if r.headers.get("content-type", "").startswith("application/json") else {}
        data = body.get("data") or {}
        credits = float(data.get("metadata", {}).get("creditsUsed") or 1)
        if self.ledger:
            self.ledger.record("firecrawl", "scrape", bool(body.get("success")), credits * price)
        status = int(data.get("metadata", {}).get("statusCode") or 0)
        if not body.get("success") or not data.get("rawHtml") or status >= 400:
            raise FetchError(f"Firecrawl failed (status {status or r.status_code})")
        final = data.get("metadata", {}).get("url") or data.get("metadata", {}).get("sourceURL") or url
        return Page(final, data["rawHtml"], "firecrawl", status)

    def _fetch_decodo(self, url: str) -> Page:
        proxy = self._decodo_proxy()
        if not proxy:
            raise _Unavailable("no Decodo credentials")
        per_byte = float(self.settings.get("prices.decodo_usd_per_gb", 4.0)) / 1e9
        if self.ledger:
            self.ledger.check(500_000 * per_byte)
        with httpx.Client(proxy=proxy, headers=self.client.headers, timeout=TIMEOUT,
                          event_hooks={"request": [_refuse_internal]}) as c:
            r = self._get(c, url)
        if self.ledger:
            self.ledger.record("decodo", "proxy", r.status_code < 400, len(r.content) * per_byte)
        if r.status_code >= 400:
            raise FetchError(f"Decodo HTTP {r.status_code}")
        return Page(str(r.url), r.text, "decodo", r.status_code)

    # -- Google News result links -----------------------------------------------------------
    def resolve_google(self, url: str) -> str:
        """Follow google.com/goto redirects to the first non-Google URL, without fetching it.

        No proxy fallback: when Google throttles (a long interstitial delay, 400, 429 or /sorry/),
        the link stays unresolved and promote() retries it on the next run.
        """
        return self._follow_google(url.replace("https://google.com/", "https://www.google.com/"), self.client)

    def _follow_google(self, url: str, client: httpx.Client) -> str:
        current = url
        for _ in range(8):
            host = urlsplit(current).netloc.lower()
            if "google." not in host:
                return current
            self._wait_host(host)
            r = client.get(current, follow_redirects=False)
            location = r.headers.get("location")
            if r.status_code == 200:
                # Some links answer with a JavaScript interstitial that redirects after a delay
                # (`var delayMillis=…; var redirectUrl='…'`). Following early returns 400, so wait.
                m = _GOOGLE_INTERSTITIAL.search(r.text)
                if not m:
                    raise FetchError("Google redirect did not resolve (HTTP 200 without redirectUrl)")
                delay = int(_GOOGLE_DELAY.search(r.text).group(1)) / 1000 if _GOOGLE_DELAY.search(r.text) else 0
                if delay > self.google_max_wait:
                    raise FetchError(f"Google asks to wait {delay:.0f} s; retry next run")
                time.sleep(delay + 0.5)
                current = urljoin(current, codecs.decode(m.group(1), "unicode_escape"))
                continue
            if r.status_code not in (301, 302, 303, 307, 308) or not location or "/sorry/" in location:
                raise FetchError(f"Google redirect did not resolve (HTTP {r.status_code})")
            current = urljoin(current, location)
        raise FetchError("too many Google redirects")

    def _decodo_proxy(self) -> str | None:
        user = self.settings.secret("DECODO_PROXY_USER")
        password = self.settings.secret("DECODO_PROXY_PASSWORD")
        if not (user and password):
            return None
        if not user.startswith("user-"):
            user = f"user-{user}"
        return f"http://{quote(user + '-country-fi', safe='')}:{quote(password, safe='')}@gate.decodo.com:7000"


class _Unavailable(Exception):
    """A fallback cannot be used in this run (missing or rejected key)."""
