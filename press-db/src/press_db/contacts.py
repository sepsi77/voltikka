"""Weekly contact enrichment for journalists with at least one relevant article.

Professional contact data only: work email, published work phone, title, desk, the outlet's author
page and a social handle that page links to. Every row keeps source_url and collected_at. Email
addresses are verified with Bouncer (contacts.email_verification); results live in email_checks.
No LinkedIn and no page that needs a login.
"""

from __future__ import annotations

import re
from datetime import datetime, timedelta, timezone
from urllib.parse import urlsplit

from bs4 import BeautifulSoup

from .apis import LLM, ApiError, Bouncer, BouncerUnavailable
from .bylines import first_last
from .db import now
from .ledger import BudgetExceeded
from .net import Net
from .outlets import Outlets
from .text import ascii_name, fold, name_key

SOCIAL = re.compile(r"https?://(?:www\.)?(bsky\.app/profile/[^/?#\s\"']+|(?:x|twitter)\.com/[A-Za-z0-9_]{1,15})(?=[/?#\"'\s]|$)")
NOT_HANDLES = {"intent", "share", "home", "search", "hashtag", "i", "login", "signup", "privacy", "tos"}
STAFF_SYSTEM = (
    "You read a Finnish or Swedish newsroom contact page. List every named journalist or editor with "
    "the work contact details the page itself shows. Return JSON: {\"people\": [{\"name\": str, "
    "\"title\": str|null, \"desk\": str|null, \"email\": str|null, \"phone\": str|null}]}. Copy names, "
    "emails and phone numbers exactly as written. Never invent or complete an address."
)


def run(conn, settings, ledger) -> None:
    outlets = Outlets(conn)
    net = Net(settings, ledger)
    journalists = [dict(r) for r in conn.execute(
        "SELECT DISTINCT j.* FROM journalists j JOIN article_authors aa ON aa.journalist_id = j.id "
        "JOIN articles a ON a.id = aa.article_id WHERE a.is_relevant = 1")]
    by_outlet: dict[int, list[dict]] = {}
    for j in journalists:
        by_outlet.setdefault(j["primary_outlet_id"], []).append(j)

    # 1. Outlet email pattern. A generated address that no longer matches the journalist's current
    # outlet pattern (or whose outlet has none) is stale and removed.
    for outlet_id, people in by_outlet.items():
        outlet = outlets.get(outlet_id)
        pattern = outlet["email_pattern"]
        for j in people:
            email = pattern_email(pattern, j["full_name"]) if pattern else None
            conn.execute("DELETE FROM contacts WHERE journalist_id = ? AND type = 'email' "
                         "AND origin = 'pattern_generated' AND value != ?", (j["id"], email or ""))
            if email and not known_invalid(conn, settings, email):
                _add(conn, j["id"], "email", email, "pattern_generated",
                     outlet["email_pattern_source"] or f"outlet email pattern: {pattern}")
                ledger.count("emails_pattern")

    # 2. Staff and masthead pages
    llm = None
    for outlet_id, people in by_outlet.items():
        outlet = outlets.get(outlet_id)
        pages = outlet["config"].get("staff_pages") or []
        if not pages:
            continue
        index = {name_key(j["full_name"]): j for j in people}
        for page_url in pages:
            try:
                html = net.get_text(page_url)
            except BudgetExceeded:
                raise
            except Exception as exc:   # a broken staff page must not stop the job
                ledger.error(f"staff page {page_url}: {exc}")
                continue
            text = BeautifulSoup(html, "lxml").get_text("\n", strip=True)
            llm = llm or LLM(settings, ledger)
            result = llm.json(STAFF_SYSTEM, text[:30000], max_tokens=6000)
            ledger.count("staff_pages_read")
            folded_page = fold(text)
            for p in result.get("people") or []:
                j = index.get(name_key(p.get("name") or ""))
                if not j:
                    continue
                email = (p.get("email") or "").strip().lower()
                if email and email in text.lower():
                    # The published address replaces the generated guess even when it was rejected.
                    _promote_generated(conn, j["id"], email)
                    if not known_invalid(conn, settings, email):
                        _add(conn, j["id"], "email", email, "found_on_page", page_url)
                        ledger.count("emails_found_on_page")
                phone = (p.get("phone") or "").strip()
                if phone and fold(phone) and fold(phone) in folded_page:
                    _add(conn, j["id"], "phone", phone, "found_on_page", page_url)
                title, desk = p.get("title"), p.get("desk")
                if (title and fold(title) in folded_page) or (desk and fold(desk) in folded_page):
                    conn.execute("UPDATE journalists SET title = COALESCE(?, title), desk = COALESCE(?, desk) "
                                 "WHERE id = ?", (title if title and fold(title) in folded_page else None,
                                                  desk if desk and fold(desk) in folded_page else None, j["id"]))
            ledger.flush()

    # 3. Author pages linked from articles, and the personal social handles they link to.
    # Share buttons and the outlet's own accounts appear on every author page, so a handle is kept
    # only when exactly one journalist's author page links to it (counting handles kept from earlier
    # runs for journalists whose page could not be read now).
    if settings.get("contacts.fetch_author_pages", True):
        rows = conn.execute(
            "SELECT DISTINCT aa.journalist_id, aa.author_url, j.primary_outlet_id FROM article_authors aa "
            "JOIN journalists j ON j.id = aa.journalist_id WHERE aa.author_url IS NOT NULL").fetchall()
        found: dict[str, set[tuple[int, str]]] = {}
        read_ok: set[int] = set()
        read_failed: set[int] = set()
        for journalist_id, author_url, outlet_id in rows:
            outlet = outlets.get(outlet_id)
            host = urlsplit(author_url).netloc.lower()
            if not any(host == d or host.endswith("." + d) for d in outlet["domains"]):
                continue   # only the outlet's own author pages
            _add(conn, journalist_id, "author_page", author_url, "linked_from_outlet", author_url)
            try:
                html = net.get_text(author_url)
            except BudgetExceeded:
                raise
            except Exception:   # a missing author page is not an error worth stopping for
                read_failed.add(journalist_id)
                continue
            read_ok.add(journalist_id)
            for handle in set(m.group(1) for m in SOCIAL.finditer(html)):
                if handle.rsplit("/", 1)[-1].lower() not in NOT_HANDLES:
                    found.setdefault(handle.lower(), set()).add((journalist_id, author_url))
        # Rebuild social rows only for journalists whose every author page was read this run; a
        # failed fetch keeps the handles found earlier.
        rebuilt = sorted(read_ok - read_failed)
        conn.executemany("DELETE FROM contacts WHERE journalist_id = ? AND type = 'social' "
                         "AND status = 'linked_from_outlet'", [(jid,) for jid in rebuilt])
        # Handles kept from earlier runs (journalists not rebuilt) still count as owners: a handle
        # one of them already holds is ambiguous and not attributed to anyone new.
        retained: dict[str, set[int]] = {}
        for jid, value in conn.execute("SELECT journalist_id, value FROM contacts WHERE type = 'social' "
                                       "AND status = 'linked_from_outlet'"):
            retained.setdefault(value.lower().removeprefix("https://"), set()).add(jid)
        names = {j["id"]: j["full_name"] for j in journalists}
        for handle, owners in found.items():
            if len({j for j, _ in owners} | retained.get(handle, set())) == 1:
                journalist_id, author_url = next(iter(owners))
                if not handle_matches_name(handle, names.get(journalist_id, "")):
                    continue   # an outlet or programme account, not the journalist's own
                _add(conn, journalist_id, "social", "https://" + handle, "linked_from_outlet", author_url)
                ledger.count("social_found")
        ledger.flush()

    # 4. Verify email addresses (VOL-55). Last, so it covers the addresses added above.
    verify_emails(conn, settings, ledger)


def _cutoff(settings) -> str:
    days = int((settings.get("contacts.email_verification") or {}).get("recheck_days", 90))
    return (datetime.now(timezone.utc) - timedelta(days=days)).strftime("%Y-%m-%dT%H:%M:%SZ")


def known_invalid(conn, settings, email: str) -> bool:
    """An address that was rejected (or bounced) within the recheck window is not added back."""
    row = conn.execute("SELECT result, checked_at FROM email_checks WHERE email = ?", (email.lower(),)).fetchone()
    return bool(row and row["result"] == "invalid" and row["checked_at"] >= _cutoff(settings))


def verify_emails(conn, settings, ledger) -> None:
    """Check every email contact whose last check is missing or older than recheck_days.
    Suppressed addresses are never sent to the verifier."""
    # A recent valid result (a check, or mark-email --delivered) applies to a contact added after it,
    # at no cost: the address is not checked again inside the window.
    conn.execute("UPDATE contacts SET status = 'verified' WHERE type = 'email' "
                 "AND status IN ('pattern_generated', 'found_on_page') AND value IN "
                 "(SELECT email FROM email_checks WHERE result = 'valid' AND checked_at >= ?)", (_cutoff(settings),))
    if (settings.get("contacts.email_verification") or {}).get("provider") != "bouncer":
        return
    try:
        bouncer = Bouncer(settings, ledger)
    except BouncerUnavailable as exc:
        ledger.error(f"email verification skipped: {exc}")
        return
    emails = [r[0] for r in conn.execute(
        "SELECT DISTINCT c.value FROM contacts c LEFT JOIN email_checks e ON e.email = c.value "
        "WHERE c.type = 'email' AND c.value NOT IN (SELECT email FROM suppression_list) "
        "AND (e.checked_at IS NULL OR e.checked_at < ?) ORDER BY c.value", (_cutoff(settings),))]
    gate = _DomainGate(conn, settings, ledger)
    for email in emails:
        if not gate.allows(email):
            continue
        try:
            data = bouncer.verify(email)
        except BudgetExceeded:
            raise
        except BouncerUnavailable as exc:   # no credits or a rejected key: the rest wait for next week
            ledger.outcome("email_check", False)
            ledger.error(f"email verification stopped: {exc}")
            break
        except ApiError as exc:
            ledger.outcome("email_check", False)
            ledger.error(f"verify {email}: {exc}")
            continue
        ledger.outcome("email_check", True)
        result = bouncer_result(data)
        gate.record(email, result)
        record_check(conn, email, result, data.get("status"), data.get("reason"), "bouncer")
        ledger.count(f"emails_{result}")
    ledger.flush()


class _DomainGate:
    """Skips checks at a domain where Bouncer never decides: at least skip_domain_after_unknown
    checks, every one unknown (the server accepts every address, or answers "risky"). Another check
    there only comes back unknown, so it is not worth a credit (user decision 2026-12-06). The tally
    starts from stored checks and grows with this run's results, so a new accept-all domain stops
    after its first few addresses. A domain that was unverifiable before this run still gets one
    probe per recheck window; a decided result ends the skip."""

    def __init__(self, conn, settings, ledger):
        self.ledger = ledger
        self.min_checks = int((settings.get("contacts.email_verification") or {}).get("skip_domain_after_unknown", 5))
        cutoff = _cutoff(settings)
        self.tally: dict[str, list[int]] = {}   # domain -> [checks, decided]
        self.probe_due: set[str] = set()
        for domain, n, decided, newest in conn.execute(
                "SELECT substr(email, instr(email, '@') + 1), COUNT(*), SUM(result != 'unknown'), MAX(checked_at) "
                "FROM email_checks WHERE provider = 'bouncer' GROUP BY 1"):
            self.tally[domain] = [n, decided]
            if self._unverifiable(domain) and newest < cutoff:
                self.probe_due.add(domain)

    def _unverifiable(self, domain: str) -> bool:
        n, decided = self.tally.get(domain, [0, 0])
        return n >= self.min_checks and decided == 0

    def allows(self, email: str) -> bool:
        domain = email.rsplit("@", 1)[-1]
        if not self._unverifiable(domain):
            return True
        if domain in self.probe_due:
            self.probe_due.discard(domain)   # one probe per window
            return True
        self.ledger.count("emails_skipped_unverifiable_domain")
        return False

    def record(self, email: str, result: str) -> None:
        tally = self.tally.setdefault(email.rsplit("@", 1)[-1], [0, 0])
        tally[0] += 1
        tally[1] += result != "unknown"


def bouncer_result(data: dict) -> str:
    status = data.get("status")
    # Verified only when Bouncer says the domain rejects unknown addresses; "yes", "unknown" or a
    # missing value proves nothing about this mailbox.
    if status == "deliverable" and (data.get("domain") or {}).get("acceptAll") == "no":
        return "valid"
    if status == "undeliverable":
        return "invalid"
    return "unknown"   # risky, unknown, or a domain that accepts every address


def record_check(conn, email: str, result: str, raw_status: str | None, reason: str | None, provider: str) -> int:
    """Store a verification result and apply it: valid → verified, invalid → the address is removed,
    unknown changes nothing. Returns the number of contact rows changed."""
    email = email.strip().lower()
    conn.execute("SAVEPOINT record_check")   # the check and its contact change commit together
    try:
        conn.execute("INSERT INTO email_checks (email, result, raw_status, reason, provider, checked_at) "
                     "VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (email) DO UPDATE SET result = excluded.result, "
                     "raw_status = excluded.raw_status, reason = excluded.reason, provider = excluded.provider, "
                     "checked_at = excluded.checked_at", (email, result, raw_status, reason, provider, now()))
        conn.execute("INSERT OR IGNORE INTO email_check_owners (email, journalist_id) "
                     "SELECT DISTINCT ?, journalist_id FROM contacts WHERE type = 'email' AND value = ?", (email, email))
        if result == "valid":
            changed = conn.execute("UPDATE contacts SET status = 'verified' WHERE type = 'email' AND value = ? "
                                   "AND status IN ('pattern_generated', 'found_on_page')", (email,)).rowcount
        elif result == "invalid":
            changed = conn.execute("DELETE FROM contacts WHERE type = 'email' AND value = ?", (email,)).rowcount
        else:
            changed = 0
    except BaseException:
        conn.execute("ROLLBACK TO record_check")
        conn.execute("RELEASE record_check")
        raise
    conn.execute("RELEASE record_check")
    return changed


def handle_matches_name(handle: str, full_name: str) -> bool:
    user = re.sub(r"[^a-z]", "", ascii_name(handle.rsplit("/", 1)[-1].split(".")[0]))
    parts = [re.sub(r"[^a-z]", "", ascii_name(p)) for p in full_name.split()]
    return any(len(p) >= 4 and p in user for p in parts)


def pattern_email(pattern: str, full_name: str) -> str | None:
    tokens = full_name.split()
    if any(re.fullmatch(r"[A-ZÅÄÖ]\.", t) for t in tokens[:1]):
        return None   # an initial cannot fill {first}
    first, last = first_last(full_name)
    first, last = ascii_name(first), ascii_name(last)
    if not first or not last:
        return None
    return pattern.format(first=first, last=last).lower()


def _add(conn, journalist_id: int, kind: str, value: str, status: str, source_url: str) -> None:
    """status is also the origin of a new row. A page find upgrades a generated row's origin and
    source; a verified status is kept."""
    conn.execute(
        "INSERT INTO contacts (journalist_id, type, value, status, origin, source_url, collected_at) "
        "VALUES (?, ?, ?, ?, ?, ?, ?) "
        "ON CONFLICT (journalist_id, type, value) DO UPDATE SET collected_at = excluded.collected_at, "
        "status = CASE WHEN contacts.status = 'pattern_generated' THEN excluded.status ELSE contacts.status END, "
        "source_url = CASE WHEN contacts.origin = 'pattern_generated' AND excluded.origin != 'pattern_generated' "
        "OR contacts.status = 'pattern_generated' THEN excluded.source_url ELSE contacts.source_url END, "
        "origin = CASE WHEN excluded.origin = 'found_on_page' THEN 'found_on_page' ELSE contacts.origin END",
        (journalist_id, kind, value, status, status, source_url, now()),
    )
    if kind == "email":
        # An address that already has a check (e.g. mark-email before the contact existed) gets this
        # journalist as an owner, so a GDPR delete still finds the check after the contact is gone.
        conn.execute("INSERT OR IGNORE INTO email_check_owners (email, journalist_id) "
                     "SELECT email, ? FROM email_checks WHERE email = ?", (journalist_id, value.lower()))


def _promote_generated(conn, journalist_id: int, email: str) -> None:
    """A published address that differs from the generated one means the pattern guess was wrong."""
    conn.execute("DELETE FROM contacts WHERE journalist_id = ? AND type = 'email' AND origin = 'pattern_generated' "
                 "AND value != ?", (journalist_id, email))
