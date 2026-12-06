"""DataForSEO Google News, OpenRouter and Bouncer clients, and the shared API errors and retry rule."""

from __future__ import annotations

import json
import re
import time

import httpx

from .ledger import Ledger


class ApiError(RuntimeError):
    """A failed API call. status is the HTTP status when there was an answer (0 for a network error)."""

    def __init__(self, message: str, status: int | None = None):
        super().__init__(message)
        self.status = status


class NotFound(ApiError):
    """HTTP 404: the thing is gone (deleted task, message or thread), not a service failure."""


class Conflict(ApiError):
    """HTTP 409: a write lost a race, e.g. a Task Buddy document is at another revision."""


class Uncertain(ApiError):
    """A write that is not safe to repeat may or may not have happened: the request was sent and no
    clear answer came back (timeout, dropped connection, 5xx). Never retried; the caller looks up
    the result (Gmail by Message-ID, Task Buddy by marker)."""


class GoogleNews:
    URL = "https://api.dataforseo.com/v3/serp/google/news/live/advanced"
    ORGANIC_URL = "https://api.dataforseo.com/v3/serp/google/organic/live/advanced"

    def __init__(self, settings, ledger: Ledger):
        self.settings = settings
        self.ledger = ledger
        login = settings.secret("DATAFORSEO_LOGIN")
        password = settings.secret("DATAFORSEO_PASSWORD")
        if not (login and password):
            raise ApiError("DATAFORSEO_LOGIN / DATAFORSEO_PASSWORD missing")
        self.client = httpx.Client(auth=(login, password), timeout=httpx.Timeout(120.0, connect=10.0))

    def search(self, keyword: str, language: str, depth: int, tbs: str | None) -> list[dict]:
        """Google News items: title, url (Google redirect), snippet, timestamp."""
        codes = self.settings.get("google_news.language_codes", {})
        return self._call(self.URL, "google/news/live", "news_search", {
            "keyword": keyword,
            "location_code": self.settings.get("google_news.location_code", 2246),
            "language_code": codes.get(language, language),
            "depth": depth,
        }, tbs, 0.002)

    def search_site(self, keyword: str, language: str, depth: int, tbs: str | None) -> list[dict]:
        """Organic results for a "site:" query; the News endpoint rejects site: (40507).
        Organic accepts language_code fi. Items are mapped to the news item shape."""
        items = self._call(self.ORGANIC_URL, "google/organic/live", "organic", {
            "keyword": keyword,
            "location_code": self.settings.get("google_news.location_code", 2246),
            "language_code": language,
            "depth": depth,
        }, tbs, 0.004)
        for i in items:
            i["snippet"] = i.get("description")
        return items

    def _call(self, url: str, endpoint: str, item_type: str, task: dict, tbs: str | None,
              per_page: float) -> list[dict]:
        if tbs:
            task["search_param"] = f"tbs={tbs}"
        # Billing is per 10 results; the estimate keeps the budget check conservative.
        for attempt in range(4):
            self.ledger.check(per_page * max(1, task["depth"] // 10))
            try:
                r = self.client.post(url, json=[task])
            except httpx.HTTPError as exc:
                t = {"status_code": 0, "status_message": str(exc)}
                time.sleep(5 * (attempt + 1))
                continue
            if r.status_code >= 500:
                t = {"status_code": r.status_code, "status_message": "HTTP error"}
                time.sleep(5 * (attempt + 1))
                continue
            t = (r.json().get("tasks") or [{}])[0]
            # 40106: "completed with partial results"; the returned pages are valid and billed.
            ok = t.get("status_code") in (20000, 40106)
            self.ledger.record("dataforseo", endpoint, ok, float(t.get("cost") or 0))
            # 40101 (search engine error) and 50000-range codes are transient: try again.
            if t.get("status_code") in (40101,) or (t.get("status_code") or 0) >= 50000:
                time.sleep(5 * (attempt + 1))
                continue
            break
        if t.get("status_code") == 40102:   # "No Search Results"
            return []
        if t.get("status_code") not in (20000, 40106):
            raise ApiError(f"DataForSEO {t.get('status_code')}: {t.get('status_message')}")
        result = (t.get("result") or [{}])[0] or {}
        return [i for i in (result.get("items") or []) if i.get("type") == item_type and i.get("url")]


class LLM:
    URL = "https://openrouter.ai/api/v1/chat/completions"

    def __init__(self, settings, ledger: Ledger):
        self.settings = settings
        self.ledger = ledger
        key = settings.secret("OPENROUTER_API_KEY")
        if not key:
            raise ApiError("OPENROUTER_API_KEY missing")
        self.model = settings.get("llm.model")
        self.client = httpx.Client(
            headers={"Authorization": f"Bearer {key}", "X-Title": "press-db"},
            timeout=httpx.Timeout(120.0, connect=10.0),
        )

    def json(self, system: str, user: str, max_tokens: int = 1200) -> dict:
        payload = {
            "model": self.model,
            "messages": [{"role": "system", "content": system}, {"role": "user", "content": user}],
            "temperature": 0,
            "max_tokens": max_tokens,
            "response_format": {"type": "json_object"},
            "usage": {"include": True},
            # Extended reasoning can use the whole token budget and leave the answer empty.
            "reasoning": {"enabled": False},
        }
        last = None
        for attempt in range(3):
            self.ledger.check(0.01)   # before every paid attempt, JSON-repair retries included
            try:
                r = self.client.post(self.URL, json=payload)
            except httpx.HTTPError as exc:
                last = exc
                time.sleep(3 * (attempt + 1))
                continue
            if r.status_code in (429, 500, 502, 503, 504):
                last = ApiError(f"OpenRouter HTTP {r.status_code}")
                time.sleep(5 * (attempt + 1))
                continue
            body = r.json()
            cost = float((body.get("usage") or {}).get("cost") or 0)
            ok = r.status_code == 200 and bool(body.get("choices"))
            self.ledger.record("openrouter", self.model, ok, cost)
            if not ok:
                raise ApiError(f"OpenRouter HTTP {r.status_code}: {str(body.get('error'))[:200]}")
            try:
                return parse_json(body["choices"][0]["message"]["content"] or "")
            except (ApiError, ValueError) as exc:
                last = exc   # malformed or truncated JSON: ask again
                continue
        raise ApiError(f"OpenRouter failed: {last}")


def parse_json(text: str) -> dict:
    text = text.strip()
    fence = re.search(r"```(?:json)?\s*(.*?)```", text, re.S)
    if fence:
        text = fence.group(1)
    start, end = text.find("{"), text.rfind("}")
    if start < 0 or end < 0:
        raise ApiError("LLM returned no JSON object")
    return json.loads(text[start : end + 1])


class BouncerUnavailable(ApiError):
    """No credits left or the key was rejected: stop verifying for this run."""


class Bouncer:
    """Email verification (https://usebouncer.com). One call checks one address at the receiving
    mail server without sending anything; the address goes to Bouncer as a processor."""

    URL = "https://api.usebouncer.com/v1.1/email/verify"

    def __init__(self, settings, ledger: Ledger):
        self.settings = settings
        self.ledger = ledger
        key = settings.secret("BOUNCER_API_KEY")
        if not key:
            raise BouncerUnavailable("BOUNCER_API_KEY missing")
        self.price = float(settings.get("prices.bouncer_usd_per_check", 0.008))
        self.client = httpx.Client(headers={"x-api-key": key}, timeout=httpx.Timeout(60.0, connect=10.0))

    def verify(self, email: str) -> dict:
        """Bouncer's answer: status deliverable | risky | undeliverable | unknown, reason, domain.acceptAll."""
        for attempt in range(3):
            self.ledger.check(self.price)
            try:
                r = self.client.get(self.URL, params={"email": email})
            except httpx.HTTPError as exc:
                self.ledger.record("bouncer", "verify", False, 0.0)
                if attempt == 2:
                    raise ApiError(f"Bouncer: {exc}") from exc
                time.sleep(5)
                continue
            if r.status_code in (401, 402, 403):
                self.ledger.record("bouncer", "verify", False, 0.0)
                raise BouncerUnavailable(f"Bouncer HTTP {r.status_code}")
            if r.status_code == 429 or r.status_code >= 500:
                self.ledger.record("bouncer", "verify", False, 0.0)
                if attempt == 2:
                    raise ApiError(f"Bouncer HTTP {r.status_code}")
                time.sleep(10 * (attempt + 1))
                continue
            if r.status_code >= 400:
                self.ledger.record("bouncer", "verify", False, 0.0)
                raise ApiError(f"Bouncer HTTP {r.status_code}")
            data = r.json()
            # Bouncer does not charge for an unknown result.
            self.ledger.record("bouncer", "verify", True, 0.0 if data.get("status") == "unknown" else self.price)
            self.ledger.flush()   # the charge is stored before the caller stores the check
            return data
        raise ApiError("Bouncer: no answer")


RETRY_STATUSES = (429, 500, 502, 503, 504)


def request_with_retry(do, name: str, idempotent: bool, attempts: int = 4, backoff: float = 2.0) -> httpx.Response:
    """Run do() (one HTTP request) until it gives a final answer, which is returned as is.

    429 and a failed connection never reached a handler and are retried for every call. A timeout,
    a dropped connection or a 5xx can come after the server acted, so they are retried only for an
    idempotent call; for any other call they raise Uncertain at once. Messages name the call and
    the status only, never a token or a URL with credentials."""
    last: ApiError | None = None
    for attempt in range(attempts):
        try:
            r = do()
        except (httpx.ConnectError, httpx.ConnectTimeout) as exc:
            last = ApiError(f"{name}: {type(exc).__name__}", 0)
        except httpx.HTTPError as exc:
            if not idempotent:
                raise Uncertain(f"{name}: {type(exc).__name__}", 0) from None
            last = ApiError(f"{name}: {type(exc).__name__}", 0)
        else:
            if r.status_code == 429 or (idempotent and r.status_code in RETRY_STATUSES):
                last = ApiError(f"{name}: HTTP {r.status_code}", r.status_code)
            elif not idempotent and r.status_code >= 500:
                raise Uncertain(f"{name}: HTTP {r.status_code}", r.status_code)
            else:
                return r
        if attempt < attempts - 1:
            time.sleep(backoff * (attempt + 1))
    raise last
