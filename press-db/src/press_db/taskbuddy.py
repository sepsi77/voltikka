"""Task Buddy client for journalist outreach (VOL-58): one task per conversation.

RPC over HTTP: POST {TASKBUDDY_URL}/api/ops/<op> with a JSON body and a Bearer token; success is
200 {"result": ...}, an error {"error": {"code", "message"}}. Conventions (marker line, labels,
draft documents) are in the VOL-58 contracts document. 404 raises NotFound ("gone"), 409 Conflict,
anything else ApiError ("down" or refused). tasks.create and tasks.comment are not idempotent:
they are never repeated after the request may have arrived (Uncertain); the caller finds a created
task by its marker. No ledger rows: the calls cost nothing.
"""

from __future__ import annotations

import re

import httpx

from .apis import ApiError, Conflict, NotFound, Uncertain, request_with_retry  # noqa: F401 (re-exported)

REQUIRED_ENV = ("TASKBUDDY_URL", "TASKBUDDY_TOKEN")
MARKER_PREFIX = "Marker: "
# A draft is a root-level task document tasks/<KEY>/draft-<N>.md, N a positive decimal without
# leading zeros. Nested copies (tasks/<KEY>/archive/draft-2.md) and draft-02.md are not drafts.
_DRAFT = re.compile(r"tasks/([^/]+)/draft-([1-9][0-9]*)\.md")


def draft_slot(path: str, task_key: str) -> int | None:
    """N when path is the draft document tasks/<task_key>/draft-N.md, else None. The one draft
    matcher: every reader that lists drafts uses it."""
    m = _DRAFT.fullmatch(path or "")
    return int(m.group(2)) if m and m.group(1).upper() == task_key.upper() else None


# Task Buddy's mention parser (task-buddy packages/domain/src/markdown.ts, parseMentions) matches
# `@` not preceded by an ASCII word character, `@` or `.`, followed by an ASCII letter or digit.
_MENTION = re.compile(r"(?<![A-Za-z0-9_@.])@(?=[A-Za-z0-9])")
ZWJ = "\u200d"


def no_mentions(text: str) -> str:
    """Text from outside (a journalist's reply, an article title) that mentions nobody when posted:
    a zero-width joiner after every `@` the parser would read as a mention (review M21). The parser
    needs a letter or digit right after `@`, so `@\u200dname` is plain text; e-mail addresses (a
    word character before `@`) stay as they are."""
    return _MENTION.sub("@" + ZWJ, text)


def marker_line(marker: str) -> str:
    """The body line that identifies a conversation task, e.g. "Marker: outreach:review:2026-11:12"."""
    return MARKER_PREFIX + marker


class TaskBuddy:
    # Seconds between retries (times the attempt number); tests set it to 0.
    backoff = 2.0
    attempts = 4
    # tasks.list page size of a marker search (the API maximum, no cursor); tests lower it.
    search_limit = 200

    def __init__(self, settings):
        url, token = settings.secret("TASKBUDDY_URL"), settings.secret("TASKBUDDY_TOKEN")
        missing = [name for name, value in zip(REQUIRED_ENV, (url, token)) if not value]
        if missing:
            raise ApiError(f"Task Buddy not configured: {', '.join(missing)}")
        self.url = url.rstrip("/")
        self.space = settings.get("outreach.space")
        self.http = httpx.Client(headers={"Authorization": f"Bearer {token}"},
                                 timeout=httpx.Timeout(30.0, connect=10.0))

    # -- tasks ----------------------------------------------------------------------------
    def create_task(self, title: str, body_md: str, labels: list[str] | None = None, assignee: str | None = None,
                    status: str | None = None, waiting_on: str | None = None) -> dict:
        """The new task. Not idempotent: on Uncertain, look the task up with find_by_marker."""
        body = {"space": self.space, "title": title, "body_md": body_md, "labels": labels or []}
        for key, value in (("assignee", assignee), ("status", status), ("waiting_on", waiting_on)):
            if value is not None:
                body[key] = value
        return self.call("tasks.create", body, idempotent=False)["task"]

    def list_tasks(self, labels: list[str] | None = None, query: str | None = None, assignee: str | None = None,
                   status: list[str] | str | None = None, limit: int = 200, allow_cut: bool = False) -> list[dict]:
        """Tasks of the Space, newest first, with body_preview (200 characters) and no body_md.
        Labels must all match. query is full text (tokens), so confirm exact text with get_task.
        A full page (limit reached) raises ApiError unless allow_cut: there is no cursor."""
        body: dict = {"space": self.space, "limit": limit}
        if labels:
            body["labels"] = labels
        if query:
            body["query"] = query
        if assignee:
            body["assignee"] = assignee
        if status:
            body["status"] = [status] if isinstance(status, str) else status
        tasks = self.call("tasks.list", body)["tasks"]
        if len(tasks) >= limit and not allow_cut:
            # tasks.list has no cursor (review M19): a full page may hide more, and a caller must
            # never act on a cut list (a marker search would create a second task). Callers keep
            # their lists far below the limit; reaching it stops the run loudly instead.
            raise ApiError(f"Task Buddy tasks.list: {len(tasks)} tasks reached the limit {limit}; "
                           "the list may be cut (no pagination)")
        return tasks

    def get_task(self, key: str) -> dict:
        """{task (with body_md), documents, comments, ...}: comments only come from here."""
        return self.call("tasks.get", {"task": key})

    def update_task(self, key: str, **fields) -> dict:
        """Change only the given fields: title, body_md, status, waiting_on, labels (replace),
        add_labels, remove_labels, assignee (None clears it). A waiting status needs waiting_on."""
        return self.call("tasks.update", {"task": key, **fields})["task"]

    def comment(self, key: str, body_md: str) -> dict:
        """Not idempotent: an Uncertain comment is not posted again."""
        return self.call("tasks.comment", {"task": key, "body_md": body_md}, idempotent=False)["comment"]

    def delete_task(self, key: str) -> list[str]:
        """Deletes the task with its comments and documents; the keys deleted."""
        return self.call("tasks.delete", {"task": key})["deleted"]

    def find_by_marker(self, marker: str) -> dict | None:
        """The task whose body has the exact line "Marker: <marker>" (full get_task result), or None.
        The full-text search only narrows: a near-miss marker shares its tokens.

        None means "no such task": callers expire rows, create tasks and clear markers on it. So a
        search page that is full (the list limit, no cursor) without an exact hit raises ApiError
        instead (verification V6): absence cannot be established from a cut list. An exact hit on
        any page is a hit."""
        line = marker_line(marker)
        # A quoted phrase (websearch syntax): only text with the marker's tokens in order, in
        # practice the marker line, so the hits stay far below the list limit (review M19). The
        # plain token search follows only when the phrase finds no exact hit, as a second chance in
        # case the phrase parses differently than expected.
        for query in (f'"{marker}"', marker):
            hits = self.list_tasks(query=query, limit=self.search_limit, allow_cut=True)
            for hit in hits:
                try:
                    found = self.get_task(hit["key"])
                except NotFound:
                    continue   # deleted between the search and the read
                if line in (found["task"].get("body_md") or "").splitlines():
                    return found
            if len(hits) >= self.search_limit:
                raise ApiError(f"Task Buddy marker search {query!r}: {len(hits)} tasks reached the limit "
                               f"{self.search_limit} without the exact marker; absence cannot be established")
        return None

    # -- task documents (drafts) ------------------------------------------------------------
    def write_doc(self, task_key: str, path: str, body: str, expected_revision: int | None = None) -> dict:
        """Create or replace tasks/<KEY>/<path>. expected_revision 0 = must not exist yet; a
        mismatch raises Conflict."""
        payload = {"task": task_key, "path": path, "body_md": body}
        if expected_revision is not None:
            payload["expected_revision"] = expected_revision
        return self.call("docs.write", payload)["document"]

    def get_doc(self, task_key: str, path: str) -> dict:
        """{path, body_md, revision, updated_by, ...}; NotFound when it does not exist."""
        return self.call("docs.get", {"space": self.space, "path": f"tasks/{task_key}/{path}"})["document"]

    def list_task_docs(self, task_key: str) -> list[dict]:
        """The task's own documents (summaries without bodies)."""
        return self.call("docs.list", {"space": self.space, "prefix": f"tasks/{task_key}/",
                                       "include_task_docs": True})["documents"]

    def draft_slots(self, task_key: str) -> list[int]:
        """The N of every draft-N.md of the task, ascending; the last one is the current draft."""
        return sorted(n for d in self.list_task_docs(task_key) if (n := draft_slot(d["path"], task_key)))

    # -- plumbing -------------------------------------------------------------------------
    def call(self, op: str, body: dict, idempotent: bool = True) -> dict:
        """One RPC; returns its result object."""
        name = f"Task Buddy {op}"
        r = request_with_retry(lambda: self.http.post(f"{self.url}/api/ops/{op}", json=body), name, idempotent,
                               attempts=self.attempts, backoff=self.backoff)
        try:
            data = r.json()
        except ValueError:
            data = {}
        if r.status_code == 200 and isinstance(data, dict) and "result" in data:
            return data["result"]
        error = data.get("error") if isinstance(data, dict) else None
        error = error if isinstance(error, dict) else {}
        message = f"{name}: HTTP {r.status_code} {error.get('code', '')}: {str(error.get('message', ''))[:200]}"
        if r.status_code == 404:
            raise NotFound(message, 404)
        if r.status_code == 409:
            raise Conflict(message, 409)
        raise ApiError(message, r.status_code)
