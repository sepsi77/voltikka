"""Gmail client for journalist outreach (VOL-58): the outreach mailbox over the Gmail REST API.

One Workspace user, OAuth refresh token with scope gmail.modify (no domain-wide delegation).
Errors raise apis.ApiError (NotFound for 404); a send whose outcome is unknown raises
apis.Uncertain and is never repeated: the caller looks the message up by its Message-ID.
No ledger rows: the calls cost nothing.
"""

from __future__ import annotations

import base64
import re
import time
from dataclasses import dataclass, field
from datetime import UTC, datetime
from email import policy
from email.header import decode_header, make_header
from email.headerregistry import Address
from email.message import EmailMessage
from email.utils import format_datetime, getaddresses, parseaddr, parsedate_to_datetime

import httpx
from bs4 import BeautifulSoup

from .apis import ApiError, NotFound, request_with_retry

REQUIRED_ENV = ("OUTREACH_GMAIL_CLIENT_ID", "OUTREACH_GMAIL_CLIENT_SECRET", "OUTREACH_GMAIL_REFRESH_TOKEN",
                "OUTREACH_SENDER")


def compose(sender: str, sender_name: str, to: str, subject: str, body: str, message_id: str,
            in_reply_to: str | None = None, references: str | list[str] | None = None) -> bytes:
    """One RFC 5322 plain-text UTF-8 message. The subject is used as given ("Re:" is the caller's)."""
    msg = EmailMessage(policy=policy.SMTP)
    msg["From"] = Address(display_name=sender_name, addr_spec=sender)
    msg["To"] = to
    msg["Subject"] = subject
    msg["Date"] = format_datetime(datetime.now(UTC))
    msg["Message-ID"] = _angle(message_id)
    if in_reply_to:
        msg["In-Reply-To"] = _angle(in_reply_to)
    if references:
        refs = references.split() if isinstance(references, str) else references
        msg["References"] = " ".join(_angle(r) for r in refs)
    msg.set_content(body, charset="utf-8", cte="quoted-printable")
    return msg.as_bytes()


def _angle(message_id: str) -> str:
    return "<" + message_id.strip().strip("<>") + ">"


@dataclass
class Message:
    id: str
    thread_id: str
    rfc_message_id: str | None      # with angle brackets, as in the header
    from_addr: str                  # lowercased address only
    to_addrs: list[str]
    subject: str
    date: str                       # UTC, YYYY-MM-DDTHH:MM:SSZ (Gmail's internal date)
    headers: dict[str, str] = field(default_factory=dict)
    label_ids: list[str] = field(default_factory=list)
    text: str = ""
    # The per-recipient `Action:` values of a delivery report (RFC 3464 message/delivery-status),
    # lowercased: failed, delayed, delivered, relayed or expanded. Empty for other mail.
    dsn_actions: list[str] = field(default_factory=list)
    # The recipients the report says failed (Final-Recipient, and Original-Recipient when given, of
    # each `Action: failed` block), lowercased; empty when it names none.
    dsn_failed: list[str] = field(default_factory=list)
    # Message-IDs of the messages attached as message/rfc822 (the original in some delivery reports).
    # Their text is never in `text` (Greptile #5).
    attached_message_ids: list[str] = field(default_factory=list)
    # The lowercased MIME types of the attachments (parts with a file name, or application/* leaf
    # parts), e.g. application/zip for a DMARC aggregate report (VOL-58 V8).
    attachment_types: list[str] = field(default_factory=list)

    def header(self, name: str, default: str | None = None) -> str | None:
        """Case-insensitive header lookup (the first occurrence)."""
        name = name.lower()
        return next((v for k, v in self.headers.items() if k.lower() == name), default)


class Gmail:
    # Seconds between retries (times the attempt number); tests set it to 0.
    backoff = 2.0
    attempts = 4

    def __init__(self, settings):
        values = {name: settings.secret(name) for name in REQUIRED_ENV}
        missing = [name for name, value in values.items() if not value]
        if missing:
            raise ApiError(f"Gmail not configured: {', '.join(missing)}")
        self.client_id = values["OUTREACH_GMAIL_CLIENT_ID"]
        self.client_secret = values["OUTREACH_GMAIL_CLIENT_SECRET"]
        self.refresh_token = values["OUTREACH_GMAIL_REFRESH_TOKEN"]
        self.sender = values["OUTREACH_SENDER"]
        self.sender_name = settings.get("outreach.sender_name")
        self.api = settings.get("outreach.gmail.api_base").rstrip("/") + "/gmail/v1/users/me"
        self.token_url = settings.get("outreach.gmail.token_url")
        self.http = httpx.Client(timeout=httpx.Timeout(60.0, connect=10.0))
        self._token: str | None = None
        self._token_expires = 0.0

    # -- API ------------------------------------------------------------------------------
    def send(self, raw: bytes, thread_id: str | None = None) -> dict:
        """Send one composed message; {id, threadId}. Raises Uncertain when Gmail may have sent it."""
        body = {"raw": base64.urlsafe_b64encode(raw).decode()}
        if thread_id:
            body["threadId"] = thread_id
        data = self._request("POST", "/messages/send", "Gmail send", idempotent=False, json=body)
        return {"id": data["id"], "threadId": data["threadId"]}

    def list_ids(self, q: str, max_results: int | None = None) -> list[str]:
        """Message ids matching a Gmail search, newest first, following nextPageToken to the last
        page (VOL-58 review M19: a backlog after an outage is read whole); max_results caps it."""
        return [m["id"] for m in self._list(q, max_results)]

    def list_thread_ids(self, q: str, include_spam_trash: bool = False) -> list[str]:
        """The Gmail threads of every message matching a search (all pages), each once, newest
        first. Gmail leaves out the trash and spam unless include_spam_trash (the API's
        includeSpamTrash; the erasure sweep sets it and keeps `-in:trash` in q: VOL-58 D22)."""
        return list(dict.fromkeys(m["threadId"] for m in self._list(q, None, include_spam_trash)))

    def _list(self, q: str, max_results: int | None, include_spam_trash: bool = False) -> list[dict]:
        found: list[dict] = []
        token = None
        while max_results is None or len(found) < max_results:
            params = {"q": q, "maxResults": 500 if max_results is None else min(500, max_results - len(found))}
            if include_spam_trash:
                params["includeSpamTrash"] = "true"
            if token:
                params["pageToken"] = token
            data = self._request("GET", "/messages", "Gmail list", params=params)
            found += data.get("messages") or []
            token = data.get("nextPageToken")
            if not token:
                break
        return found if max_results is None else found[:max_results]

    def get(self, message_id: str) -> Message:
        """The message; NotFound when the message itself is gone. A text part Gmail serves by
        attachmentId (no body.data) is fetched (CodeRabbit); a 404 on that part is ApiError, not
        NotFound: the message exists, its text just could not be read, so `outreach sync` fails
        and reads it again instead of passing it over as deleted (and `outreach mail` sends nothing)."""
        data = self._request("GET", f"/messages/{message_id}", "Gmail get", params={"format": "full"})

        def attachment(attachment_id: str) -> str:
            try:
                return self._request("GET", f"/messages/{message_id}/attachments/{attachment_id}",
                                     "Gmail attachment").get("data") or ""
            except NotFound as exc:
                raise ApiError(str(exc), exc.status) from None

        return parse_message(data, attachment)

    def find_by_rfc_message_id(self, rfc_message_id: str) -> Message | None:
        """The message with this Message-ID header (sent or received), or None."""
        ids = self.list_ids(f"rfc822msgid:{rfc_message_id.strip().strip('<>')}", max_results=1)
        return self.get(ids[0]) if ids else None

    def trash_thread(self, thread_id: str) -> None:
        self._request("POST", f"/threads/{thread_id}/trash", "Gmail trash")

    def trash_message(self, message_id: str) -> None:
        """One message to the trash (users.messages.trash), its thread's other messages untouched."""
        self._request("POST", f"/messages/{message_id}/trash", "Gmail trash message")

    # -- plumbing -------------------------------------------------------------------------
    def _access_token(self) -> str:
        if self._token and time.monotonic() < self._token_expires:
            return self._token
        r = request_with_retry(lambda: self.http.post(self.token_url, data={
            "grant_type": "refresh_token",
            "client_id": self.client_id,
            "client_secret": self.client_secret,
            "refresh_token": self.refresh_token,
        }), "Gmail token", idempotent=True, attempts=self.attempts, backoff=self.backoff)
        if r.status_code != 200:
            # Google's error code (invalid_grant, invalid_client) is safe to show; the body is not echoed.
            code = _json(r).get("error")
            raise ApiError(f"Gmail token: HTTP {r.status_code} {code if isinstance(code, str) else ''}".strip(),
                           r.status_code)
        data = _json(r)
        self._token = data["access_token"]
        # A minute early, so a token never expires between this check and the call.
        self._token_expires = time.monotonic() + max(0, int(data.get("expires_in", 3600)) - 60)
        return self._token

    def _request(self, method: str, path: str, name: str, idempotent: bool = True, **kwargs) -> dict:
        for retry_auth in (True, False):
            token = self._access_token()
            r = request_with_retry(
                lambda: self.http.request(method, self.api + path, headers={"Authorization": f"Bearer {token}"},
                                          **kwargs),
                name, idempotent, attempts=self.attempts, backoff=self.backoff)
            # 401: the token was revoked or expired early. Gmail did nothing, so one new token is safe.
            if r.status_code == 401 and retry_auth:
                self._token = None
                continue
            break
        if r.status_code == 404:
            raise NotFound(f"{name}: HTTP 404", 404)
        if r.status_code >= 400:
            message = (_json(r).get("error") or {})
            message = message.get("message", "") if isinstance(message, dict) else ""
            raise ApiError(f"{name}: HTTP {r.status_code} {message[:200]}".strip(), r.status_code)
        return _json(r)


def _json(r: httpx.Response) -> dict:
    try:
        data = r.json()
    except ValueError:
        return {}
    return data if isinstance(data, dict) else {}


# -- parsing ------------------------------------------------------------------------------
def parse_message(data: dict, fetch=None) -> Message:
    """A Gmail messages.get?format=full resource as a Message. fetch(attachment_id) returns the
    base64url data of a text part Gmail did not inline (Gmail.get gives it)."""
    payload = data.get("payload") or {}
    headers: dict[str, str] = {}
    for h in payload.get("headers") or []:
        headers.setdefault(h["name"], _decode(h.get("value", "")))
    lookup = {k.lower(): v for k, v in reversed(list(headers.items()))}
    if data.get("internalDate"):
        date = datetime.fromtimestamp(int(data["internalDate"]) / 1000, UTC)
    else:
        try:
            date = parsedate_to_datetime(lookup.get("date", "")).astimezone(UTC)
        except (TypeError, ValueError):
            date = datetime.now(UTC)
    plain, html, status, attachments, attached = [], [], [], [], []
    _walk(payload, plain, html, status, attachments, attached, fetch)
    if plain:
        text = "\n".join(plain)
    elif html:
        text = html_text("\n".join(html))
    else:
        text = ""
    return Message(
        id=data["id"],
        thread_id=data.get("threadId", ""),
        rfc_message_id=lookup.get("message-id"),
        from_addr=parseaddr(lookup.get("from", ""))[1].lower(),
        to_addrs=[a.lower() for _, a in getaddresses([lookup.get("to", "")]) if a],
        subject=lookup.get("subject", ""),
        date=date.strftime("%Y-%m-%dT%H:%M:%SZ"),
        headers=headers,
        label_ids=list(data.get("labelIds") or []),
        text=text.strip(),
        dsn_actions=[a.lower() for block in status for a in _DSN_ACTION.findall(block)],
        dsn_failed=_dsn_failed(status),
        attachment_types=attachments,
        attached_message_ids=attached,
    )


_DSN_ACTION = re.compile(r"^action:\s*([a-z]+)", re.I | re.M)
_DSN_RECIPIENT = re.compile(r"^(?:final|original)-recipient:\s*[^;\n]*;\s*<?([^\s<>]+@[^\s<>]+)>?", re.I | re.M)


def _dsn_failed(status: list[str]) -> list[str]:
    """The recipients of the `Action: failed` blocks of RFC 3464 delivery-status parts (each
    per-recipient block is separated by a blank line)."""
    failed: list[str] = []
    for text in status:
        for block in re.split(r"\n\s*\n", text.replace("\r\n", "\n")):
            if "failed" in (a.lower() for a in _DSN_ACTION.findall(block)):
                failed += [r.lower() for r in _DSN_RECIPIENT.findall(block)]
    return list(dict.fromkeys(failed))
# Quoted history in HTML mail (VOL-58 review M7): Gmail, Apple Mail and Thunderbird quote in a
# blockquote or a gmail_quote/moz-cite-prefix block; Yahoo in yahoo_quoted.
_QUOTE_SELECTORS = ("blockquote", ".gmail_quote", ".gmail_attr", ".moz-cite-prefix", ".yahoo_quoted")


def html_text(html: str) -> str:
    """The text of an HTML body without its quoted history, so an earlier message of ours (with
    its opt-out line) is never read as the sender's own words. Outlook does not nest the quote: its
    reply header (div#divRplyFwdMsg, or the older div with a top border holding "From:",
    "Lähettäjä:" or "Från:") is followed by the quoted message as siblings, so everything from the
    header on is dropped."""
    soup = BeautifulSoup(html, "lxml")
    for el in soup.select(", ".join(_QUOTE_SELECTORS)):
        if not el.decomposed:
            el.decompose()
    header = soup.find(id="divRplyFwdMsg") or next(
        (d for d in soup.find_all("div", style=True)
         if "border-top" in d["style"].replace(" ", "").lower()
         and re.search(r"\b(from|lähettäjä|från)\s*:", d.get_text(" "), re.I)),
        None)
    if header is not None:
        _cut_from(header)
    return soup.get_text("\n")


def _cut_from(el) -> None:
    """Remove el and everything after it in document order."""
    node = el
    while node is not None and node.parent is not None:
        for sibling in list(node.next_siblings):
            sibling.extract()
        node = node.parent
    el.extract()


def _walk(part: dict, plain: list[str], html: list[str], status: list[str], attachments: list[str],
          attached: list[str], fetch=None) -> None:
    """Collect text parts in order. Attachments are skipped, never descended into (only their MIME
    type goes to attachments): a part with a file name or `Content-Disposition: attachment`, an
    application/* part, and an attached message (message/rfc822, whose Message-IDs go to attached),
    so an attached earlier email is never read as the sender's own words (Greptile #5). A delivery
    report's text/rfc822-headers part counts as text, so the bounced message's Message-ID is in
    Message.text, and its message/delivery-status part goes to status. A text part with an
    attachmentId and no data is fetched when fetch is given."""
    mime = (part.get("mimeType") or "").lower()
    disposition = next((h.get("value", "") for h in part.get("headers") or []
                        if h.get("name", "").lower() == "content-disposition"), "").strip().lower()
    if mime == "message/rfc822":
        attachments.append(mime)
        attached += _message_ids(part)
        return
    if part.get("filename") or disposition.startswith("attachment") or mime.startswith("application/"):
        attachments.append(mime)
        return
    if part.get("parts"):
        for child in part["parts"]:
            _walk(child, plain, html, status, attachments, attached, fetch)
        return
    body = part.get("body") or {}
    data = body.get("data")
    if not data and body.get("attachmentId") and fetch and mime in ("text/plain", "text/html"):
        data = fetch(body["attachmentId"])
    if not data:
        return
    content = base64.urlsafe_b64decode(data + "=" * (-len(data) % 4))
    # Gmail's format=full serves text parts already converted to UTF-8 but keeps the original
    # Content-Type charset (checked 2026-12-18 on an Outlook reply: raw MIME `l=E4hett=E4m=E4si`
    # with charset="Windows-1252", body.data UTF-8 `l\xc3\xa4hett...`). Decoding by the header
    # garbled every non-UTF-8 reply ("lÃ¤hettÃ¤mÃ¤si"). So UTF-8 first; the declared charset only
    # for bytes that are not valid UTF-8 (unconfirmed whether Gmail ever serves those).
    try:
        value = content.decode("utf-8")
    except UnicodeDecodeError:
        charset = "utf-8"
        for h in part.get("headers") or []:
            if h["name"].lower() == "content-type" and "charset=" in h["value"].lower():
                charset = h["value"].lower().split("charset=", 1)[1].split(";")[0].strip().strip('"') or "utf-8"
        try:
            value = content.decode(charset, errors="replace")
        except LookupError:
            value = content.decode("utf-8", errors="replace")
    value = value.replace("\r\n", "\n")
    if mime in ("text/plain", "text/rfc822-headers"):
        plain.append(value)
    elif mime == "text/html":
        html.append(value)
    elif mime == "message/delivery-status":
        status.append(value)


def _message_ids(part: dict) -> list[str]:
    """The attached message's own Message-ID: from the message/rfc822 part's headers, or from its
    first child (the attached message's top-level part, as Gmail nests it). Never from deeper parts:
    a message attached inside the returned original is another message (CodeRabbit)."""
    for node in [part, *(part.get("parts") or [])[:1]]:
        found = [h.get("value", "").strip() for h in node.get("headers") or []
                 if h.get("name", "").lower() == "message-id" and h.get("value", "").strip()]
        if found:
            return found[:1]
    return []


def _decode(value: str) -> str:
    """Header text with any RFC 2047 encoded words decoded."""
    try:
        return str(make_header(decode_header(value)))
    except (ValueError, LookupError):
        return value
