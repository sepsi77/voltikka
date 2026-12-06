"""Journalist outreach (VOL-58): who may get a first message, and `outreach plan`.

`plan` opens one Task Buddy task per conversation for a batch: the review notice of last month's
market review (`review:YYYY-MM`) or the weekly pitches (`pitch:YYYY-Www`). A batch is selected
once (agent decision D5): the first run inserts every selected `outreach_threads` row in one
transaction, each with its task marker (`outreach_threads.marker`, stored once, never recomputed);
later runs only resume the task step of rows without a task. Task creation is never repeated
blindly: an uncertain create is looked up by the row's marker first.

Every run first reconciles the taskless open rows of earlier batches of the same kind (a run that
stopped after selection, e.g. Task Buddy down, is otherwise never resumed: pitches run once a
week, reviews only on days 1-10): a task found by the marker is linked, else the row closes
`expired`, so it no longer blocks the journalist as an open conversation.

`first_message_block` is the one place of the first-message rules; `outreach send` calls it again
before a first message goes out. Defer rules (outlet week, daily cap) belong to the sender.
"""

from __future__ import annotations

from datetime import date, datetime, timedelta
from zoneinfo import ZoneInfo

import httpx

from .apis import ApiError, Uncertain
from .db import jload, now
from .taskbuddy import draft_slot, marker_line

HELSINKI = ZoneInfo("Europe/Helsinki")
REQUIRED_ENV = ("OUTREACH_GMAIL_CLIENT_ID", "OUTREACH_GMAIL_CLIENT_SECRET", "OUTREACH_GMAIL_REFRESH_TOKEN",
                "OUTREACH_SENDER", "TASKBUDDY_URL", "TASKBUDDY_TOKEN", "OUTREACH_OWNER")
# A first message counts once Gmail may have it: sent, or a send whose result is unknown.
_FIRST_SENT = ("FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
               "WHERE m.direction = 'out' AND m.kind = 'first' AND m.state IN ('sent', 'uncertain')")


def missing_config(settings) -> list[str]:
    """The outreach environment variables that are not set. Non-empty: every `outreach` command is
    skipped (exit 0, no network call), so schedules can ship before the mailbox setup."""
    return [name for name in REQUIRED_ENV if not settings.secret(name)]


def helsinki_today() -> date:
    return datetime.now(HELSINKI).date()


def helsinki_date(at: str) -> date:
    return datetime.fromisoformat(at).astimezone(HELSINKI).date()


def batch_key(kind: str, today: date) -> str:
    """review:<the month before today's month> or pitch:<ISO year>-W<ISO week>."""
    if kind == "review":
        return f"review:{today.replace(day=1) - timedelta(days=1):%Y-%m}"
    year, week, _ = today.isocalendar()
    return f"pitch:{year}-W{week:02d}"


def engagement(conn, journalist_id: int) -> str | None:
    """Why the journalist counts as engaged, or None. Engaged: an inbound reply (or a new message
    from them) on any of their threads, not an opt-out, auto-reply or bounce; or an article they
    wrote that names Voltikka in its text (the own_brand alias match, not the model flag alone:
    agent decision D13) or links to voltikka.fi."""
    r = conn.execute(
        "SELECT m.at FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
        "WHERE t.journalist_id = ? AND m.direction = 'in' AND m.kind IN ('reply', 'manual') "
        "ORDER BY m.at DESC LIMIT 1", (journalist_id,)).fetchone()
    if r:
        return f"replied on {r['at'][:10]}"
    a = conn.execute(
        "SELECT a.title, a.published_at, a.voltikka_alias_match FROM article_authors aa "
        "JOIN articles a ON a.id = aa.article_id WHERE aa.journalist_id = ? "
        "AND (a.voltikka_alias_match = 1 OR a.links_voltikka = 1) ORDER BY a.published_at DESC LIMIT 1",
        (journalist_id,)).fetchone()
    if a:
        what = "mentions" if a["voltikka_alias_match"] == 1 else "links to"
        return f'wrote "{a["title"]}" ({(a["published_at"] or "")[:10]}), which {what} Voltikka'
    return None


def _first_messages(conn, journalist_id: int) -> list[str]:
    """Times of the journalist's counted first messages, newest first."""
    return [r[0] for r in conn.execute(f"SELECT m.at {_FIRST_SENT} AND t.journalist_id = ? ORDER BY m.at DESC",
                                       (journalist_id,))]


def first_message_block(conn, settings, journalist_id: int | None, email: str | None, kind: str, today: date,
                        thread_id: int | None = None) -> str | None:
    """Why a first message (kind review or pitch) to this journalist at this address is not allowed
    on `today` (Helsinki date), or None. thread_id is the conversation being sent, which does not
    count as "another open conversation"."""
    j = conn.execute("SELECT status FROM journalists WHERE id = ?", (journalist_id,)).fetchone() \
        if journalist_id else None
    if not j:
        return "journalist missing"   # deleted (GDPR erasure); pipeline clean-up keeps rows with outreach
    if j["status"] != "active":
        return f"journalist {j['status']}"
    email = (email or "").strip().lower()
    if not conn.execute("SELECT 1 FROM contacts WHERE journalist_id = ? AND type = 'email' AND value = ? "
                        "AND status = 'verified'", (journalist_id, email)).fetchone():
        return "email not verified"
    if conn.execute("SELECT 1 FROM suppression_list WHERE email = ?", (email,)).fetchone():
        return "email suppressed"
    if conn.execute("SELECT 1 FROM email_checks WHERE email = ? AND result = 'invalid'", (email,)).fetchone():
        return "email invalid"
    if conn.execute("SELECT 1 FROM outreach_threads WHERE journalist_id = ? AND closed_at IS NULL AND id IS NOT ?",
                    (journalist_id, thread_id)).fetchone():
        return "open conversation"
    engaged = engagement(conn, journalist_id) is not None
    sent = _first_messages(conn, journalist_id)
    gap = int(settings.get("outreach.engaged_gap_days", 30) if engaged else settings.get("outreach.cold_gap_days", 90))
    if sent and (today - helsinki_date(sent[0])).days < gap:
        return f"gap {gap} days (last first message {helsinki_date(sent[0])})"
    # Not engaged means no reply on any thread, so every counted first message went unanswered and
    # the run of silent first messages is all of them.
    limit = int(settings.get("outreach.cold_silent_limit", 2))
    if kind == "review" and not engaged and len(sent) >= limit:
        return f"{len(sent)} silent first messages (no review notices)"
    return None


def edition_published(settings, month: str) -> tuple[bool, str]:
    """(True, "") when <site_url>/markkinakatsaus/<month> answers 200 itself (redirects are not
    followed); otherwise (False, why)."""
    url = f"{str(settings.get('outreach.site_url')).rstrip('/')}/markkinakatsaus/{month}"
    try:
        r = httpx.get(url, follow_redirects=False, timeout=httpx.Timeout(20.0, connect=10.0),
                      headers={"User-Agent": settings.get("user_agent", "VoltikkaPressBot/1.0")})
    except httpx.HTTPError as exc:
        return False, f"{url}: {type(exc).__name__}"
    return (True, "") if r.status_code == 200 else (False, f"{url}: HTTP {r.status_code}")


# -- plan -------------------------------------------------------------------------------------
def plan(conn, settings, ledger, tb, kind: str, today: date, check_edition=None) -> str:
    """Select the batch once, then find or create the task of every thread that has none. The
    batch key."""
    key = batch_key(kind, today)
    _reconcile(conn, settings, ledger, tb, kind, key)
    if not conn.execute("SELECT 1 FROM outreach_threads WHERE batch_key = ?", (key,)).fetchone():
        reason = _gate(settings, kind, key, today, check_edition or edition_published)
        if reason:
            print(f"outreach plan {kind}: {reason}; nothing opened")
            ledger.count("not_due")
            return key
        chosen = _select(conn, settings, ledger, kind, today)
        conn.execute("BEGIN IMMEDIATE")
        reserved = 0
        try:
            if conn.execute("SELECT 1 FROM outreach_threads WHERE batch_key = ?", (key,)).fetchone():
                # CodeRabbit: another run (a manual `outreach plan` beside the schedule) reserved this
                # batch after the check above; a second selection would break the batch's cap.
                conn.execute("ROLLBACK")
                ledger.count("batch reserved by another run")
                return key
            for journalist_id, email, outlet_id in chosen:
                # The selection read was outside this transaction: the address must still be this
                # active journalist's and not suppressed (a `suppress` by hand meanwhile).
                reserved += conn.execute(
                    "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, "
                    "opened_at, marker) SELECT ?, ?, ?, ?, ?, ?, ? WHERE EXISTS (SELECT 1 FROM journalists j "
                    "JOIN contacts c ON c.journalist_id = j.id AND c.type = 'email' AND c.value = ? "
                    "WHERE j.id = ? AND j.status = 'active') "
                    "AND NOT EXISTS (SELECT 1 FROM suppression_list WHERE email = lower(trim(?)))",
                    (journalist_id, key, kind, email, outlet_id, now(), task_marker(key, journalist_id),
                     email, journalist_id, email)).rowcount
            conn.execute("COMMIT")
        except Exception:
            conn.execute("ROLLBACK")
            raise
        ledger.count("selected", reserved)
    _open_tasks(conn, settings, ledger, tb, key, today)
    return key


def _gate(settings, kind: str, key: str, today: date, check_edition) -> str | None:
    if kind != "review":
        return None
    days = int(settings.get("outreach.review.check_days", 10))
    if today.day > days:
        return f"day {today.day} is after the review check days 1-{days}"
    month = key.split(":", 1)[1]
    published, why = check_edition(settings, month)
    return None if published else f"edition {month} not published ({why})"


def _candidates(conn, settings, kind: str, today: date) -> list:
    if kind == "review":
        return conn.execute("SELECT id, primary_outlet_id FROM journalists WHERE status = 'active' "
                            "ORDER BY topic_score_90d DESC, id").fetchall()
    # published_at is stored in UTC: the window is the UTC span of the Helsinki days from
    # today - article_days through today (CodeRabbit), so an article at 00:30 Helsinki on the first
    # day counts and a future-dated one does not.
    since = _utc(today - timedelta(days=int(settings.get("outreach.pitch.article_days", 7))))
    until = _utc(today + timedelta(days=1))
    return conn.execute(
        "SELECT j.id, j.primary_outlet_id, MAX(substr(a.published_at, 1, 10)) AS newest FROM journalists j "
        "JOIN article_authors aa ON aa.journalist_id = j.id JOIN articles a ON a.id = aa.article_id "
        "WHERE j.status = 'active' AND a.is_relevant = 1 AND a.content_type = 'article' "
        "AND a.published_at >= ? AND a.published_at < ? GROUP BY j.id "
        "ORDER BY newest DESC, j.topic_score_90d DESC, j.id", (since, until)).fetchall()


def _utc(day: date) -> str:
    """The start of a Helsinki day as a stored UTC time."""
    return datetime(day.year, day.month, day.day, tzinfo=HELSINKI).astimezone(ZoneInfo("UTC")).strftime(
        "%Y-%m-%dT%H:%M:%SZ")


def _outlets_this_week(conn, today: date) -> set[int]:
    """Outlets that already had a counted first message in today's ISO week (Helsinki)."""
    week = today.isocalendar()[:2]
    since = (today - timedelta(days=8)).isoformat()
    return {r[0] for r in conn.execute(f"SELECT t.outlet_id, m.at {_FIRST_SENT} AND m.at >= ?", (since,))
            if helsinki_date(r[1]).isocalendar()[:2] == week}


def _select(conn, settings, ledger, kind: str, today: date) -> list[tuple[int, str, int]]:
    """(journalist_id, recipient_email, outlet_id) of the batch: eligible journalists in order, at
    most one per outlet, none at an outlet that had a first message this week, up to the cap."""
    cap = int(settings.get("outreach.review.max_journalists", 25) if kind == "review"
              else settings.get("outreach.pitch.max_per_week", 8))
    taken = _outlets_this_week(conn, today)
    chosen: list[tuple[int, str, int]] = []
    for c in _candidates(conn, settings, kind, today):
        if len(chosen) >= cap:
            break
        if c["primary_outlet_id"] in taken:
            ledger.count("skipped: outlet taken")
            continue
        emails = [r[0] for r in conn.execute("SELECT value FROM contacts WHERE journalist_id = ? AND type = 'email' "
                                             "AND status = 'verified' ORDER BY id", (c["id"],))] or [None]
        reasons = [first_message_block(conn, settings, c["id"], e, kind, today) for e in emails]
        usable = [e for e, why in zip(emails, reasons) if why is None]
        if not usable:
            ledger.count("blocked: " + reasons[0].split(" (")[0])
            continue
        chosen.append((c["id"], usable[0], c["primary_outlet_id"]))
        taken.add(c["primary_outlet_id"])
    return chosen


def original_batch(batch_key: str) -> str:
    """The batch key without the "#merged-…" suffix a merge may add (people.merge)."""
    return batch_key.split("#", 1)[0]


def task_marker(key: str, journalist_id: int) -> str:
    """The marker of a conversation reserved in batch `key` for this journalist. Only `plan` calls
    it, at reservation; everything later reads `outreach_threads.marker`."""
    return f"outreach:{key}:{journalist_id}"


def _batch_rows(conn, key: str) -> list:
    """Taskless open rows of batch `key`, found by their marker, so a row a merge moved under
    "<key>#merged-t<id>" (people.merge) is resumed with its batch."""
    prefix = f"outreach:{key}:"
    return conn.execute("SELECT * FROM outreach_threads WHERE substr(marker, 1, ?) = ? AND tb_task_key IS NULL "
                        "AND closed_at IS NULL AND journalist_id IS NOT NULL ORDER BY id",
                        (len(prefix), prefix)).fetchall()


def _reconcile(conn, settings, ledger, tb, kind: str, key: str) -> None:
    """Taskless open rows of earlier batches of this kind (VOL-58 review M11): link the task the
    marker finds (assigning the agent as `_ensure_task` does), else close the row `expired`. A
    Task Buddy failure ends the reconciliation and the run fails (ledger kind `plan`, CodeRabbit),
    even when its own batch, which it still works, succeeds."""
    prefix = f"outreach:{key}:"
    agent = settings.get("outreach.agent", "press-outreach")
    for t in conn.execute("SELECT * FROM outreach_threads WHERE kind = ? AND tb_task_key IS NULL AND closed_at IS NULL "
                          "AND journalist_id IS NOT NULL AND (marker IS NULL OR substr(marker, 1, ?) != ?) "
                          "ORDER BY id", (kind, len(prefix), prefix)).fetchall():
        try:
            found = tb.find_by_marker(t["marker"]) if t["marker"] else None
            if found:
                _assign_if_new(tb, agent, found)
        except ApiError as exc:
            ledger.outcome("taskbuddy", False)
            ledger.outcome("plan", False)
            ledger.error(f"outreach plan reconciliation stopped: {exc}")
            print(f"outreach plan: Task Buddy failed during reconciliation ({exc})")
            return
        if found:
            conn.execute("UPDATE outreach_threads SET tb_task_key = ? WHERE id = ?", (found["task"]["key"], t["id"]))
            ledger.count("reconciled: linked")
        else:
            conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'expired' WHERE id = ? "
                         "AND closed_at IS NULL", (now(), t["id"]))
            ledger.count("reconciled: expired")


def _open_tasks(conn, settings, ledger, tb, key: str, today: date) -> None:
    agent = settings.get("outreach.agent", "press-outreach")
    for t in _batch_rows(conn, key):
        j = conn.execute("SELECT status FROM journalists WHERE id = ?", (t["journalist_id"],)).fetchone()
        if not j or j["status"] != "active":
            # Erased, or no longer active since the selection (e.g. pipeline clean-up set
            # invalid_name/orphan): the sender would block the first message anyway.
            conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'blocked' WHERE id = ? "
                         "AND closed_at IS NULL", (now(), t["id"]))
            ledger.count("closed: journalist missing" if not j else f"closed: journalist {j['status']}")
            continue
        marker = t["marker"]

        def may_create(t=t) -> bool:
            # D21: checked right before tasks.create, so an address suppressed since the reservation
            # (an opt-out, a `suppress` by hand, an erasure before this run) gets no task.
            return conn.execute("SELECT 1 FROM outreach_threads WHERE id = ? AND journalist_id IS NOT NULL",
                                (t["id"],)).fetchone() is not None and not conn.execute(
                "SELECT 1 FROM suppression_list WHERE email = ?",
                ((t["recipient_email"] or "").strip().lower(),)).fetchone()
        try:
            task_key, how = _ensure_task(tb, agent, marker, *dossier(conn, settings, t, marker, today),
                                         may_create=may_create)
        except ApiError as exc:
            # Task Buddy is down: stop here and change nothing else; the next run resumes. The run
            # fails (kind `plan`) even after tasks it opened before the stop (CodeRabbit).
            ledger.outcome("taskbuddy", False)
            ledger.outcome("plan", False)
            ledger.error(f"outreach plan stopped: {exc}")
            print(f"outreach plan: Task Buddy failed, stopping ({exc})")
            return
        ledger.count(how)
        if how == "tasks_blocked":
            conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'blocked' WHERE id = ? "
                         "AND closed_at IS NULL", (now(), t["id"]))
            continue
        if how == "tasks_uncertain":
            # CodeRabbit: a create that could not be confirmed stops the loop and fails the run, even
            # after earlier creates of this run succeeded; the reservation and its marker stay, so
            # the next run finds the task by the marker or creates it.
            ledger.outcome("plan", False)
            ledger.error(f"outreach plan stopped: the task create for {marker} could not be confirmed")
            print("outreach plan: a task create could not be confirmed, stopping")
            return
        ledger.outcome("taskbuddy", True)
        conn.execute("UPDATE outreach_threads SET tb_task_key = ? WHERE id = ?", (task_key, t["id"]))


def _ensure_task(tb, agent: str, marker: str, title: str, body: str,
                 may_create=lambda: True) -> tuple[str | None, str]:
    """The conversation's task key (found by marker, else created) and what happened. A create whose
    answer was lost is looked up again; still not found, the key stays unknown for the next run.
    may_create is checked right before the create: False → (None, "tasks_blocked")."""
    found = tb.find_by_marker(marker)
    if not found:
        if not may_create():
            return None, "tasks_blocked"
        try:
            return tb.create_task(title, body, labels=["outreach"], assignee=agent)["key"], "tasks_created"
        except Uncertain:
            found = tb.find_by_marker(marker)
            if not found:
                return None, "tasks_uncertain"
    _assign_if_new(tb, agent, found)
    return found["task"]["key"], "tasks_found"


def _assign_if_new(tb, agent: str, found: dict) -> None:
    """A found task with no assignee and no draft yet goes to the agent (a create whose answer was
    lost before the assignment)."""
    task = found["task"]
    if not task.get("assignee") and not any(draft_slot(d["path"], task["key"]) for d in found.get("documents") or []):
        tb.update_task(task["key"], assignee=agent)


# -- dossier ----------------------------------------------------------------------------------
def dossier(conn, settings, thread, marker: str, today: date) -> tuple[str, str]:
    """(title, body markdown) of a conversation task. No article text: none is stored. The batch
    is the original one: a merge's "#merged-t<id>" suffix (people.merge) is dropped (V10)."""
    jid, key = thread["journalist_id"], original_batch(thread["batch_key"])
    j = conn.execute("SELECT full_name FROM journalists WHERE id = ?", (jid,)).fetchone()
    outlet = conn.execute("SELECT name, type FROM outlets WHERE id = ?", (thread["outlet_id"],)).fetchone()
    outlet_name = outlet["name"] if outlet else "unknown outlet"
    title = f"Outreach: {j['full_name']} ({outlet_name}) – {key}"
    why = engagement(conn, jid)
    silent = len(_first_messages(conn, jid))
    lines = [
        f"Journalist: {j['full_name']}",
        f"Outlet: {outlet_name}" + (f" ({outlet['type']})" if outlet else ""),
        f"Recipient: {thread['recipient_email']}",
        f"Kind: {'review notice' if thread['kind'] == 'review' else 'pitch'} (batch {key})",
        f"Engagement: engaged, {why}" if why else
        f"Engagement: not engaged (no reply, no article that mentions or links Voltikka; "
        f"{silent} earlier first messages)",
        f"Last contact: {_last_contact(conn, jid)}",
        f"Last outbound angle: {_last_angle(conn, jid)}",
    ]
    since = (today - timedelta(days=60)).isoformat()
    used = conn.execute(
        "SELECT m.at, m.angle FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
        "WHERE t.outlet_id = ? AND m.direction = 'out' AND m.state IN ('sent', 'uncertain') "
        "AND m.angle IS NOT NULL AND m.at >= ? ORDER BY m.at DESC", (thread["outlet_id"], since)).fetchall()
    lines += ["", f"## Angles used for {outlet_name} in the last 60 days"]
    lines += [f"- {u['at'][:10]}: {u['angle']}" for u in used] or ["- none"]
    if thread["kind"] == "review":
        site, month = str(settings.get("outreach.site_url")).rstrip("/"), key.split(":", 1)[1]
        lines += ["", "## Market review", f"Edition: {site}/markkinakatsaus/{month}",
                  f"CSV: {site}/markkinakatsaus/{month}.csv"]
    lines += ["", "## Recent relevant articles"] + (_articles(conn, jid) or ["- none"])
    lines += ["", "Agent: draft this under the Space skill `press-outreach`.", "", marker_line(marker)]
    return title, "\n".join(lines) + "\n"


def _last_contact(conn, journalist_id: int) -> str:
    m = conn.execute(
        "SELECT m.at, m.direction, m.kind, m.angle, t.kind AS thread_kind FROM outreach_messages m "
        "JOIN outreach_threads t ON t.id = m.thread_id WHERE t.journalist_id = ? AND m.state != 'sending' "
        "ORDER BY m.at DESC LIMIT 1", (journalist_id,)).fetchone()
    if not m:
        return "none"
    verb = "sent" if m["direction"] == "out" else "received"
    angle = f", angle: {m['angle']}" if m["angle"] else ""
    return f"{m['at'][:10]}, {verb} {m['kind']} ({m['thread_kind']}){angle}"


def _last_angle(conn, journalist_id: int) -> str:
    """The angle of the newest message we sent this journalist in any conversation (sent or
    uncertain), so the agent does not repeat it (review M23); "none". Seppo's own Gmail messages
    have no Angle line and are passed over."""
    r = conn.execute(
        "SELECT m.angle FROM outreach_messages m JOIN outreach_threads t ON t.id = m.thread_id "
        "WHERE t.journalist_id = ? AND m.direction = 'out' AND m.state IN ('sent', 'uncertain') "
        "AND m.angle IS NOT NULL ORDER BY m.at DESC, m.id DESC LIMIT 1", (journalist_id,)).fetchone()
    return r[0] if r else "none"


def _articles(conn, journalist_id: int, limit: int = 5) -> list[str]:
    """Newest relevant articles. For an outlet that restricts AI use (or a head-only read) only
    title, date and URL, and the agent is told not to fetch the text."""
    out = []
    for a in conn.execute(
            "SELECT a.title, a.published_at, a.canonical_url, a.angles, a.summary_fi, a.llm_scope, o.config "
            "FROM article_authors aa JOIN articles a ON a.id = aa.article_id LEFT JOIN outlets o ON o.id = a.outlet_id "
            "WHERE aa.journalist_id = ? AND a.is_relevant = 1 ORDER BY a.published_at DESC, a.id DESC LIMIT ?",
            (journalist_id, limit)):
        restricted = bool(jload(a["config"], {}).get("ai_restricted")) or a["llm_scope"] == "head"
        out.append(f"- {(a['published_at'] or '')[:10]} \"{a['title']}\" {a['canonical_url']}")
        if restricted:
            out.append("  article text: do not fetch (outlet restricts AI use)")
            continue
        out.append("  article text: may be read")
        if angles := jload(a["angles"], []):
            out.append(f"  angles: {', '.join(angles)}")
        if a["summary_fi"]:
            out.append(f"  summary: {a['summary_fi']}")
    return out
