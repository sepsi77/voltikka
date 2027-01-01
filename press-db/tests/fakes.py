"""Fake Gmail and Task Buddy HTTP servers for the outreach tests (VOL-58).

Each fake is a real HTTP server on 127.0.0.1 with a random port, so the clients run their real
httpx code. State is in memory; every handler runs under one lock. Fault injection per route:
fail_next(route, n, status) answers the next n calls with an error without doing anything, and
lose_next_response(route) does the work and then drops the connection, as when a client loses the
answer to a request the server carried out.

Gmail routes: token, send, list, get, trash. Task Buddy routes: the op names (tasks.create, ...).
"""

from __future__ import annotations

import base64
import itertools
import json
import re
import threading
import time
from datetime import UTC, datetime
from email import policy
from email.message import EmailMessage
from email.parser import BytesParser
from email.utils import format_datetime, getaddresses, make_msgid, parseaddr
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse


class _Error(Exception):
    def __init__(self, status: int, body: dict):
        self.status, self.body = status, body


class _Server:
    """A threaded HTTP server; subclasses map (method, path) to (route, handler)."""

    def __init__(self):
        fake = self

        class Handler(BaseHTTPRequestHandler):
            protocol_version = "HTTP/1.1"

            def log_message(self, *args):
                pass

            def do_GET(self):
                fake._dispatch(self, "GET")

            def do_POST(self):
                fake._dispatch(self, "POST")

        self.lock = threading.RLock()
        self._faults: dict[str, list] = {}
        self.calls: list[str] = []          # every route called, in order (faults included)
        self.httpd = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        self.httpd.daemon_threads = True
        self.url = f"http://127.0.0.1:{self.httpd.server_address[1]}"
        self._thread = threading.Thread(target=self.httpd.serve_forever, kwargs={"poll_interval": 0.02},
                                        daemon=True)
        self._thread.start()

    def close(self) -> None:
        self.httpd.shutdown()
        self.httpd.server_close()

    def fail_next(self, route: str, n: int = 1, status: int = 503) -> None:
        """The next n calls of route answer status and change nothing."""
        with self.lock:
            self._faults.setdefault(route, []).extend([status] * n)

    def fail_after(self, route: str, passing: int, status: int = 403) -> None:
        """The next `passing` calls of route work; the one after them answers status."""
        with self.lock:
            self._faults.setdefault(route, []).extend([None] * passing + [status])

    def lose_next_response(self, route: str) -> None:
        """The next call of route is carried out, then the connection drops without an answer."""
        with self.lock:
            self._faults.setdefault(route, []).append("drop")

    def count(self, route: str) -> int:
        return self.calls.count(route)

    # -- subclass interface -----------------------------------------------------------------
    def route(self, method: str, path: str):
        raise NotImplementedError

    def error_body(self, status: int, message: str) -> dict:
        raise NotImplementedError

    # -- plumbing -------------------------------------------------------------------------
    def _dispatch(self, h: BaseHTTPRequestHandler, method: str) -> None:
        url = urlparse(h.path)
        length = int(h.headers.get("Content-Length") or 0)
        body = h.rfile.read(length) if length else b""
        query = {k: v[-1] for k, v in parse_qs(url.query).items()}
        found = self.route(method, url.path)
        if not found:
            return self._reply(h, 404, self.error_body(404, f"No route {method} {url.path}"))
        route, handler, args = found
        with self.lock:
            self.calls.append(route)
            fault = self._faults[route].pop(0) if self._faults.get(route) else None
        if isinstance(fault, int):
            return self._reply(h, fault, self.error_body(fault, "injected failure"))
        try:
            with self.lock:
                status, payload = handler(query=query, body=body, headers=h.headers, args=args)
        except _Error as exc:
            status, payload = exc.status, exc.body
        if fault == "drop":
            h.close_connection = True   # the work is done; the client hears nothing
            return
        self._reply(h, status, payload)

    @staticmethod
    def _reply(h: BaseHTTPRequestHandler, status: int, payload: dict) -> None:
        data = json.dumps(payload, ensure_ascii=False).encode()
        h.send_response(status)
        h.send_header("Content-Type", "application/json; charset=utf-8")
        h.send_header("Content-Length", str(len(data)))
        h.end_headers()
        h.wfile.write(data)


def _now_iso() -> str:
    return datetime.now(UTC).isoformat(timespec="milliseconds").replace("+00:00", "Z")


# =========================================================================================
# Gmail
# =========================================================================================
class FakeGmail(_Server):
    """The outreach mailbox. Messages keep their raw MIME; messages.get builds a Gmail-style
    format=full payload (nested parts, base64url bodies) from it."""

    API = "/gmail/v1/users/me"

    def __init__(self, mailbox: str = "outreach@voltikka.fi", client_id: str = "test-client-id",
                 client_secret: str = "test-client-secret", refresh_token: str = "test-refresh-token",
                 token_lifetime: int = 3599):
        self.mailbox = mailbox
        self.client_id, self.client_secret, self.refresh_token = client_id, client_secret, refresh_token
        self.token_lifetime = token_lifetime
        self.page_size = 500                  # messages.list page cap (Gmail: 500); tests lower it
        self.subject_mismatches = 0           # sends with a threadId whose subject did not match it
        self.tokens: set[str] = set()
        self.token_requests = 0
        self.messages: dict[str, dict] = {}   # id -> {id, threadId, labelIds, raw, internalDate}
        self.external: set[str] = set()       # messages whose text parts come as attachmentId (externalize)
        self._ids = itertools.count(0x18c2f0a1b2c30000)
        self._last_ms = 0
        super().__init__()

    def route(self, method, path):
        api = self.API
        if method == "POST" and path == "/token":
            return "token", self._token, ()
        if method == "POST" and path == f"{api}/messages/send":
            return "send", self._authed(self._send), ()
        if method == "GET" and path == f"{api}/messages":
            return "list", self._authed(self._list), ()
        if method == "GET" and (m := re.fullmatch(rf"{api}/messages/([^/]+)", path)):
            return "get", self._authed(self._get), m.groups()
        if method == "GET" and (m := re.fullmatch(rf"{api}/messages/([^/]+)/attachments/([^/]+)", path)):
            return "attachment", self._authed(self._attachment), m.groups()
        if method == "POST" and (m := re.fullmatch(rf"{api}/threads/([^/]+)/trash", path)):
            return "trash", self._authed(self._trash), m.groups()
        if method == "POST" and (m := re.fullmatch(rf"{api}/messages/([^/]+)/trash", path)):
            return "trash_message", self._authed(self._trash_message), m.groups()
        return None

    def error_body(self, status, message):
        names = {400: "INVALID_ARGUMENT", 401: "UNAUTHENTICATED", 404: "NOT_FOUND", 429: "RESOURCE_EXHAUSTED",
                 500: "INTERNAL", 503: "UNAVAILABLE"}
        return {"error": {"code": status, "message": message, "status": names.get(status, "UNKNOWN")}}

    # -- test helpers ---------------------------------------------------------------------
    def expire_tokens(self) -> None:
        """Every issued access token stops working (the next API call gets 401)."""
        with self.lock:
            self.tokens.clear()

    def parsed(self, message_id: str) -> EmailMessage:
        return BytesParser(policy=policy.default).parsebytes(self.messages[message_id]["raw"])

    def sent(self) -> list[EmailMessage]:
        """Parsed messages with label SENT, oldest first."""
        return [self.parsed(m["id"]) for m in self._ordered() if "SENT" in m["labelIds"]][::-1]

    def thread(self, thread_id: str) -> list[dict]:
        """The thread's stored messages, oldest first."""
        return [m for m in self._ordered() if m["threadId"] == thread_id][::-1]

    def archive(self, message_id: str) -> None:
        """Seppo archives a message in Gmail: the INBOX label goes."""
        with self.lock:
            m = self.messages[message_id]
            m["labelIds"] = [lbl for lbl in m["labelIds"] if lbl != "INBOX"]

    def deliver(self, msg: EmailMessage | bytes, thread_id: str | None = None,
                labels: tuple[str, ...] = ("INBOX", "UNREAD"), at: datetime | None = None) -> str:
        """Store a message as if Gmail received it; its Gmail id. A new thread unless thread_id."""
        raw = msg if isinstance(msg, bytes) else msg.as_bytes(policy=policy.SMTP)
        with self.lock:
            return self._store(raw, thread_id, list(labels), at)

    def reply(self, thread_id: str, from_addr: str, text: str, quote: bool = True, at: datetime | None = None,
              name: str = "") -> str:
        """The journalist replies in the thread, quoting the last message below a Finnish attribution
        line when quote is true."""
        last = self.parsed(self.thread(thread_id)[-1]["id"])
        body = text
        if quote:
            quoted = "\n".join("> " + line for line in last.get_body(("plain",)).get_content().splitlines())
            body += f"\n\nma 7.12.2026 klo 9.00 {last['From']} kirjoitti:\n{quoted}\n"
        msg = self._new(f"{name} <{from_addr}>" if name else from_addr, self.mailbox, _re(last["Subject"]), body)
        msg["In-Reply-To"] = last["Message-ID"]
        msg["References"] = " ".join(filter(None, [last.get("References"), last["Message-ID"]]))
        return self.deliver(msg, thread_id, at=at)

    def auto_reply(self, thread_id: str, from_addr: str, text: str = "Olen lomalla 14.12. asti.",
                   headers: dict | None = None, at: datetime | None = None) -> str:
        """An out-of-office answer in the thread. headers default: Auto-Submitted and X-Autoreply."""
        last = self.parsed(self.thread(thread_id)[-1]["id"])
        msg = self._new(from_addr, self.mailbox, f"Automaattinen vastaus: {last['Subject']}", text)
        msg["In-Reply-To"] = last["Message-ID"]
        for key, value in (headers if headers is not None
                           else {"Auto-Submitted": "auto-replied", "X-Autoreply": "yes"}).items():
            msg[key] = value
        return self.deliver(msg, thread_id, at=at)

    def bounce(self, rfc_message_id: str, recipient: str, thread_id: str | None = None,
               at: datetime | None = None, action: str = "failed", subject: str | None = None) -> str:
        """A delivery status notification from mailer-daemon (RFC 3464 multipart/report) that quotes
        the original Message-ID in its text/rfc822-headers part and in its text. Its own thread
        unless thread_id. action is the per-recipient Action field (failed, delayed, delivered,
        relayed, expanded)."""
        b = f"bounce{next(self._ids):x}"
        subject = subject or ("Delivery Status Notification (Failure)" if action == "failed"
                              else "Delivery Status Notification (Delay)" if action == "delayed"
                              else "Delivery Status Notification")
        raw = (
            "From: Mail Delivery Subsystem <mailer-daemon@googlemail.com>\r\n"
            f"To: {self.mailbox}\r\n"
            f"Subject: {subject}\r\n"
            f"Date: {format_datetime(at or datetime.now(UTC))}\r\n"
            f"Message-ID: {make_msgid(domain='mx.google.com')}\r\n"
            "Auto-Submitted: auto-replied\r\n"
            "MIME-Version: 1.0\r\n"
            f'Content-Type: multipart/report; report-type=delivery-status; boundary="{b}"\r\n'
            "\r\n"
            f"--{b}\r\n"
            'Content-Type: text/plain; charset="UTF-8"\r\n'
            "\r\n"
            "Address not found\r\n\r\n"
            f"Your message wasn't delivered to {recipient} because the address couldn't be found, "
            "or is unable to receive mail.\r\n"
            f"Original Message-ID: {rfc_message_id}\r\n"
            f"--{b}\r\n"
            "Content-Type: message/delivery-status\r\n"
            "\r\n"
            "Reporting-MTA: dns; googlemail.com\r\n"
            "\r\n"
            f"Final-Recipient: rfc822; {recipient}\r\n"
            f"Action: {action}\r\n"
            f"Status: {'5.1.1' if action == 'failed' else '4.4.7' if action == 'delayed' else '2.0.0'}\r\n"
            "Diagnostic-Code: smtp; 550 5.1.1 The email account that you tried to reach does not exist.\r\n"
            f"--{b}\r\n"
            "Content-Type: text/rfc822-headers\r\n"
            "\r\n"
            f"Message-ID: {rfc_message_id}\r\n"
            f"From: {self.mailbox}\r\n"
            f"To: {recipient}\r\n"
            f"--{b}--\r\n"
        ).encode()
        return self.deliver(raw, thread_id, at=at)

    def reply_html(self, thread_id: str, from_addr: str, html: str, at: datetime | None = None) -> str:
        """An HTML-only reply in the thread (no text/plain part), as some clients send; html is the
        whole body, quoted history included as that client writes it."""
        last = self.parsed(self.thread(thread_id)[-1]["id"])
        msg = self._new(from_addr, self.mailbox, _re(last["Subject"]), "x")
        msg.set_content(html, subtype="html")
        msg["In-Reply-To"] = last["Message-ID"]
        return self.deliver(msg, thread_id, at=at)

    def new_message(self, from_addr: str, subject: str, text: str, at: datetime | None = None) -> str:
        """A journalist starts a new conversation (new thread, inbox)."""
        return self.deliver(self._new(from_addr, self.mailbox, subject, text), at=at)

    def send_by_hand(self, thread_id: str, to: str, text: str, at: datetime | None = None) -> str:
        """Seppo answers in the Gmail web client: a SENT message in the thread."""
        last = self.parsed(self.thread(thread_id)[-1]["id"])
        msg = self._new(f"Seppo Puusa <{self.mailbox}>", to, _re(last["Subject"]), text)
        msg["In-Reply-To"] = last["Message-ID"]
        msg["References"] = " ".join(filter(None, [last.get("References"), last["Message-ID"]]))
        return self.deliver(msg, thread_id, labels=("SENT",), at=at)

    # -- handlers -------------------------------------------------------------------------
    def _authed(self, handler):
        def wrapped(headers, **kwargs):
            auth = headers.get("Authorization", "")
            if not auth.startswith("Bearer ") or auth[7:] not in self.tokens:
                raise _Error(401, self.error_body(401, "Request had invalid authentication credentials."))
            return handler(**kwargs)
        return wrapped

    def _token(self, body, **_):
        form = {k: v[-1] for k, v in parse_qs(body.decode()).items()}
        self.token_requests += 1
        if form.get("grant_type") != "refresh_token":
            return 400, {"error": "unsupported_grant_type"}
        if (form.get("client_id"), form.get("client_secret")) != (self.client_id, self.client_secret):
            return 401, {"error": "invalid_client", "error_description": "Unauthorized"}
        if form.get("refresh_token") != self.refresh_token:
            return 400, {"error": "invalid_grant", "error_description": "Bad Request"}
        token = f"ya29.fake-{self.token_requests}"
        self.tokens.add(token)
        return 200, {"access_token": token, "expires_in": self.token_lifetime, "token_type": "Bearer",
                     "scope": "https://www.googleapis.com/auth/gmail.modify"}

    def _send(self, body, **_):
        data = json.loads(body or b"{}")
        if not data.get("raw"):
            return 400, self.error_body(400, "Invalid value for raw")
        raw = base64.urlsafe_b64decode(data["raw"] + "=" * (-len(data["raw"]) % 4))
        thread = data.get("threadId")
        # The message that started the thread, by storage order: a send has the real clock's time, a
        # delivered message can have a test's fixed one, so their times do not order them.
        first = next((m for m in self.messages.values() if m["threadId"] == thread), None) if thread else None
        if thread and not first:
            return 404, self.error_body(404, "Requested entity was not found.")
        if first and _topic(self._subject(raw)) != _topic(self._subject(first["raw"])):
            # Like Gmail: a message joins the requested thread only when its subject matches the
            # thread's (Re:/VS: prefixes aside); otherwise it starts a new thread.
            self.subject_mismatches += 1
            thread = None
        mid = self._store(raw, thread, ["SENT"], None)
        m = self.messages[mid]
        return 200, {"id": m["id"], "threadId": m["threadId"], "labelIds": m["labelIds"]}

    def _list(self, query, **_):
        # One level of parentheses around an OR group, as in "(from:a OR to:a)".
        terms = [t.strip("()") for t in (query.get("q") or "").split()]
        # Only the API parameter brings spam and trash in (VOL-58 D22): a query term like
        # `in:anywhere` does not, so a test proves the parameter is set.
        anywhere = query.get("includeSpamTrash") == "true"
        # Like Gmail, OR binds tighter than the implied AND between terms: "a b OR c" is a AND (b OR c).
        groups: list[list[str]] = []
        for i, t in enumerate(terms):
            if t == "OR":
                continue
            if i > 0 and terms[i - 1] == "OR" and groups:
                groups[-1].append(t)
            else:
                groups.append([t])
        hits = [m for m in self._ordered()
                if (anywhere or not {"TRASH", "SPAM"} & set(m["labelIds"]))   # Gmail hides both by default
                and all(any(self._match(m, t) for t in g) for g in groups)]
        start = int(query.get("pageToken") or 0)
        size = min(int(query.get("maxResults") or 100), self.page_size)
        page = hits[start:start + size]
        result = {"resultSizeEstimate": len(page)}
        if page:
            result["messages"] = [{"id": m["id"], "threadId": m["threadId"]} for m in page]
        if start + size < len(hits):
            result["nextPageToken"] = str(start + size)
        return 200, result

    def _match(self, m: dict, term: str) -> bool:
        if term.startswith("-"):
            return not self._match(m, term[1:])
        key, _, value = term.partition(":")
        if key == "rfc822msgid":
            header = self.parsed(m["id"]).get("Message-ID") or ""
            return header.strip().strip("<>").lower() == value.strip("<>").lower()
        if key == "in" and value in ("inbox", "sent", "trash", "spam", "drafts"):
            return {"drafts": "DRAFT"}.get(value, value.upper()) in m["labelIds"]
        if key == "in" and value == "anywhere":
            return True
        if key == "after" and value.isdigit():
            return int(m["internalDate"]) // 1000 > int(value)
        if key == "from":
            return value.lower() in (parseaddr(self.parsed(m["id"]).get("From") or "")[1]).lower()
        if key == "to":
            msg = self.parsed(m["id"])
            return any(value.lower() in a.lower() for _, a in getaddresses(msg.get_all("To", []) + msg.get_all("Cc", [])))
        raise _Error(400, self.error_body(400, f"fake Gmail does not support the search term {term!r}"))

    def externalize(self, message_id: str) -> None:
        """Gmail gives a large text part only as `body.attachmentId`; this message's text parts come so."""
        self.external.add(message_id)

    def _get(self, args, **_):
        m = self.messages.get(args[0])
        if not m:
            return 404, self.error_body(404, "Requested entity was not found.")
        msg = BytesParser(policy=policy.default).parsebytes(m["raw"])
        payload = _payload(msg, "")
        if m["id"] in self.external:
            _externalize(payload)
        return 200, {
            "id": m["id"], "threadId": m["threadId"], "labelIds": list(m["labelIds"]),
            "snippet": "", "historyId": "1", "internalDate": str(m["internalDate"]),
            "sizeEstimate": len(m["raw"]), "payload": payload,
        }

    def _attachment(self, args, **_):
        m = self.messages.get(args[0])
        found = m and _find_part(_payload(BytesParser(policy=policy.default).parsebytes(m["raw"]), ""), args[1])
        if not found:
            return 404, self.error_body(404, "Requested entity was not found.")
        return 200, {"size": found["body"]["size"], "data": found["body"]["data"]}

    def _trash(self, args, **_):
        thread = [m for m in self.messages.values() if m["threadId"] == args[0]]
        if not thread:
            return 404, self.error_body(404, "Requested entity was not found.")
        for m in thread:
            m["labelIds"] = [lbl for lbl in m["labelIds"] if lbl not in ("INBOX", "UNREAD")] + ["TRASH"]
        return 200, {"id": args[0], "messages": [{"id": m["id"], "threadId": m["threadId"],
                                                    "labelIds": m["labelIds"]} for m in thread]}

    def _trash_message(self, args, **_):
        m = self.messages.get(args[0])
        if not m:
            return 404, self.error_body(404, "Requested entity was not found.")
        m["labelIds"] = [lbl for lbl in m["labelIds"] if lbl not in ("INBOX", "UNREAD")] + ["TRASH"]
        return 200, {"id": m["id"], "threadId": m["threadId"], "labelIds": m["labelIds"]}

    @staticmethod
    def _subject(raw: bytes) -> str:
        return str(BytesParser(policy=policy.default).parsebytes(raw, headersonly=True).get("Subject") or "")

    # -- storage --------------------------------------------------------------------------
    def _store(self, raw: bytes, thread_id: str | None, labels: list[str], at: datetime | None) -> str:
        mid = f"{next(self._ids):x}"
        ms = int((at.timestamp() if at else time.time()) * 1000)
        if at is None:   # strictly increasing, so "newest first" is stable within one test
            ms = max(ms, self._last_ms + 1)
            self._last_ms = ms
        self.messages[mid] = {"id": mid, "threadId": thread_id or mid, "labelIds": labels, "raw": raw,
                              "internalDate": ms, "seq": len(self.messages)}
        return mid

    def _ordered(self) -> list[dict]:
        """Newest first, like Gmail."""
        return sorted(self.messages.values(), key=lambda m: (m["internalDate"], m["seq"]), reverse=True)

    @staticmethod
    def _new(sender: str, to: str, subject: str, text: str) -> EmailMessage:
        msg = EmailMessage()
        msg["From"] = sender
        msg["To"] = to
        msg["Subject"] = subject
        msg["Date"] = format_datetime(datetime.now(UTC))
        domain = parseaddr(sender)[1].rpartition("@")[2] or "example.fi"
        msg["Message-ID"] = make_msgid(domain=domain)
        msg.set_content(text)
        return msg


def _topic(subject: str) -> str:
    """A subject without its reply and forward prefixes, case and spacing folded (Gmail's thread match)."""
    return " ".join(re.sub(r"^(\s*(re|vs|fwd?|aw|sv)\s*:\s*)+", "", subject, flags=re.I).lower().split())


def _re(subject: str) -> str:
    return subject if subject.lower().startswith("re:") else f"Re: {subject}"


def _payload(part, part_id: str) -> dict:
    """One MIME part as a Gmail format=full payload node."""
    mime = part.get_content_type()
    node = {
        "partId": part_id,
        "mimeType": mime,
        "filename": part.get_filename() or "",
        # Gmail gives each header unfolded, as one name/value pair.
        "headers": [{"name": k, "value": re.sub(r"\r?\n(?=[ \t])", "", str(v))} for k, v in part.raw_items()],
    }
    if mime.startswith("multipart/") or mime == "message/rfc822":
        children = part.get_payload()
        node["body"] = {"size": 0}
        node["parts"] = [_payload(c, f"{part_id}.{i}" if part_id else str(i)) for i, c in enumerate(children)]
        return node
    if mime == "message/delivery-status":
        content = "\r\n".join(block.as_string() for block in part.get_payload()).encode()
    elif part.get_content_maintype() == "text":
        # Gmail serves text parts converted to UTF-8 and keeps the declared charset header.
        raw = part.get_payload(decode=True) or b""
        try:
            content = raw.decode(part.get_content_charset() or "utf-8", errors="replace").encode()
        except LookupError:  # an unknown charset label: read the bytes as UTF-8, as the parser does
            content = raw.decode("utf-8", errors="replace").encode()
    else:
        content = part.get_payload(decode=True) or b""
    node["body"] = {"size": len(content), "data": base64.urlsafe_b64encode(content).decode()}
    return node


def _externalize(node: dict) -> None:
    """Text parts lose `body.data` and get `body.attachmentId` (the part id), as Gmail does for large ones."""
    for child in node.get("parts", []):
        _externalize(child)
    if node["mimeType"] in ("text/plain", "text/html") and "data" in node["body"]:
        node["body"] = {"size": node["body"]["size"], "attachmentId": f"att-{node['partId'] or 'root'}"}


def _find_part(node: dict, attachment_id: str) -> dict | None:
    if f"att-{node['partId'] or 'root'}" == attachment_id and "data" in node["body"]:
        return node
    return next((f for c in node.get("parts", []) if (f := _find_part(c, attachment_id))), None)


# =========================================================================================
# Task Buddy
# =========================================================================================
def parse_mentions(markdown: str) -> list[str]:
    """Task Buddy's parseMentions (task-buddy packages/domain/src/markdown.ts), line for line: code
    spans and blocks out, then `@name` not preceded by a word character, `@` or `.`. JavaScript's
    \\w and the i flag without u are ASCII-only, hence the explicit ASCII classes."""
    without_code = re.sub(r"`[^`\n]*`", "", re.sub(r"```[\s\S]*?```", "", markdown))
    found: list[str] = []
    for m in re.finditer(r"(?<![A-Za-z0-9_@.])@([A-Za-z0-9][A-Za-z0-9_-]*)", without_code):
        if m.group(1).lower() not in found:
            found.append(m.group(1).lower())
    return found


_LABEL = re.compile(r"^[a-z0-9][a-z0-9._:-]{0,39}$")
_STATUSES = ("backlog", "todo", "in_progress", "waiting", "in_review", "done", "canceled")
_CODES = {400: "invalid", 401: "unauthorized", 403: "forbidden", 404: "not_found", 409: "conflict",
          413: "too_large", 500: "internal", 503: "unavailable"}


class FakeTaskBuddy(_Server):
    """The Task Buddy ops the outreach code uses, over POST /api/ops/<op>, as the contracts document
    describes them: waiting needs waiting_on, labels are normalised, docs keep revisions, tasks.list
    has no body_md, full-text query matches when every query token is in the title or body (a
    query in double quotes: the tokens next to each other, in order), limit caps the list and
    there is no cursor, as in Task Buddy. create/update/comment return the assignee and author as
    {type, id}; get/list add name and handle.

    HTTP calls act as the worker token. act(op, body, actor) runs an op in process as an agent or a
    user (e.g. Seppo adding "approved"), without faults. assignments logs every assignee change."""

    def __init__(self, token: str = "test-taskbuddy-token", space: str = "voltikka", space_key: str = "VOL",
                 agents: tuple[str, ...] = ("press-outreach",), users: tuple[str, ...] = ("seppo-puusa",)):
        self.token, self.space, self.space_key = token, space, space_key
        self.actors = {"worker": {"type": "token", "id": "token-worker", "name": "press-db worker", "handle": None}}
        for slug in agents:
            self.actors[slug] = {"type": "agent", "id": f"agent-{slug}", "name": slug, "handle": slug}
        for handle in users:
            self.actors[handle] = {"type": "user", "id": f"user-{handle}", "name": handle, "handle": handle}
        self.tasks: dict[str, dict] = {}
        self.docs: dict[str, dict] = {}
        self.assignments: list[dict] = []
        self.deleted_titles: list[str] = []
        self._numbers = itertools.count(1000)
        self._seq = itertools.count(1)
        super().__init__()

    def route(self, method, path):
        if method == "POST" and (m := re.fullmatch(r"/api/ops/([a-z_]+\.[a-z_]+)", path)):
            op = m.group(1)
            fn = getattr(self, "_" + op.replace(".", "_"), None)
            if fn:
                return op, self._http(fn), ()
        return None

    def error_body(self, status, message):
        return {"error": {"code": _CODES.get(status, "internal"), "message": message}}

    # -- test helpers ---------------------------------------------------------------------
    def act(self, op: str, body: dict, actor: str = "seppo-puusa") -> dict:
        """Run an op in process as an agent slug or user handle; its result (raises on an error)."""
        with self.lock:
            return getattr(self, "_" + op.replace(".", "_"))(body, self.actors[actor])

    def task(self, key: str) -> dict:
        """The stored task (body_md, labels, assignee handle, status, comments)."""
        return self.tasks[key]

    def write_draft(self, key: str, subject: str, angle: str, body: str, actor: str = "press-outreach") -> int:
        """The agent writes the next draft-N.md in the contract format; N."""
        from press_db.taskbuddy import draft_slot   # the worker's matcher: root-level draft-N.md only

        slot = 1 + max([n for p in self.docs if (n := draft_slot(p, key))] or [0])
        self.act("docs.write", {"task": key, "path": f"draft-{slot}.md",
                                "body_md": f"Subject: {subject}\nAngle: {angle}\n\n{body}"}, actor)
        return slot

    # -- plumbing -------------------------------------------------------------------------
    def _http(self, fn):
        def wrapped(headers, body, **_):
            if headers.get("Authorization") != f"Bearer {self.token}":
                raise _Error(401, self.error_body(401, "Missing or invalid token"))
            try:
                data = json.loads(body) if body.strip() else {}
            except ValueError:
                raise _Error(400, self.error_body(400, "Request body is not valid JSON")) from None
            return 200, {"result": fn(data, self.actors["worker"])}
        return wrapped

    def _fail(self, status: int, message: str):
        raise _Error(status, self.error_body(status, message))

    def _space(self, ref):
        if ref not in (self.space, self.space_key, None):
            self._fail(404, f'No Space "{ref}"')

    def _get_task(self, ref) -> dict:
        task = self.tasks.get(str(ref).upper()) if ref else None
        if not task:
            self._fail(404, f'Task "{ref}" not found')
        return task

    def _assignee(self, ref):
        name = ref.strip().lstrip("@")
        prefix, _, rest = name.partition(":") if ":" in name else (None, "", name)
        actor = self.actors.get(rest.lower())
        if not actor or actor["type"] == "token" or (prefix and prefix != actor["type"]):
            self._fail(404, f'No agent or user called "{ref}"')
        return actor

    def _labels(self, raw) -> list[str]:
        labels = [re.sub(r"\s+", "-", str(label).strip().lower()) for label in raw or []]
        for label in labels:
            if label and not _LABEL.match(label):
                self._fail(400, f'Label "{label}" may use lowercase letters, digits, ".", "_", ":" and "-"')
        return sorted({label for label in labels if label})

    def _waiting(self, current: dict, body: dict) -> tuple[str, str | None]:
        status = body.get("status") or ("waiting" if body.get("waiting_on") else current["status"])
        if status not in _STATUSES:
            self._fail(400, f"status: invalid value {status!r}")
        if status != "waiting":
            if body.get("waiting_on"):
                self._fail(400, f"waiting_on needs status waiting, not {status}")
            return status, None
        waiting_on = current.get("waiting_on") if "waiting_on" not in body else (body["waiting_on"] or "").strip()
        if not waiting_on:
            self._fail(400, "A waiting task needs waiting_on: who or what it waits on")
        return status, waiting_on

    def _set_assignee(self, task: dict, actor_ref: dict | None, by: dict) -> None:
        old = task["assignee"]
        task["assignee"] = actor_ref
        if (old or {}).get("id") != (actor_ref or {}).get("id"):
            self.assignments.append({"task": task["key"], "assignee": actor_ref["handle"] if actor_ref else None,
                                     "type": actor_ref["type"] if actor_ref else None,
                                     "by": by["handle"] or by["name"], "at": _now_iso()})

    @staticmethod
    def _ref(actor: dict | None) -> dict | None:
        return {"type": actor["type"], "id": actor["id"]} if actor else None

    def _dto(self, task: dict, describe: bool) -> dict:
        out = {k: v for k, v in task.items() if k not in ("comments", "seq")}
        if not describe:
            out["assignee"] = self._ref(task["assignee"])
            out["created_by"] = self._ref(task["created_by"])
        return out

    def _doc_summary(self, doc: dict) -> dict:
        task = re.match(r"tasks/([A-Za-z][A-Za-z0-9]{1,9}-\d+)/", doc["path"])
        return {"id": doc["id"], "path": doc["path"], "title": doc["path"].rsplit("/", 1)[-1], "kind": "doc",
                "scope": "space", "space": self.space, "task": task.group(1) if task else None,
                "revision": doc["revision"], "updated_at": doc["updated_at"]}

    @staticmethod
    def _tokens(text: str) -> set[str]:
        return set(re.findall(r"[a-z0-9]+", text.lower()))

    # -- ops ------------------------------------------------------------------------------
    def _tasks_create(self, body, actor):
        self._space(body.get("space"))
        if not (body.get("title") or "").strip():
            self._fail(400, "title: Too small: expected string to have >=1 characters")
        status, waiting_on = self._waiting({"status": "todo", "waiting_on": None}, body)
        now = _now_iso()
        key = f"{self.space_key}-{next(self._numbers)}"
        task = {"id": f"task-{key.lower()}", "key": key, "space": self.space, "title": body["title"],
                "body_md": body.get("body_md") or "", "status": status, "priority": "none", "assignee": None,
                "waiting_on": waiting_on, "labels": self._labels(body.get("labels")), "parent_id": None,
                "completed_at": now if status in ("done", "canceled") else None,
                "created_by": actor, "created_at": now, "updated_at": now, "comments": [], "seq": next(self._seq)}
        assignee = self._assignee(body["assignee"]) if body.get("assignee") else None
        self.tasks[key] = task
        if assignee:
            self._set_assignee(task, assignee, actor)
        return {"task": self._dto(task, describe=False)}

    def _tasks_list(self, body, actor):
        self._space(body.get("space"))
        limit = int(body.get("limit", 50))
        if not 1 <= limit <= 200:
            self._fail(400, "limit: must be between 1 and 200")
        labels = self._labels(body.get("labels"))
        statuses = body.get("status") or []
        raw_query = (body.get("query") or "").strip()
        # websearch syntax: a query in double quotes is a phrase (its tokens next to each other, in order).
        quoted = len(raw_query) > 1 and raw_query[0] == raw_query[-1] == '"'
        phrase = re.findall(r"[a-z0-9]+", raw_query.lower()) if quoted else None
        query = self._tokens(raw_query)
        assignee = self._assignee(body["assignee"]) if body.get("assignee") else None
        hits = []
        for task in sorted(self.tasks.values(), key=lambda t: t["seq"], reverse=True):
            if statuses and task["status"] not in statuses:
                continue
            if not set(labels) <= set(task["labels"]):
                continue
            if query and not query <= self._tokens(task["title"] + " " + task["body_md"]):
                continue
            if phrase and " ".join(phrase) not in " ".join(re.findall(r"[a-z0-9]+", (task["title"] + " "
                                                                                    + task["body_md"]).lower())):
                continue
            if assignee and (task["assignee"] or {}).get("id") != assignee["id"]:
                continue
            out = self._dto(task, describe=True)
            out["body_preview"] = out.pop("body_md")[:200]
            out["subtasks"] = None
            hits.append(out)
        return {"tasks": hits[:limit]}

    def _tasks_get(self, body, actor):
        task = self._get_task(body.get("task"))
        docs = [self._doc_summary(d) for p, d in sorted(self.docs.items()) if p.startswith(f"tasks/{task['key']}/")]
        return {"task": self._dto(task, describe=True), "parent": None, "subtasks": [],
                "documents": [{**d, "attached": False, "link_id": None} for d in docs], "links": [],
                "linked_from": [], "comments": [dict(c) for c in task["comments"]], "subscribers": []}

    def _tasks_update(self, body, actor):
        task = self._get_task(body.get("task"))
        fields = [k for k in body if k not in ("task", "session_id")]
        if not fields:
            self._fail(400, "Pass at least one field to change")
        status, waiting_on = self._waiting(task, body)
        assignee = task["assignee"]
        if "assignee" in body:
            assignee = self._assignee(body["assignee"]) if body["assignee"] else None
        labels = task["labels"]
        if any(k in body for k in ("labels", "add_labels", "remove_labels")):
            remove = set(self._labels(body.get("remove_labels")))
            base = self._labels(body["labels"]) if "labels" in body else labels
            labels = [lbl for lbl in self._labels(base + list(body.get("add_labels") or [])) if lbl not in remove]
        for key in ("title", "body_md"):
            if key in body:
                task[key] = body[key]
        if status != task["status"]:
            task["completed_at"] = _now_iso() if status in ("done", "canceled") else None
        task.update(status=status, waiting_on=waiting_on, labels=labels, updated_at=_now_iso())
        if "assignee" in body:
            self._set_assignee(task, assignee, actor)
        return {"task": self._dto(task, describe=False)}

    def _tasks_comment(self, body, actor):
        task = self._get_task(body.get("task"))
        if not (body.get("body_md") or "").strip():
            self._fail(400, "body_md: Too small")
        comment = {"id": f"comment-{next(self._seq)}", "author": dict(actor), "body_md": body["body_md"],
                   "mentions": parse_mentions(body["body_md"]), "created_at": _now_iso()}
        task["comments"].append(comment)
        return {"comment": {**comment, "author": self._ref(actor)}, "task": task["key"]}

    def _tasks_delete(self, body, actor):
        task = self._get_task(body.get("task"))
        # Real Task Buddy keeps the title in its `task.deleted` event, which is never pruned.
        self.deleted_titles.append(task["title"])
        del self.tasks[task["key"]]
        for path in [p for p in self.docs if p.startswith(f"tasks/{task['key']}/")]:
            del self.docs[path]
        return {"deleted": [task["key"]], "deleted_files": 0}

    def _docs_path(self, body) -> str:
        path = (body.get("path") or "").strip().lstrip("./")
        if not path:
            self._fail(400, "path: Too small")
        if not body.get("task"):
            return path
        task = self._get_task(body["task"])
        prefix = f"tasks/{task['key']}/"
        if not path.startswith("tasks/"):
            return prefix + path
        if not path.upper().startswith(prefix.upper()):
            self._fail(400, f"With task {task['key']}, give the path inside the task, e.g. decisions.md")
        return path

    def _docs_write(self, body, actor):
        self._space(body.get("space"))
        path = self._docs_path(body)
        doc = self.docs.get(path)
        current = doc["revision"] if doc else 0
        expected = body.get("expected_revision")
        if expected is not None and expected != current:
            self._fail(409, f"Document is at revision {current}, not {expected}. Read it again and retry.")
        now = _now_iso()
        if not doc:
            doc = self.docs[path] = {"id": f"doc-{next(self._seq)}", "path": path, "revision": 0, "revisions": []}
        doc["revision"] += 1
        doc.update(body_md=body.get("body_md", ""), updated_by=actor, updated_at=now)
        doc["revisions"].append({"revision": doc["revision"], "body_md": doc["body_md"], "by": actor, "at": now})
        return {"document": self._doc_summary(doc)}

    def _docs_get(self, body, actor):
        self._space(body.get("space"))
        doc = self.docs.get(body.get("path") or "")
        if not doc:
            self._fail(404, f'Document "{body.get("path")}" not found')
        revision = body.get("revision")
        if revision is not None:
            old = next((r for r in doc["revisions"] if r["revision"] == revision), None)
            if not old:
                self._fail(404, f'Revision {revision} of "{doc["path"]}" not found')
            return {"document": {**self._doc_summary(doc), "revision": revision, "frontmatter": {},
                                 "body_md": old["body_md"], "updated_by": self._ref(old["by"])}, "linked_from": []}
        return {"document": {**self._doc_summary(doc), "frontmatter": {}, "body_md": doc["body_md"],
                             "updated_by": self._ref(doc["updated_by"])}, "linked_from": []}

    def _docs_list(self, body, actor):
        self._space(body.get("space"))
        prefix = body.get("prefix") or ""
        include_tasks = body.get("include_task_docs") or prefix.startswith("tasks/")
        docs = [self._doc_summary(d) for p, d in sorted(self.docs.items())
                if p.startswith(prefix) and (include_tasks or not p.startswith("tasks/"))]
        return {"documents": docs}
