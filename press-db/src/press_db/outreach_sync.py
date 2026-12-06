"""Journalist outreach (VOL-58 U7): `outreach sync`, the reading side of the outreach mailbox.

`outreach mail` (cli) runs this sync and then `outreach send` in one process; the send only after a
sync that ended ok (VOL-58 review M10).

One run: (0) finish the reply handoffs an earlier run left pending (D23); (1) read inbound mail
(anything not sent, draft, trash or spam, so archived replies count: D10) and sent mail newer than
the last ok run's start minus `sync_overlap_days` (first run: 30 days), skipping Gmail ids press.db
already has, oldest first; (2) apply the agent's `opt-out` label; (2b) tell the tasks of
conversations a merge closed; (3) the timing rules (follow-up request, closing, expiry of
never-approved first drafts).

Inbound mail is matched by Gmail thread id (the thread's current one or the thread of any of its
recorded messages, so mail in an earlier Gmail thread of the conversation still matches); a
delivery report by the original Message-ID in its text; an unmatched message from a known
journalist's address goes to that journalist's newest thread (agent decision D8). Mail matching a
conversation a merge closed goes to the conversation it was merged into (`merged_into`, V4); a
merged or erased (`deleted`) row is never reopened. An erasure (people.delete, VOL-58 D21) clears
the Gmail ids, addresses and task key of the person's rows and deletes their contacts in one
transaction, so later mail matches none of them, and it refuses while an outreach run is
`running` (D22), so no sync is in flight when it commits. Mail that arrives later from an address
the erasure suppressed (reason `deleted: …`, and no other journalist has it) goes to the Gmail
trash unread, that message only (CodeRabbit); an opt-out's suppression does not. A reply or
journalist-started message makes its Gmail thread the answer target, so the answer goes where the
journalist wrote (V4).
Classification order: bounce (a delivery report whose Action is failed; other reports are
auto), auto-reply, opt-out (words in the reply's own text, quotes excluded), reply. Mail from
unknown senders stays in Gmail unrecorded. DMARC aggregate reports come to this mailbox on purpose
(user decision 2026-12-06): they are skipped before any matching, so they are never a reply,
opt-out or bounce of a conversation, and they stay in Gmail. A report is known by its RFC 7489
subject, or by a sender local part with "dmarc" plus a zip, gzip or XML attachment (V8): the
sender alone (dmarconi@…) is a person.

A message row is written last, after its Task Buddy effects: a run that stops on the way leaves
the message unknown, and the next run (whose window has not moved, since the run did not end ok)
repeats the effects. A reply is the exception (D23): one transaction writes its row with
`handoff_pending = 1`, the reopen and the new answer target; then the Task Buddy handoff (approval
off, the reply comment with a `Gmail message: <id>` line, the agent assigned); then the flag is
cleared. A run that stops in between (Task Buddy down, the process killed) leaves the row pending,
never deletes it; the next sync resumes it before reading mail, and `outreach send` sends nothing on
the conversation meanwhile. Every effect is idempotent: comments are checked before they are posted, and
the database changes (suppression, bounce check, close, reopen) can repeat. Opt-outs and bounces
close the thread first, so `outreach send` refuses it even when Task Buddy is down.
"""

from __future__ import annotations

import re
from datetime import UTC, datetime, timedelta

from . import contacts, outreach
from .apis import ApiError, NotFound
from .db import now as db_now
from .outreach_mail import _COUNTED, OPEN_STATUSES, _is_owner, _Run, _Stop, _ts
from .taskbuddy import draft_slot, no_mentions

JOB = "outreach_sync"
FIRST_WINDOW_DAYS = 30
COMMENT_LIMIT = 4000
FOLLOW_UP_HEADING = "Follow-up request ("
REPLY_HEADING = "Reply from the journalist ("
# The line of a reply comment that names its Gmail message: a resumed handoff finds its own comment.
GMAIL_LINE = "Gmail message: "
# A resumed handoff whose reply Gmail no longer has: the comment says so and the owner gets the task.
GONE_TEXT = "The reply is no longer in Gmail; see press.db message "

# Reply attributions and quoted header blocks: the journalist's own text ends at the first one.
_ATTRIBUTION = re.compile(r"\b(wrote|kirjoitti)\b.*:\s*$", re.I)
_SEPARATOR = re.compile(r"^\s*(-{2,}\s*(original message|alkuperäinen viesti|forwarded message|välitetty viesti)"
                        r"\s*-{2,}|_{10,})\s*$", re.I)
_HEADER_BLOCK = re.compile(r"^\s*\*?(from|lähettäjä)\s*:", re.I)
_MESSAGE_ID = re.compile(r"<[^<>\s]+@[^<>\s]+>")
_AUTO_PRECEDENCE = ("auto_reply", "bulk", "junk")


def sync(conn, settings, ledger, tb, gmail, now: datetime | None = None) -> None:
    """One `outreach sync` run. now (UTC) is for tests."""
    run = _Sync(conn, settings, ledger, tb, gmail, now or datetime.now(UTC))
    try:
        run.resume_handoffs()
        run.read_mail()
        run.apply_opt_out_labels()
        run.notify_merged()
        run.timing()
    except _Stop:
        # A stopped run fails even after some successes: the next window starts from the last ok
        # run, so mail this run did not finish is read again.
        ledger.outcome("sync", False)


def own_text(text: str) -> str:
    """The reply's own text: lines quoted with `>` dropped, everything from the first reply
    attribution (`On … wrote:`, `… kirjoitti:`), separator or `From:`/`Lähettäjä:` header block
    on removed."""
    out: list[str] = []
    for line in text.replace("\r\n", "\n").split("\n"):
        if _SEPARATOR.match(line) or _HEADER_BLOCK.match(line):
            break
        if _ATTRIBUTION.search(line):
            if out and re.match(r"\s*on\s", out[-1], re.I):
                out.pop()   # Gmail wraps a long "On <date>, <name>\n<address> wrote:" over two lines
            break
        if not line.lstrip().startswith(">"):
            out.append(line)
    return "\n".join(out).strip()


def opt_out_word(text: str, words) -> str | None:
    """The first opt-out word or phrase in text, matched case-insensitively as whole words (so
    "poista" is not found in "poistaa"); None."""
    for word in words:
        pattern = r"\s+".join(re.escape(w) for w in str(word).split())
        if re.search(rf"(?<!\w){pattern}(?!\w)", text, re.I):
            return str(word)
    return None


_DMARC_SUBJECT = re.compile(r"^\s*report\s+domain:", re.IGNORECASE)
_REPORT_FILES = ("application/zip", "application/gzip", "application/x-gzip", "application/xml", "text/xml")


def _is_dmarc_report(msg) -> bool:
    """A DMARC aggregate report: the RFC 7489 7.2.1.1 subject "Report Domain: <d> Submitter: <s>
    Report-ID: <id>", or a sender whose local part has "dmarc" and a zip, gzip or XML attachment
    (V8: the sender alone is not enough, dmarconi@… is a person)."""
    if _DMARC_SUBJECT.match(msg.subject or ""):
        return True
    return "dmarc" in msg.from_addr.partition("@")[0] and any(t in _REPORT_FILES for t in msg.attachment_types)


def _is_report(msg) -> bool:
    local = msg.from_addr.partition("@")[0]
    content_type = (msg.header("Content-Type") or "").lower()
    return local in ("mailer-daemon", "postmaster") or (
        content_type.startswith("multipart/report") and "delivery-status" in content_type)


def _failed(msg) -> bool:
    """A delivery report says the mail failed (review M18): a per-recipient `Action: failed`.
    delayed, delivered, relayed and expanded do not. A report without a machine-readable status
    (an old-style plain-text bounce) fails unless its subject says it is a delay notice."""
    if msg.dsn_actions:
        return "failed" in msg.dsn_actions
    return "delay" not in msg.subject.lower()


def _is_auto(msg) -> bool:
    auto = (msg.header("Auto-Submitted") or "").strip().lower()
    precedence = (msg.header("Precedence") or "").strip().lower()
    return (bool(auto) and auto != "no") or msg.header("X-Autoreply") is not None \
        or msg.header("X-Autorespond") is not None or precedence in _AUTO_PRECEDENCE


def _is_agent(assignee: dict | None, agent: str) -> bool:
    """The task's assignee is the drafting agent (`agent` is its slug, also as `@slug`/`agent:slug`)."""
    slug = agent.strip().lstrip("@").rpartition(":")[2].lower()
    a = assignee or {}
    return a.get("type") == "agent" and str(a.get("handle") or "").lower() == slug


def _parse(at: str) -> datetime:
    return datetime.fromisoformat(at)


class _Sync(_Run):
    cmd = "sync"

    def __init__(self, conn, settings, ledger, tb, gmail, now: datetime):
        super().__init__(conn, settings, ledger, tb, gmail, now)
        self.agent = settings.get("outreach.agent", "press-outreach")
        self.sender = gmail.sender.lower()
        self.words = settings.get("outreach.opt_out_words", [])

    # -- (1) mail ---------------------------------------------------------------------------
    def window_start(self) -> datetime:
        r = self.conn.execute("SELECT started_at FROM runs WHERE job = ? AND status = 'ok' AND id != ? "
                              "ORDER BY id DESC LIMIT 1", (JOB, self.ledger.run_id)).fetchone()
        if not r:
            return self.now - timedelta(days=FIRST_WINDOW_DAYS)
        return _parse(r[0]) - timedelta(days=int(self.settings.get("outreach.sync_overlap_days", 2)))

    def read_mail(self) -> None:
        after = f"after:{int(self.window_start().timestamp())}"
        try:
            # D10: inbound mail by what it is not, so a reply Seppo archived (INBOX label gone) is read.
            inbound = self.gmail.list_ids(f"{after} -in:sent -in:drafts -in:trash -in:spam")
            sent = self.gmail.list_ids(f"in:sent {after}")
        except ApiError as exc:
            raise self._down("gmail", exc) from None
        self.ledger.outcome("gmail", True)
        lists: dict[str, set[str]] = {}
        for name, ids in (("inbound", inbound), ("sent", sent)):
            for i in ids:
                lists.setdefault(i, set()).add(name)
        messages = []
        for gmail_id, where in lists.items():
            if self.conn.execute("SELECT 1 FROM outreach_messages WHERE gmail_message_id = ?", (gmail_id,)).fetchone():
                continue
            try:
                messages.append((self.gmail.get(gmail_id), where))
            except NotFound:
                continue   # deleted between the list and the read
            except ApiError as exc:
                raise self._down("gmail", exc) from None
        for msg, where in sorted(messages, key=lambda m: (m[0].date, m[0].id)):
            if msg.from_addr == self.sender:
                # Our own mail is read from the sent list only.
                if "sent" in where:
                    self._sent(msg)
            elif "inbound" in where:
                self._inbound(msg)

    def _inbound(self, msg) -> None:
        if _is_dmarc_report(msg):
            return self.ledger.count("ignored: dmarc report")
        if self._erased_sender(msg.from_addr):
            # CodeRabbit (people.py:302): mail from an erased person after the clean-up swept the
            # address matches nothing; it goes to the trash unread. Not recorded, and the inbound
            # list leaves the trash out, so it is not read again. Only this message: its Gmail
            # thread can hold another journalist's mail (a reply-all; CodeRabbit round 3).
            try:
                self.gmail.trash_message(msg.id)
            except NotFound:
                pass
            except ApiError as exc:
                raise self._down("gmail", exc) from None
            return self.ledger.count("trashed: mail from an erased address")
        thread = self._gmail_thread(msg.thread_id)
        if _is_report(msg):
            thread = self._bounced_thread(msg) or thread
            if not thread:
                return self.ledger.count("ignored: unmatched delivery report")
            if not _failed(msg):
                return self._auto(thread, msg)   # a delay or success notice is not a failure
            return self._bounce(thread, msg)
        auto = _is_auto(msg)
        started = False
        if thread is None:
            thread = None if auto else self._journalist_thread(msg.from_addr)
            if thread is None:
                return self.ledger.count("ignored: unknown sender" if not auto else "ignored: unmatched auto-reply")
            started = True
        own = own_text(msg.text)
        if auto:
            return self._auto(thread, msg)
        if opt_out_word(own, self.words):
            return self._opt_out(thread, msg)
        self._reply(thread, msg, "manual" if started else "reply", own)

    def _auto(self, thread, msg) -> None:
        self._record(thread["id"], "in", "auto", msg, "received")
        self.ledger.count("inbound: auto")

    def _bounce(self, thread, msg) -> None:
        """A failed delivery report. The conversation's pinned address (recipient_email) is marked
        invalid only when the report names it as the failed recipient. A report that names no
        failed recipient (an old plain-text bounce) invalidates nothing: it is recorded as a bounce,
        the conversation stays open and the task gets a note for Seppo. Task comments never carry
        the address (CodeRabbit)."""
        day = outreach.helsinki_date(msg.date)
        email = (thread["recipient_email"] or "").strip().lower()
        if not msg.dsn_failed:
            self._note(thread, f"Bounce with unknown recipient ({day}): a delivery report came back that does not "
                               "say which address failed. No address is marked invalid and the conversation stays "
                               "open; check the report in Gmail.", prefix=f"Bounce with unknown recipient ({day})")
            self._record(thread["id"], "in", "bounce", msg, "received")
            return self.ledger.count("inbound: bounce, recipient unknown")
        if not email or email not in msg.dsn_failed:
            # CodeRabbit: the report names who failed. Mail to someone else in the thread (Seppo's
            # own Gmail message to a colleague) bounced: the conversation's address is fine.
            return self._auto(thread, msg)
        contacts.record_check(self.conn, email, "invalid", "bounced", f"outreach bounce {day}", "gmail")
        self._close(thread["id"], "bounce")
        self._end_task(thread, f"Bounced ({day}): the mail could not be delivered. The conversation's address is "
                               "marked invalid and the conversation is closed.")
        self._record(thread["id"], "in", "bounce", msg, "received")
        self.ledger.count("inbound: bounce")

    def _opt_out(self, thread, msg) -> None:
        day = outreach.helsinki_date(msg.date)
        emails = self._suppress([thread["recipient_email"], msg.from_addr], f"opt-out reply {day}")
        self._close(thread["id"], "opt_out")
        self._end_task(thread, f"Opt-out ({day}): the journalist asked not to get more messages. "
                               f"Suppressed: {', '.join(emails)}. Nothing is sent; the conversation is closed.")
        self._record(thread["id"], "in", "opt_out", msg, "received")
        self.ledger.count("inbound: opt_out")

    def _reply(self, thread, msg, kind: str, own: str) -> None:
        """A reply, or a journalist-started message (manual, D8): approval off, the own text to the
        task, the agent assigned; the conversation reopens.

        D21: a suppressed address (an opt-out, an erasure) gets no handoff: checked right before it.
        D23: one transaction writes the message row with `handoff_pending = 1` (when there is a task),
        the reopen and the new answer target, so a run that stops later has lost none of them; the
        handoff follows and clears the flag. A stopped handoff leaves the row pending for the next
        sync (`resume_handoffs`); a replay of the mail finds the Gmail id known and changes nothing."""
        key = thread["tb_task_key"]
        if self.conn.execute("SELECT 1 FROM suppression_list WHERE email IN (?, ?)",
                             ((thread["recipient_email"] or "").strip().lower(), msg.from_addr)).fetchone():
            return self.ledger.count("ignored: suppressed address")
        self.conn.execute("BEGIN IMMEDIATE")
        try:
            row_id = self._record(thread["id"], "in", kind, msg, "received", handoff_pending=bool(key))
            self._reopen(thread["id"])
            # Answers go where the journalist wrote: the thread they started (D8), or the earlier
            # Gmail thread of the conversation they replied in (V4).
            self.conn.execute("UPDATE outreach_threads SET gmail_thread_id = ? WHERE id = ?",
                              (msg.thread_id, thread["id"]))
        except BaseException:
            self.conn.execute("ROLLBACK")
            raise
        self.conn.execute("COMMIT")
        if key:
            self._handoff(row_id, key, msg.id, msg.date, own)
        self.ledger.count(f"inbound: {kind}")

    # -- (0) pending handoffs (D23) -------------------------------------------------------------
    def resume_handoffs(self) -> None:
        """Rows an earlier sync left `handoff_pending` (it stopped after writing the reply): finish
        their handoff before any new mail is read. The reply text is read from Gmail again."""
        for m in self.conn.execute(
                "SELECT m.id, m.gmail_message_id, m.at, t.tb_task_key, t.recipient_email FROM outreach_messages m "
                "JOIN outreach_threads t ON t.id = m.thread_id WHERE m.handoff_pending = 1 ORDER BY m.id").fetchall():
            if not m["tb_task_key"] or self.conn.execute(
                    "SELECT 1 FROM suppression_list WHERE email = ?",
                    ((m["recipient_email"] or "").strip().lower(),)).fetchone():
                # No task to hand over to, or the address was suppressed since (D21): nothing goes out.
                self._handoff_done(m["id"])
                self.ledger.count("handoff dropped: no task or suppressed")
                continue
            gone = self._handoff(m["id"], m["tb_task_key"], m["gmail_message_id"], m["at"], None)
            self.ledger.count("handoff resumed: reply gone from Gmail" if gone else "handoff resumed")

    def _handoff(self, row_id: int, key: str, gmail_id: str, at: str, own: str | None) -> bool:
        """The Task Buddy side of a reply, then the flag cleared. When the task already has the reply
        comment (its `Gmail message: <id>` line), the stopped run got that far: nothing is taken off
        again (a newer approval stays) and nothing is posted twice; only an assignment the stopped
        run did not reach is made, and only while nothing newer happened since the comment (no draft
        written after it, the agent not on the task, no approval); for a reply gone from Gmail, until
        the owner has the task, whoever has it now, unless an approval or a newer draft came after
        the comment (the agent holding the task alone does not count; the owner holding it counts only
        with status `todo`, else only the status is set). Otherwise: approval off first (a
        run that stops later must not leave an approved draft to send), the comment (own text, or
        the text read from Gmail again when resuming), the agent assigned. When resuming finds the
        reply gone from Gmail (CodeRabbit round 3), the comment says so and names the press.db row,
        and the owner (OUTREACH_OWNER) gets the task instead of the agent: the reply cannot be
        drafted from. A Task Buddy failure leaves the flag set (_Stop). True when the reply was gone."""
        gone = False
        try:
            found = self._tb(self.tb.get_task, key)
            comment = next((c for c in found.get("comments") or []
                            if f"{GMAIL_LINE}{gmail_id}" in (c.get("body_md") or "").splitlines()), None)
            if comment is not None:
                gone = GONE_TEXT in (comment.get("body_md") or "")
                if gone:
                    # CodeRabbit round 4: a reply gone from Gmail is handed over only when the owner
                    # has the task; the agent holding it (from before the reply) does not count.
                    # Round 5: but an approval or a draft newer than the comment does, as on the
                    # normal path, so the owner never gets a task that still reads `approved`.
                    # Round 6: handed over means the owner has it AND it is `todo`; a task the owner
                    # already has (still `waiting` from the send) only gets its status.
                    task = found["task"]
                    owner = _is_owner(task.get("assignee"), self.owner)
                    if not (owner and task.get("status") == "todo") \
                            and not self._handed_since(found, comment, agent_counts=False):
                        self._tb(self.tb.update_task, key, status="todo",
                                 **({} if owner else {"assignee": self.owner}))
                elif not self._handed_since(found, comment):
                    self._tb(self.tb.update_task, key, status="todo", assignee=self.agent)
            else:
                self._tb(self.tb.update_task, key, remove_labels=["approved", "declined"])
                text, gone = self._reply_text(row_id, gmail_id, at, own)
                self._tb(self.tb.comment, key, text)
                self._tb(self.tb.update_task, key, status="todo", assignee=self.owner if gone else self.agent)
        except NotFound:
            self.ledger.count("task missing")
        self._handoff_done(row_id)
        return gone

    def _handed_since(self, found: dict, comment: dict, agent_counts: bool = True) -> bool:
        """After the reply comment something newer happened: the agent has the task (only when
        agent_counts; for a reply gone from Gmail the agent may hold it from before the reply),
        Seppo approved, or a draft was written after the comment (the agent handed back). A time
        that cannot be read counts as newer, so the task is left alone."""
        task = found["task"]
        if (agent_counts and _is_agent(task.get("assignee"), self.agent)) or "approved" in (task.get("labels") or []):
            return True
        try:
            posted = _parse(comment["created_at"])
            return any(draft_slot(d.get("path") or "", task["key"]) and _parse(d["updated_at"]) > posted
                       for d in found.get("documents") or [])
        except (KeyError, TypeError, ValueError):
            return True

    def _reply_text(self, row_id: int, gmail_id: str, at: str, own: str | None) -> tuple[str, bool]:
        """The reply comment and whether the reply was gone from Gmail (resuming only)."""
        head = f"{REPLY_HEADING}{outreach.helsinki_date(at)})\n{GMAIL_LINE}{gmail_id}\n\n"
        if own is None:
            try:
                own = own_text(self.gmail.get(gmail_id).text)
            except NotFound:
                return f"{head}{GONE_TEXT}{row_id} (outreach_messages).", True
            except ApiError as exc:
                raise self._down("gmail", exc) from None
        # The journalist's text never notifies anyone in Task Buddy (review M21).
        return head + (no_mentions(own[:COMMENT_LIMIT]) or "(no text)"), False

    def _handoff_done(self, row_id: int) -> None:
        self.conn.execute("UPDATE outreach_messages SET handoff_pending = 0 WHERE id = ?", (row_id,))

    def _sent(self, msg) -> None:
        """Seppo answered in Gmail: a sent message in a conversation's Gmail thread press.db does not
        know. Our own sends are known by their Message-ID (recovery of `outreach send` owns them)."""
        if msg.rfc_message_id and self.conn.execute(
                "SELECT 1 FROM outreach_messages WHERE direction = 'out' AND rfc_message_id = ?",
                (msg.rfc_message_id,)).fetchone():
            return
        thread = self._gmail_thread(msg.thread_id)
        if thread is None:
            return self.ledger.count("ignored: sent mail outside conversations")
        if thread["close_reason"] == "opt_out":
            # CodeRabbit round 4: an opt-out is sticky. Seppo's own message is recorded (it counts
            # toward the daily cap), but the conversation stays closed as an opt-out (the monthly
            # tally counts it) and the task is not set waiting on a reply the journalist never sent.
            self._record(thread["id"], "out", "manual", msg, "sent")
            return self.ledger.count("sent: manual after an opt-out")
        key = thread["tb_task_key"]
        if key:
            text = f"Seppo answered in Gmail ({outreach.helsinki_date(msg.date)})\n\nGmail message at {msg.date}."
            try:
                if not self._has_comment(key, text):
                    self._tb(self.tb.comment, key, text)
                self._tb(self.tb.update_task, key, remove_labels=["approved"], status="waiting",
                         waiting_on="journalist reply")
            except NotFound:
                self.ledger.count("task missing")
        self._reopen(thread["id"])
        self._record(thread["id"], "out", "manual", msg, "sent")
        self.ledger.count("sent: manual")

    # -- (2) the agent's opt-out label --------------------------------------------------------
    def apply_opt_out_labels(self) -> None:
        """Every open task with the agent's `opt-out` label: suppress, close, then end the task. A
        closed conversation is not skipped (review M16): the task is still open, so a run that
        closed it and then failed in Task Buddy left the task trail unfinished, and this finishes it.
        Suppression and close repeat harmlessly; the comment is checked by its prefix."""
        for task in self._tb(self.tb.list_tasks, labels=["outreach", "opt-out"], status=OPEN_STATUSES):
            thread = self._thread(task["key"])
            if thread is None:
                continue
            emails = self._suppress([thread["recipient_email"]], f"opt-out reply {self.today}")
            self._close(thread["id"], "opt_out")
            self._end_task(thread, f"Opt-out ({self.today}): the agent read the reply as an opt-out. "
                                   f"Suppressed: {', '.join(emails) or 'no address'}. Nothing is sent; the "
                                   "conversation is closed.", prefix="Opt-out (")
            self.ledger.count("opt-out label: closed")

    # -- (2b) conversations closed by a merge ---------------------------------------------------
    def notify_merged(self) -> None:
        """A merge closed this conversation (people.merge, `merge_notice` pending): one comment that
        names the conversation that goes on, then `approved` off and done. Resumable: the notice
        stays pending until Task Buddy took both. A conversation an erasure anonymised is left: its
        task goes with the erasure clean-up (D21)."""
        for thread in self.conn.execute(
                "SELECT * FROM outreach_threads WHERE merge_notice = 'pending' AND journalist_id IS NOT NULL "
                "ORDER BY id").fetchall():
            if not thread["tb_task_key"] and thread["marker"]:
                # A task whose create answer was lost is found by the stored marker.
                found = self._tb(self.tb.find_by_marker, thread["marker"])
                if found:
                    self.conn.execute("UPDATE outreach_threads SET tb_task_key = ? WHERE id = ?",
                                      (found["task"]["key"], thread["id"]))
                    thread = self.conn.execute("SELECT * FROM outreach_threads WHERE id = ?",
                                               (thread["id"],)).fetchone()
            if thread["tb_task_key"]:
                kept = self._live(thread)
                kept = kept if kept["id"] != thread["id"] else None
                into = (kept["tb_task_key"] or f"the conversation of batch {outreach.original_batch(kept['batch_key'])}") \
                    if kept else "another conversation"
                self._end_task(thread, f"Merged ({self.today}): this journalist was merged with a duplicate "
                                       f"row. This conversation is closed; it was merged into {into}.",
                               prefix="Merged (")
            self.conn.execute("UPDATE outreach_threads SET merge_notice = 'posted' WHERE id = ?", (thread["id"],))
            self.ledger.count("merged: task closed")

    # -- (3) timing (D9) ------------------------------------------------------------------------
    def timing(self) -> None:
        follow_days = timedelta(days=int(self.settings.get("outreach.follow_up_after_days", 7)))
        close_days = timedelta(days=int(self.settings.get("outreach.close_after_days", 14)))
        for thread in self.conn.execute(
                "SELECT * FROM outreach_threads WHERE closed_at IS NULL AND tb_task_key IS NOT NULL "
                "AND journalist_id IS NOT NULL ORDER BY id").fetchall():
            rows = self.conn.execute("SELECT * FROM outreach_messages WHERE thread_id = ?", (thread["id"],)).fetchall()
            if any(r["state"] == "sending" for r in rows):
                continue   # a send in doubt: `outreach send` resolves it first
            out = [r for r in rows if r["direction"] == "out" and r["state"] in _COUNTED]
            firsts = [_parse(r["at"]) for r in out if r["kind"] == "first"]
            # A journalist's message first: a thread the journalist started (no first message from
            # us, D8) closes 14 days after its newest message, not by the D11 expiry (review M3).
            if any(r["direction"] == "in" and r["kind"] in ("reply", "manual") for r in rows):
                newest = max(_parse(r["at"]) for r in rows if r["kind"] not in ("auto", "bounce"))
                if self.now - newest >= close_days:
                    self._close_timed(thread, "replied_closed", "no message for "
                                      f"{close_days.days} days after the journalist's reply")
                continue
            if not firsts:
                if self.now - _parse(thread["opened_at"]) >= close_days:
                    self._expire(thread, close_days.days)
                continue
            # Seppo's own Gmail message (manual) counts as the follow-up.
            follow = [_parse(r["at"]) for r in out if r["kind"] in ("follow_up", "manual")]
            due = min(firsts) + follow_days + close_days
            if follow:
                due = max(due, max(follow) + close_days)
            if self.now >= due:
                self._close_timed(thread, "no_reply", "no reply to the first message or the follow-up")
            elif not follow and self.now >= min(firsts) + follow_days:
                self._request_follow_up(thread, min(firsts))

    def _request_follow_up(self, thread, first_at: datetime) -> None:
        """One follow-up request per conversation, resumable (review M4): the stored state
        `follow_up_request` goes `requested:<N>` (N the newest draft slot then) before Task Buddy is
        changed and `handed` after the assignment. A `requested:<N>` row is finished by the next
        run: when the task already has a draft newer than N, the agent got the request and drafted
        (and may have handed back, even had it approved), so it only becomes `handed` (V11);
        otherwise the comment only when the task has none yet, then the assignment unless the agent
        already has the task."""
        state = thread["follow_up_request"] or ""
        if state == "handed":
            return
        key = thread["tb_task_key"]
        try:
            task = self._tb(self.tb.get_task, key)
        except NotFound:
            return self.ledger.count("task missing")
        newest = max([n for d in task.get("documents") or [] if (n := draft_slot(d.get("path") or "", key))]
                     or [0])
        if state.startswith("requested"):
            asked_at = state.partition(":")[2]
            if asked_at.isdigit() and newest > int(asked_at):
                self.conn.execute("UPDATE outreach_threads SET follow_up_request = 'handed' WHERE id = ?",
                                  (thread["id"],))
                return self.ledger.count("follow-up already drafted")
            resumed = True
        else:
            resumed = False
            self.conn.execute("UPDATE outreach_threads SET follow_up_request = ? WHERE id = ?",
                              (f"requested:{newest}", thread["id"]))
        try:
            if not any((c.get("body_md") or "").startswith(FOLLOW_UP_HEADING) for c in task.get("comments") or []):
                self._tb(self.tb.comment, key, f"{FOLLOW_UP_HEADING}{self.today})\n\nNo reply since the first message "
                                               f"of {outreach.helsinki_date(_ts(first_at))}. Draft one follow-up.")
            # A resumed request whose task the agent already has was assigned by the stopped run:
            # assigning again would start the agent a second time.
            if not (resumed and _is_agent(task["task"].get("assignee"), self.agent)):
                self._tb(self.tb.update_task, key, status="todo", assignee=self.agent, remove_labels=["declined"])
        except NotFound:
            return self.ledger.count("task missing")
        self.conn.execute("UPDATE outreach_threads SET follow_up_request = 'handed' WHERE id = ?", (thread["id"],))
        self.ledger.count("follow-up requested")

    def _expire(self, thread, days: int) -> None:
        """D11: no first message went out within `days` of opening. An approved draft (deferred by a
        send limit) waits; otherwise the conversation closes `expired`."""
        try:
            task = self._tb(self.tb.get_task, thread["tb_task_key"])["task"]
        except NotFound:
            task = {}
        if "approved" in (task.get("labels") or []):
            return
        self._close_timed(thread, "expired", f"no first message was approved within {days} days")

    def _close_timed(self, thread, reason: str, why: str) -> None:
        self._end_task(thread, f"Closed ({self.today}): {why}.")
        self._close(thread["id"], reason)
        self.ledger.count(f"closed: {reason}")

    # -- helpers --------------------------------------------------------------------------------
    def _end_task(self, thread, text: str, prefix: str | None = None) -> None:
        """The task of a closing conversation: one comment (none when one starting with prefix, by
        default the whole text, is there), then `approved` off and done. Only while the conversation
        still owns the task, read right before (CodeRabbit)."""
        key = thread["tb_task_key"]
        if not self._owns(thread["id"], key):
            return
        try:
            if not self._has_comment(key, prefix or text):
                self._tb(self.tb.comment, key, text)
            self._tb(self.tb.update_task, key, remove_labels=["approved"], status="done")
        except NotFound:
            self.ledger.count("task missing")

    def _note(self, thread, text: str, prefix: str) -> None:
        """One comment on the conversation's task (none when one starting with prefix is there),
        nothing else changed; only while the conversation still owns the task."""
        key = thread["tb_task_key"]
        if not self._owns(thread["id"], key):
            return
        try:
            if not self._has_comment(key, prefix):
                self._tb(self.tb.comment, key, text)
        except NotFound:
            self.ledger.count("task missing")

    def _owns(self, thread_id: int, key: str | None) -> bool:
        return bool(key) and self.conn.execute("SELECT 1 FROM outreach_threads WHERE id = ? AND tb_task_key = ?",
                                               (thread_id, key)).fetchone() is not None

    def _erased_sender(self, email: str) -> bool:
        """The address was suppressed by an erasure (reason `deleted: …`; an opt-out's is not) and no
        journalist has it now (a shared desk address stays: its mail belongs to other people too)."""
        return bool(email) and self.conn.execute(
            "SELECT 1 FROM suppression_list WHERE email = ? AND reason LIKE 'deleted:%' "
            "AND NOT EXISTS (SELECT 1 FROM contacts WHERE type = 'email' AND value = ? AND journalist_id IS NOT NULL) "
            "AND NOT EXISTS (SELECT 1 FROM email_check_owners WHERE email = ?) "
            "AND NOT EXISTS (SELECT 1 FROM outreach_threads WHERE recipient_email = ? AND journalist_id IS NOT NULL)",
            (email, email, email, email)).fetchone() is not None

    def _suppress(self, emails, reason: str) -> list[str]:
        done = []
        for email in dict.fromkeys((e or "").strip().lower() for e in emails):
            if email:
                self.conn.execute("INSERT OR IGNORE INTO suppression_list (email, reason, added_at) VALUES (?, ?, ?)",
                                  (email, reason, db_now()))
                done.append(email)
        return done

    def _reopen(self, thread_id: int) -> None:
        """A closed conversation opens again, except one a merge (`merged`) or an erasure (`deleted`)
        closed: those never come back (V4, D21). An erasure leaves no Gmail id, address or task key
        on its rows, so no mail matches them."""
        self.conn.execute("UPDATE outreach_threads SET closed_at = NULL, close_reason = NULL WHERE id = ? "
                          "AND COALESCE(close_reason, '') NOT IN ('merged', 'deleted')", (thread_id,))

    def _record(self, thread_id: int, direction: str, kind: str, msg, state: str,
                handoff_pending: bool = False) -> int:
        """One message row; its id."""
        return self.conn.execute(
            "INSERT INTO outreach_messages (thread_id, direction, kind, rfc_message_id, gmail_message_id, "
            "gmail_thread_id, state, at, handoff_pending) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            (thread_id, direction, kind, msg.rfc_message_id, msg.id, msg.thread_id, state, msg.date,
             int(handoff_pending))).lastrowid

    def _gmail_thread(self, gmail_thread_id: str):
        """The conversation of a Gmail thread: its current reply target (outreach_threads) or the
        thread of any message recorded in it. A journalist-started thread (D8) moves the reply
        target, and mail that still arrives in the earlier thread must match too."""
        if not gmail_thread_id:
            return None
        return self._live(self.conn.execute(
            "SELECT * FROM outreach_threads WHERE gmail_thread_id = ? OR id IN "
            "(SELECT thread_id FROM outreach_messages WHERE gmail_thread_id = ?) ORDER BY id DESC LIMIT 1",
            (gmail_thread_id, gmail_thread_id)).fetchone())

    def _live(self, thread):
        """The conversation that carries on for thread: a row a merge closed hands over to the one it
        was merged into (`merged_into`, followed through later merges), V4. Mail never reopens the
        merged row, and the kept conversation's task gets the reply."""
        seen = set()
        while thread is not None and thread["close_reason"] == "merged" and thread["merged_into"] \
                and thread["id"] not in seen:
            seen.add(thread["id"])
            into = self.conn.execute("SELECT * FROM outreach_threads WHERE id = ?", (thread["merged_into"],)).fetchone()
            if into is None:
                break
            thread = into
        return thread

    def _bounced_thread(self, msg):
        """The thread of our message whose Message-ID the delivery report quotes."""
        refs = " ".join([msg.text, msg.header("In-Reply-To") or "", msg.header("References") or "",
                         *msg.attached_message_ids])
        for rfc in dict.fromkeys(_MESSAGE_ID.findall(refs)):
            t = self.conn.execute("SELECT t.* FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
                                  "WHERE m.direction = 'out' AND m.rfc_message_id = ?", (rfc,)).fetchone()
            if t:
                return t
        return None

    def _journalist_thread(self, email: str):
        """D8: the newest conversation (with a task) of the journalist this address belongs to."""
        return self._live(self.conn.execute(
            "SELECT * FROM outreach_threads WHERE tb_task_key IS NOT NULL AND journalist_id IN ("
            "SELECT journalist_id FROM contacts WHERE type = 'email' AND value = ? AND journalist_id IS NOT NULL "
            "UNION SELECT journalist_id FROM outreach_threads WHERE recipient_email = ? AND journalist_id IS NOT NULL) "
            "ORDER BY opened_at DESC, id DESC LIMIT 1", (email, email)).fetchone())
