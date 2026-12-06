"""Journalist outreach (VOL-58): `outreach send`, the outreach mailbox side.

`send` mails the newest draft of every approved conversation task (label `approved`, added only by
Seppo, task assigned to him). The approval is bound to the draft read (verification V1, agent
decision D18): the newest slot and that document's revision are read once, and right before the
claim the task is read again (VOL-58 review M13), and once more after the claim, right before Gmail
(a removed label or another assignee then deletes the unsent claim). A removed label or another
assignee skips the send without a comment; a newer slot or a new revision of the slot sends nothing, takes `approved` off
and comments `Approval removed (draft-N): …`, so a changed draft needs a new approval. A send is
never repeated blindly: an `outreach_messages` row in state `sending` is the claim on the draft slot
(unique per thread and slot), inserted before Gmail is called and only while the conversation is
open, has a journalist, its recipient is not suppressed and no reply handoff is pending (D23), all
in the claim statement (an erasure before the run anonymised the rows and suppressed the addresses:
VOL-58 D21; it refuses while a run is `running`: D22); its Message-ID is generated first and stored
in it, and its time is the real time of the claim (Greptile #2, CodeRabbit). A send
whose answer was lost stays `sending`, and the next run looks it up in Gmail by that Message-ID:
found → `sent`, not found → `uncertain` (Seppo checks Gmail; it counts toward the limits). Late
writes change only rows still `sending`. Recovery and the finishing step comment on the task, but
move it (approval off, waiting) only when nothing newer happened since (`_superseded`, one check for
both: the claimed slot is still the newest draft slot, the label still on, no newer message and the
conversation still open; review M15, V3, PLT-V-004). Task Buddy updates come after the row is `sent`; a run that could not finish them
leaves `approved` on the task, and the next run finishes them without sending again. A run that
stops (Gmail or Task Buddy down, a send in doubt) fails the job (ledger kind `send`, review M17).

Order of one run: (1) recover `sending` rows of earlier runs, (2) finish Task Buddy updates of
claimed newest drafts whose task still has `approved`, (3) close the conversations of `declined`
tasks (only the task when a first message went out: D9), (4) send approved drafts, oldest task
first. `outreach mail` runs `outreach sync` (outreach_sync.py) first in the same process and sends
only after a sync that ended ok (review M10).
"""

from __future__ import annotations

import re
import secrets
import sqlite3
from datetime import UTC, date, datetime, timedelta

from . import outreach
from .apis import ApiError, NotFound, Uncertain
from .mail import compose

OPEN_STATUSES = ["backlog", "todo", "in_progress", "waiting", "in_review"]
# Out rows that count toward the limits and block a second send of the same slot.
_COUNTED = ("sent", "uncertain")
_HELD = ("sending", "sent", "uncertain")
# Outbound kinds that count toward the daily cap: Seppo's own Gmail messages (`manual`) included
# (review M22).
_SENDS = ("first", "follow_up", "answer", "manual")


class _Stop(Exception):
    """A service is down: end the run; the next run continues."""


class _SubjectGone(Exception):
    """No recorded message of the target Gmail thread can be read with a subject: the reply subject
    is unknown (V7, PLT-V-003)."""


def _ts(at: datetime) -> str:
    return at.astimezone(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


def send(conn, settings, ledger, tb, gmail, now: datetime | None = None, clock=None) -> None:
    """One `outreach send` run. now (UTC) is for tests; the Helsinki date of it is "today". clock
    gives the time of each send claim (tests; default: the real time, or now when now is given).
    The run date and the windows stay on the run's start; the claims, the daily cap and the
    outlet-week limit read the clock (each at its claim)."""
    if clock is None and now is None:
        clock = lambda: datetime.now(UTC)   # noqa: E731 (CodeRabbit: a claim's time is its insert time)
    run = _Run(conn, settings, ledger, tb, gmail, now or datetime.now(UTC), clock)
    try:
        run.recover()
        run.finish_claimed()
        run.close_declined()
        run.send_approved()
    except _Stop:
        # A stopped run fails even after some sends (review M17): the step reports it.
        ledger.outcome("send", False)


class _Run:
    cmd = "send"   # the command name in stop messages; outreach_sync's run reuses these helpers

    def __init__(self, conn, settings, ledger, tb, gmail, now: datetime, clock=None):
        self.conn, self.settings, self.ledger, self.tb, self.gmail = conn, settings, ledger, tb, gmail
        self.now = now
        # The time a claim is taken (Greptile #2): a run can work for minutes before its last send.
        self.clock = clock or (lambda: now)
        self.today: date = now.astimezone(outreach.HELSINKI).date()
        self.owner = settings.secret("OUTREACH_OWNER")

    # -- failures -------------------------------------------------------------------------
    def _down(self, service: str, exc: Exception) -> _Stop:
        self.ledger.outcome(service, False)
        self.ledger.error(f"outreach {self.cmd} stopped: {exc}")
        print(f"outreach {self.cmd}: {service} failed, stopping ({exc})")
        return _Stop()

    def _tb(self, fn, *args, **kwargs):
        """One Task Buddy call; a failure ends the run (nothing more is sent without the task trail)."""
        try:
            result = fn(*args, **kwargs)
        except NotFound:
            raise
        except ApiError as exc:
            raise self._down("taskbuddy", exc) from None
        self.ledger.outcome("taskbuddy", True)
        return result

    # -- (1) recovery ---------------------------------------------------------------------
    def recover(self) -> None:
        """Look up `sending` rows left by an earlier run by their Message-ID."""
        for m in self.conn.execute(
                "SELECT m.*, t.tb_task_key FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
                "WHERE m.direction = 'out' AND m.state = 'sending' ORDER BY m.id").fetchall():
            try:
                found = self.gmail.find_by_rfc_message_id(m["rfc_message_id"]) if m["rfc_message_id"] else None
            except ApiError as exc:
                raise self._down("gmail", exc) from None
            self.ledger.outcome("gmail", True)
            if found:
                self._mark_sent(m["id"], m["thread_id"], found.id, found.thread_id)
                self.ledger.count("recovered: sent")
            else:
                self.conn.execute("UPDATE outreach_messages SET state = 'uncertain' WHERE id = ? AND state = 'sending'",
                                  (m["id"],))
                self.ledger.count("recovered: uncertain")
            if not m["tb_task_key"]:
                continue
            try:
                superseded = self._superseded(m["thread_id"], m["id"], m["at"], m["tb_task_key"], m["draft_slot"])
            except NotFound:
                self.ledger.count("task missing")
                continue
            self._finish(m["tb_task_key"], m["kind"], m["draft_slot"], "sent" if found else "uncertain", m["at"],
                         check=True, rfc=m["rfc_message_id"], move=not superseded)

    def _superseded(self, thread_id: int, row_id: int, at: str, key: str, slot: int) -> bool:
        """Something newer than the send of row_id happened (review M15), so its task is not moved:
        the conversation closed, a newer message (auto-replies aside) is recorded, the task lost
        `approved` (a reply took it off, or Seppo did), or the newest draft slot is not the claimed
        one (a newer slot, or no draft document left: PLT-V-004). The one check of both finishing
        paths, recovery and `finish_claimed` (verification V3)."""
        if self.conn.execute("SELECT 1 FROM outreach_threads WHERE id = ? AND closed_at IS NOT NULL",
                             (thread_id,)).fetchone():
            return True
        if self.conn.execute("SELECT 1 FROM outreach_messages WHERE thread_id = ? AND id != ? AND kind != 'auto' "
                             "AND at > ?", (thread_id, row_id, at)).fetchone():
            return True
        task = self._tb(self.tb.get_task, key)["task"]
        if "approved" not in (task.get("labels") or []):
            return True
        slots = self._tb(self.tb.draft_slots, key)
        # PLT-V-004: no draft left (the documents were removed) is not "nothing newer" either.
        return not slots or slots[-1] != slot

    def _mark_sent(self, row_id: int, thread_id: int, gmail_id: str, gmail_thread: str) -> bool:
        """Record Gmail's answer on a claim that is still `sending`; False when the row is no longer
        (another run's recovery set it `uncertain` meanwhile): nothing is written."""
        if self.conn.execute("UPDATE outreach_messages SET state = 'sent', gmail_message_id = ?, gmail_thread_id = ? "
                             "WHERE id = ? AND state = 'sending'", (gmail_id, gmail_thread, row_id)).rowcount != 1:
            return False
        self.conn.execute("UPDATE outreach_threads SET gmail_thread_id = ? WHERE id = ? AND gmail_thread_id IS NULL",
                          (gmail_thread, thread_id))
        return True

    def _finish(self, key: str, kind: str, slot: int, state: str, at: str, check: bool = False,
                rfc: str | None = None, move: bool = True) -> None:
        """The Task Buddy trail of a sent (or uncertain) draft: one comment, then `approved` off and
        the waiting status. Comment first, so a run that fails in between leaves `approved` on the
        task and the next run finishes it; with check, an existing comment is not posted again.
        move False (a superseded recovery): the comment only."""
        if state == "sent":
            prefix = f"Sent {kind} (draft-{slot})"
            text = f"{prefix} {at}"
            waiting_on = "journalist reply"
        else:
            prefix = f"Not confirmed (draft-{slot})"
            text = (f"{prefix}: Gmail has no message with Message-ID {rfc}. It may or may not have been "
                    f"sent; check in Gmail. It counts toward the send limits.")
            waiting_on = f"Seppo: check in Gmail whether draft-{slot} was sent"
        try:
            if not (check and self._has_comment(key, prefix)):
                self._tb(self.tb.comment, key, text)
            if not move:
                self.ledger.count("recovered: superseded, task not moved")
                return
            fields = {"remove_labels": ["approved"], "status": "waiting", "waiting_on": waiting_on}
            if state != "sent" and self.owner:
                fields["assignee"] = self.owner
            self._tb(self.tb.update_task, key, **fields)
        except NotFound:
            self.ledger.count("task missing")
            return
        self.ledger.count("finished" if state == "sent" else "waiting on Seppo")

    def _has_comment(self, key: str, prefix: str) -> bool:
        task = self._tb(self.tb.get_task, key)
        return any((c.get("body_md") or "").startswith(prefix) for c in task.get("comments") or [])

    # -- (2) unfinished Task Buddy updates ------------------------------------------------
    def finish_claimed(self) -> None:
        """An approved task whose newest draft already has a sent/uncertain row: the run that sent it
        could not update the task. Finish the trail; never send again."""
        for task in self._tb(self.tb.list_tasks, labels=["outreach", "approved"]):
            thread = self._thread(task["key"])
            if not thread:
                continue
            try:
                slots = self._tb(self.tb.draft_slots, task["key"])
            except NotFound:
                continue
            if not slots:
                continue
            row = self._claim_row(thread["id"], slots[-1])
            if row and row["state"] in _COUNTED:
                try:
                    superseded = self._superseded(thread["id"], row["id"], row["at"], task["key"], row["draft_slot"])
                except NotFound:
                    continue
                self._finish(task["key"], row["kind"], row["draft_slot"], row["state"], row["at"], check=True,
                             rfc=row["rfc_message_id"], move=not superseded)

    # -- (3) declined ---------------------------------------------------------------------
    def close_declined(self) -> None:
        """A declined first message closes the conversation (`declined`). In a started conversation
        (a counted outbound message or a journalist's message) the agent declined a follow-up or an
        answer: the task goes done, and the thread stays open until the timing rules of `outreach
        sync` close it (agent decision D9)."""
        for task in self._tb(self.tb.list_tasks, labels=["outreach", "declined"], status=OPEN_STATUSES):
            thread = self._thread(task["key"])
            started = thread is not None and self._started(thread["id"])
            if thread and not started:
                self._close(thread["id"], "declined")
            try:
                self._tb(self.tb.update_task, task["key"], status="done")
            except NotFound:
                continue
            self.ledger.count("declined: task done" if started else "declined: closed")

    # -- (4) approved drafts --------------------------------------------------------------
    def send_approved(self) -> None:
        tasks = self._tb(self.tb.list_tasks, labels=["outreach", "approved"], assignee=self.owner)
        for task in sorted(tasks, key=lambda t: (t.get("created_at") or "", t["key"])):
            try:
                self._approved(task["key"])
            except NotFound:
                self.ledger.count("task missing")

    def _approved(self, key: str) -> None:
        thread = self._thread(key)
        if not thread:
            self.ledger.count("approved without thread")
            return
        if thread["closed_at"]:
            return self._refuse(key, f"Not sent: the conversation is closed ({thread['close_reason']}).",
                                "closed")
        if self._handoff_pending(thread["id"]):
            # D23: a reply is not handed over yet (the sync that read it stopped); the next sync
            # finishes the handoff, which takes off the approval Seppo gave before the reply.
            self.ledger.count("waiting: reply handoff pending")
            return
        slots = self._tb(self.tb.draft_slots, key)
        if not slots:
            return self._refuse(key, "Not sent: the task has no draft.", "no draft")
        slot = slots[-1]
        if self._claim_row(thread["id"], slot):
            return   # sent, uncertain or in doubt: never again (step 2 finished the trail)
        if self.conn.execute("SELECT 1 FROM outreach_messages WHERE thread_id = ? AND direction = 'out' "
                             "AND state = 'sending'", (thread["id"],)).fetchone():
            self.ledger.count("waiting: earlier send in doubt")
            return
        # Read at send time, so Seppo's edits are what goes out.
        try:
            doc = self._tb(self.tb.get_doc, key, f"draft-{slot}.md")
        except NotFound:
            return self._refuse(key, f"Not sent: draft-{slot}.md was not found.", "malformed draft")
        draft = parse_draft(doc.get("body_md") or "")
        if isinstance(draft, str):
            return self._refuse(key, f"Not sent: draft-{slot} is malformed ({draft}). Fix it and approve again.",
                                "malformed draft")
        subject, angle, body = draft
        kind = self._kind(thread["id"])
        if kind is None:
            return self._refuse(key, f"Not sent: draft-{slot} would be a second follow-up (a follow-up or Seppo's "
                                     "own Gmail message already went out), which is not allowed.", "second follow-up")
        if kind == "first":
            why = outreach.first_message_block(self.conn, self.settings, thread["journalist_id"],
                                               thread["recipient_email"], thread["kind"], self.today, thread["id"])
            if why:
                self._close(thread["id"], "blocked")
                self._refuse(key, f"Not sent: {why}. The conversation is closed.", "blocked", done=True)
                return
        elif blocked := self._address_block(thread["recipient_email"]):
            # D12: a follow-up or an answer never goes to a suppressed or bounced address either.
            reason, why = blocked
            self._close(thread["id"], reason)
            self._refuse(key, f"Not sent: {why}. The conversation is closed.", f"address {reason}", done=True)
            return
        if kind in ("first", "follow_up") and not has_opt_out_line(body, line := opt_out_line(self.settings)):
            # Greptile #8, CodeRabbit: every message we start carries the exact opt-out line, with the
            # full privacy URL. An answer to the journalist's own message is exempt.
            return self._refuse(key, f"Not sent: draft-{slot} has no opt-out line. Add this line exactly and "
                                     f"approve again:\n\n{line}", "no opt-out line")
        if kind != "first":
            # Review M3/M27: Gmail threads a message only when its subject matches the thread, so a
            # follow-up or an answer takes the subject of the message it replies to, never the
            # draft's when a target Gmail thread exists (PLT-V-003). Without one (the first message
            # is `uncertain`, Gmail never gave a thread) the message starts a thread of its own,
            # and the draft's subject is the only one there is.
            try:
                subject = self._thread_subject(thread) if thread["gmail_thread_id"] else subject
            except _SubjectGone:
                # V7: the draft's subject would start a new Gmail thread; Seppo checks the thread.
                return self._defer(key, slot, "the Gmail thread's subject could not be read")
            if not subject.lower().startswith(("re:", "vs:")):
                subject = "Re: " + subject
        if changed := self._approval_changed(key, slot, doc.get("revision")):
            if changed in ("approval removed", "reassigned"):
                # Review M13: the task changed after the list; no send, no comment, nothing moved.
                self.ledger.count(f"skipped: {changed}")
                return
            # V1 (D18): the approval was for the draft read above; a newer draft or an edit of it
            # needs a new approval. The label goes first: a lost comment must not leave it on.
            self._tb(self.tb.update_task, key, remove_labels=["approved"])
            prefix = f"Approval removed (draft-{slot}):"
            if not self._has_comment(key, prefix):
                self._tb(self.tb.comment, key, f"{prefix} the draft changed after approval; approve again to send.")
            self.ledger.count(f"approval removed: {changed}")
            return
        self._send(thread, key, slot, kind, subject, angle, body)

    def _defer(self, key: str, slot: int, why: str) -> None:
        """Not now: `approved` stays and one `Deferred (draft-N):` comment is posted per slot."""
        prefix = f"Deferred (draft-{slot}):"
        if not self._has_comment(key, prefix):
            self._tb(self.tb.comment, key, f"{prefix} {why}; it sends on a later run.")
        self.ledger.count("deferred")

    def _approval_changed(self, key: str, slot: int, revision) -> str | None:
        """Why the approval no longer holds, read live right before the claim, or None: a newer draft
        slot exists, the slot's document has another revision than the one read for this send (V1),
        `approved` is gone, or the task is no longer assigned to the owner. The label and assignee
        are read last on every path, after the draft reads (CodeRabbit: a label removed while the
        drafts were read must stop the send), and a removed label or another assignee wins over a
        changed draft (CodeRabbit: the worker then takes nothing off and posts nothing on a task it
        no longer holds)."""
        slots = self._tb(self.tb.draft_slots, key)
        draft = None
        if not slots or slots[-1] != slot:
            draft = "newer draft"
        else:
            try:
                now = self._tb(self.tb.get_doc, key, f"draft-{slot}.md")
            except NotFound:
                now = None
            if now is None or now.get("revision") != revision:
                draft = "draft edited"
        return self._approval_gone(key) or draft

    def _approval_gone(self, key: str) -> str | None:
        """"approval removed" or "reassigned" from a live read of the task, or None."""
        task = self._tb(self.tb.get_task, key)["task"]
        if "approved" not in (task.get("labels") or []):
            return "approval removed"
        if not _is_owner(task.get("assignee"), self.owner):
            return "reassigned"
        return None

    def _handoff_pending(self, thread_id: int) -> bool:
        return self.conn.execute("SELECT 1 FROM outreach_messages WHERE thread_id = ? AND handoff_pending = 1",
                                 (thread_id,)).fetchone() is not None

    def _kind(self, thread_id: int) -> str | None:
        """first, answer or follow_up (D6); None for a refused second follow-up.

        answer: a journalist's message (reply or manual) at or after the last counted outbound one,
        or any when none went out yet (the journalist wrote first: review M3; same second: M29).
        first: nothing counted went out and nothing came in. Otherwise follow_up, refused when the
        thread already has one or Seppo's own Gmail message, which counts as it (review M5)."""
        out = self.conn.execute(
            "SELECT kind, at FROM outreach_messages WHERE thread_id = ? AND direction = 'out' AND state IN (?, ?)",
            (thread_id, *_COUNTED)).fetchall()
        last_out = max((r["at"] for r in out), default="")
        if self.conn.execute("SELECT 1 FROM outreach_messages WHERE thread_id = ? AND direction = 'in' "
                             "AND kind IN ('reply', 'manual') AND at >= ?", (thread_id, last_out)).fetchone():
            return "answer"
        if not out:
            return "first"
        if any(r["kind"] in ("follow_up", "manual") for r in out):
            return None
        return "follow_up"

    def _defer_reason(self, thread, kind: str, live: datetime) -> str | None:
        """The daily cap and the outlet-week limit, on the Helsinki date and ISO week of `live`, the
        claim's own time (CodeRabbit rounds 3 and 4), not the run's start: a run that crosses Helsinki
        midnight counts a later claim toward the new day. Called inside the claim's transaction."""
        day = live.astimezone(outreach.HELSINKI).date()
        cap = int(self.settings.get("outreach.daily_send_cap", 15))
        since = _ts(live - timedelta(days=2))
        sends = [r[0] for r in self.conn.execute(
            f"SELECT at FROM outreach_messages WHERE direction = 'out' AND kind IN ({', '.join('?' * len(_SENDS))}) "
            "AND state IN (?, ?, ?) AND at >= ?", (*_SENDS, *_HELD, since))]
        if sum(outreach.helsinki_date(at) == day for at in sends) >= cap:
            return f"the daily cap of {cap} sends is reached for {day}"
        if kind != "first" or thread["outlet_id"] is None:
            return None
        limit = int(self.settings.get("outreach.outlet_week_first_messages", 1))
        week = day.isocalendar()[:2]
        firsts = [r[0] for r in self.conn.execute(
            "SELECT m.at FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
            "WHERE t.outlet_id = ? AND t.id != ? AND m.direction = 'out' AND m.kind = 'first' "
            "AND m.state IN (?, ?, ?) AND m.at >= ?",
            (thread["outlet_id"], thread["id"], *_HELD, _ts(live - timedelta(days=8))))]
        if sum(outreach.helsinki_date(at).isocalendar()[:2] == week for at in firsts) >= limit:
            return f"the outlet already had {limit} first message(s) in ISO week {week[0]}-W{week[1]:02d}"
        return None

    def _send(self, thread, key: str, slot: int, kind: str, subject: str, angle: str | None, body: str) -> None:
        domain = self.gmail.sender.rpartition("@")[2]
        rfc = f"<outreach.{thread['id']}.{slot}.{secrets.token_hex(8)}@{domain}>"
        # Message-IDs of the Gmail thread the message goes to only: a conversation can span two
        # Gmail threads (D8), and a header naming the other thread's mail would mix them.
        refs = [r[0] for r in self.conn.execute(
            "SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ? AND gmail_thread_id = ? "
            "AND rfc_message_id IS NOT NULL AND state != 'sending' AND kind NOT IN ('auto', 'bounce') ORDER BY at, id",
            (thread["id"], thread["gmail_thread_id"]))]
        # CodeRabbit round 4: the message is composed before the claim, so a subject or body the
        # composer rejects (a lone CR, U+2028 or U+0085 passes parse_draft) is refused like a
        # malformed draft: no claim, no Gmail call, no false `uncertain`, and the run goes on.
        try:
            raw = compose(self.gmail.sender, self.gmail.sender_name, thread["recipient_email"], subject, body, rfc,
                          in_reply_to=refs[-1] if kind != "first" and refs else None,
                          references=refs if kind != "first" and refs else None)
        except ValueError as exc:
            return self._refuse(key, f"Not sent: draft-{slot} could not be composed ({exc}). Fix it and approve "
                                     "again.", "malformed draft")
        recipient = (thread["recipient_email"] or "").strip().lower()
        # CodeRabbit round 4: one clock read per claim. The daily cap, the outlet-week limit and the
        # claim INSERT use that time in one write transaction, so a run that crosses midnight after
        # another run's claim on the new day sees that claim and cannot exceed the new day's cap.
        # Round 5: the read comes after the write lock is held, so a lock wait (up to the 60 s busy
        # timeout) that crosses Helsinki midnight counts and claims on the new day.
        self.conn.execute("BEGIN IMMEDIATE")
        try:
            live = self.clock()
            at = _ts(live)
            # Round 6: an outlet fold can move the conversation after the run read it, so the
            # outlet-week limit reads the outlet under the write lock, like the counts and the claim.
            row = self.conn.execute("SELECT outlet_id FROM outreach_threads WHERE id = ?", (thread["id"],)).fetchone()
            thread = dict(thread, outlet_id=row[0] if row else None)
            why = self._defer_reason(thread, kind, live)
            # D21: the claim is taken only while the conversation is open with a journalist, the
            # recipient is not suppressed and no reply handoff is pending (D23), in one statement,
            # so after an erasure (rows anonymised, addresses suppressed) or an opt-out no send starts.
            cur = None if why else self.conn.execute(
                "INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, rfc_message_id, "
                "state, at) SELECT ?, 'out', ?, ?, ?, ?, 'sending', ? WHERE EXISTS (SELECT 1 FROM outreach_threads "
                "WHERE id = ? AND closed_at IS NULL AND journalist_id IS NOT NULL) "
                "AND NOT EXISTS (SELECT 1 FROM suppression_list WHERE email = ?) "
                "AND NOT EXISTS (SELECT 1 FROM outreach_messages WHERE thread_id = ? AND handoff_pending = 1)",
                (thread["id"], kind, slot, angle, rfc, at, thread["id"], recipient, thread["id"]))
        except sqlite3.IntegrityError:
            self.conn.execute("ROLLBACK")
            self.ledger.count("already claimed")   # a send happened or is in doubt: never again
            return
        except BaseException:
            self.conn.execute("ROLLBACK")
            raise
        if why:
            self.conn.execute("ROLLBACK")
            return self._defer(key, slot, why)   # Task Buddy is called only after the lock is released
        self.conn.execute("COMMIT")
        if cur.rowcount != 1:
            self.ledger.count("skipped: closed or suppressed before the claim")
            return
        row_id = cur.lastrowid
        # Once more after the claim, right before Gmail: an approval taken off (or the task given to
        # someone else) while the claim was inserted sends nothing. The unsent claim goes, also when
        # this read fails, so it is never left `sending` for a recovery to call uncertain.
        try:
            gone = self._approval_gone(key)
        except BaseException:
            self.conn.execute("DELETE FROM outreach_messages WHERE id = ? AND state = 'sending'", (row_id,))
            raise
        if gone:
            self.conn.execute("DELETE FROM outreach_messages WHERE id = ? AND state = 'sending'", (row_id,))
            self.ledger.count(f"skipped after the claim: {gone}")
            return
        # CodeRabbit round 3: a sync running beside this send may have recorded mail from the
        # journalist after the claim (its handoff pending or already done, the approval read above
        # perhaps taken before the handoff removed it). A row id above the claim's was inserted
        # after it. The unsent claim goes; the next run decides again.
        if self.conn.execute("SELECT 1 FROM outreach_messages WHERE thread_id = ? AND direction = 'in' AND id > ?",
                             (thread["id"], row_id)).fetchone():
            self.conn.execute("DELETE FROM outreach_messages WHERE id = ? AND state = 'sending'", (row_id,))
            self.ledger.count("skipped after the claim: mail came in")
            return
        try:
            result = self.gmail.send(raw, thread["gmail_thread_id"] if kind != "first" else None)
        except Uncertain as exc:
            # Gmail may have it: the row stays `sending`, and the next run looks it up.
            self.ledger.outcome("gmail", False)
            self.ledger.error(f"draft-{slot} of {key}: {exc}")
            self.ledger.count("send uncertain")
            raise _Stop() from None
        except ApiError as exc:
            # Gmail refused or was not reached: nothing was sent, so the claim goes.
            self.conn.execute("DELETE FROM outreach_messages WHERE id = ? AND state = 'sending'", (row_id,))
            if not _refused(exc):
                raise self._down("gmail", exc) from None   # approved stays; the next run sends it
            self.ledger.outcome("gmail", False)
            self.ledger.error(f"draft-{slot} of {key}: {exc}")
            return self._refuse(key, f"Not sent: Gmail refused draft-{slot} ({exc}).", "gmail refused")
        self.ledger.outcome("gmail", True)
        if not self._mark_sent(row_id, thread["id"], result["id"], result["threadId"]):
            # Another run's recovery set the claim `uncertain` meanwhile (two runs side by side);
            # that run's trail asks Seppo to check Gmail. (No erasure falls here: it refuses while
            # an outreach run is `running`, D22.)
            self.ledger.count("sent; claim changed meanwhile")
            return
        self.ledger.count(f"sent: {kind}")
        self._finish(key, kind, slot, "sent", at)

    def _thread_subject(self, thread) -> str:
        """The subject of the newest recorded message (auto-replies and bounces aside) in the Gmail
        thread the send goes to (thread["gmail_thread_id"], set) that can be read from Gmail and has
        a subject. A message deleted from Gmail (NotFound, V7), one Gmail fails to serve (ApiError,
        e.g. an attachment 404) or one with a blank subject is passed over for an earlier one
        (PLT-V-003); press.db stores no subject. _SubjectGone when none is usable: no recorded message
        in the thread, or every one gone, unreadable or blank. The caller then defers before the
        claim, because the draft's subject would start a new Gmail thread."""
        rows = self.conn.execute(
            "SELECT gmail_message_id FROM outreach_messages WHERE thread_id = ? AND gmail_thread_id = ? "
            "AND gmail_message_id IS NOT NULL AND kind NOT IN ('auto', 'bounce') ORDER BY at DESC, id DESC",
            (thread["id"], thread["gmail_thread_id"])).fetchall()
        for row in rows:
            try:
                msg = self.gmail.get(row["gmail_message_id"])
            except NotFound:
                continue
            except ApiError as exc:
                # CodeRabbit round 3: a message Gmail cannot serve (a text part's attachment answers
                # 404) is passed over like a deleted one; the run goes on with the next draft.
                self.ledger.error(f"subject of Gmail message {row['gmail_message_id']}: {exc}")
                continue
            self.ledger.outcome("gmail", True)
            if subject := msg.subject.strip():
                return subject
        raise _SubjectGone()

    # -- helpers --------------------------------------------------------------------------
    def _thread(self, key: str):
        return self.conn.execute("SELECT * FROM outreach_threads WHERE tb_task_key = ? ORDER BY id DESC LIMIT 1",
                                 (key,)).fetchone()

    def _address_block(self, email: str | None) -> tuple[str, str] | None:
        """(close_reason, why) when the address is suppressed (`opt_out`) or checked invalid
        (`bounce`); None. First messages get the same checks from `first_message_block`."""
        email = (email or "").strip().lower()
        if self.conn.execute("SELECT 1 FROM suppression_list WHERE email = ?", (email,)).fetchone():
            return "opt_out", f"{email} is on the suppression list"
        if self.conn.execute("SELECT 1 FROM email_checks WHERE email = ? AND result = 'invalid'", (email,)).fetchone():
            return "bounce", f"{email} is invalid (bounced or failed a check)"
        return None

    def _started(self, thread_id: int) -> bool:
        """A counted outbound message or a journalist's message (reply or manual) is on the thread."""
        return self.conn.execute(
            "SELECT 1 FROM outreach_messages WHERE thread_id = ? AND ((direction = 'out' AND state IN (?, ?)) "
            "OR (direction = 'in' AND kind IN ('reply', 'manual')))", (thread_id, *_COUNTED)).fetchone() is not None

    def _claim_row(self, thread_id: int, slot: int):
        return self.conn.execute("SELECT * FROM outreach_messages WHERE thread_id = ? AND direction = 'out' "
                                 "AND draft_slot = ?", (thread_id, slot)).fetchone()

    def _close(self, thread_id: int, reason: str) -> None:
        self.conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = ? "
                          "WHERE id = ? AND closed_at IS NULL", (_ts(self.now), reason, thread_id))

    def _refuse(self, key: str, text: str, why: str, done: bool = False) -> None:
        """Nothing is sent: say why, then take `approved` off (comment first, so the reason is never lost)."""
        self._tb(self.tb.comment, key, text)
        fields = {"remove_labels": ["approved"]}
        if done:
            fields["status"] = "done"
        self._tb(self.tb.update_task, key, **fields)
        self.ledger.count(f"not sent: {why}")


def _is_owner(assignee: dict | None, owner: str | None) -> bool:
    """The task's assignee is OUTREACH_OWNER, given as a handle (`seppo-puusa`, `@seppo-puusa` or
    `user:seppo-puusa`)."""
    handle = (owner or "").strip().lstrip("@").rpartition(":")[2].lower()
    return bool(handle) and (assignee or {}).get("type", "user") == "user" \
        and str((assignee or {}).get("handle") or "").lower() == handle


def _refused(exc: ApiError) -> bool:
    """Gmail answered the send itself with a 4xx that is about this message (not 401/403/429, which
    are about the account or the rate, and not a token error)."""
    return str(exc).startswith("Gmail send") and exc.status is not None and 400 <= exc.status < 500 \
        and exc.status not in (401, 403, 429)


def opt_out_line(settings) -> str:
    """The footer line every first message and follow-up ends with (`outreach.opt_out_line`, with
    `{privacy_url}` filled in)."""
    return str(settings.get("outreach.opt_out_line")).replace("{privacy_url}", str(settings.get("outreach.privacy_url")))


def _plain(line: str) -> str:
    return " ".join(re.sub("[\u201c\u201d\u201e]", '"', line).split())


def has_opt_out_line(body: str, line: str) -> bool:
    """A line of body is the opt-out line: the same text, typographic or straight double quotes and
    runs of white space alike. The URL must be the whole URL (a longer fragment is another line)."""
    want = _plain(line)
    return any(_plain(b) == want for b in body.splitlines())


def parse_draft(text: str) -> tuple[str, str | None, str] | str:
    """(subject, angle or None, body) of a draft-N.md, or why it is malformed. Format: `Subject:`
    line, `Angle:` line, a blank line, the body."""
    lines = text.replace("\r\n", "\n").lstrip("\n").split("\n")
    if len(lines) < 4 or not lines[0].startswith("Subject:"):
        return "the first line is not Subject:"
    if not lines[1].startswith("Angle:"):
        return "the second line is not Angle:"
    if lines[2].strip():
        return "no blank line after Angle:"
    subject = lines[0][len("Subject:"):].strip()
    angle = lines[1][len("Angle:"):].strip() or None
    body = "\n".join(lines[3:]).strip("\n").rstrip() + "\n"
    if not subject:
        return "empty subject"
    if not body.strip():
        return "empty body"
    return subject, angle, body
