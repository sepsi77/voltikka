"""VOL-58 U10: GDPR delete and manual merge of a journalist with outreach conversations."""

import pytest

from press_db import people
from press_db.apis import ApiError
from press_db.db import now
from press_db.mail import Gmail
from press_db.taskbuddy import TaskBuddy


def _journalist(conn, name="Maija Meikäläinen"):
    outlet = conn.execute("INSERT INTO outlets (key, name, type) VALUES (?, ?, 'regional')",
                          (name.lower().replace(" ", "-"), f"Outlet {name}")).lastrowid
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status) VALUES (?, ?, ?, "
                       "'active')", (name, name.lower(), outlet)).lastrowid
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', ?, 'verified', 'https://example.fi', ?)", (jid, f"j{jid}@example.fi", now()))
    return jid, outlet


def _thread(conn, jid, outlet, batch="review:2026-11", task=None, gmail_thread=None, closed=False, state="sent"):
    tid = conn.execute(
        "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, tb_task_key, "
        "gmail_thread_id, opened_at, closed_at, close_reason) VALUES (?, ?, 'review', ?, ?, ?, ?, ?, ?, ?)",
        (jid, batch, f"j{jid}@example.fi", outlet, task, gmail_thread, now(), now() if closed else None,
         "no_reply" if closed else None)).lastrowid
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, rfc_message_id, "
                 "gmail_message_id, state, at) VALUES (?, 'out', 'first', 1, 'kulma', ?, ?, ?, ?)",
                 (tid, f"<outreach.{tid}.1.x@voltikka.fi>", f"g{tid}", state, now()))
    return tid


def _task(fake_taskbuddy, approved=True):
    key = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "Outreach: x", "body_md": "x",
                                              "labels": ["outreach"]}, "press-outreach")["task"]["key"]
    if approved:
        fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"]}, "seppo-puusa")
    return key


def _gmail_thread(fake_gmail):
    return fake_gmail.messages[fake_gmail.new_message("j@example.fi", "Hei", "Viesti")]["threadId"]


def test_delete_without_outreach_configuration_refuses_and_changes_nothing(conn):
    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet, task="VOL-1")
    with pytest.raises(RuntimeError, match="outreach is not configured"):
        people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert conn.execute("SELECT journalist_id, tb_task_key FROM outreach_threads").fetchone()[:] == (jid, "VOL-1")
    # A person with only local outreach rows (no task, no Gmail thread yet) is deleted without clients.
    other, outlet2 = _journalist(conn, "Matti Mallikas")
    _thread(conn, other, outlet2)
    assert people.delete(conn, other, "pyyntö")["outreach_threads_anonymised"] == 1


def test_delete_cancels_deletes_and_trashes_then_anonymises(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    jid, outlet = _journalist(conn)
    open_key, closed_key = _task(fake_taskbuddy), _task(fake_taskbuddy, approved=False)
    g1, g2 = _gmail_thread(fake_gmail), _gmail_thread(fake_gmail)
    t_open = _thread(conn, jid, outlet, task=open_key, gmail_thread=g1, state="sending")
    t_closed = _thread(conn, jid, outlet, batch="pitch:2026-W40", task=closed_key, gmail_thread=g2, closed=True)
    fake_taskbuddy.act("tasks.delete", {"task": closed_key}, "seppo-puusa")   # already gone: not an error

    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert result["outreach_threads_anonymised"] == 2 and result["outreach_tasks_deleted"] == 1
    assert result["gmail_threads_trashed"] == 2
    calls = [c for c in fake_taskbuddy.calls if c.startswith("tasks.")]
    assert calls.index("tasks.update") < calls.index("tasks.delete")   # approved off before anything is deleted
    assert not fake_taskbuddy.tasks
    assert all("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())

    rows = {r["id"]: r for r in conn.execute("SELECT * FROM outreach_threads")}
    for tid in (t_open, t_closed):
        r = rows[tid]
        assert (r["journalist_id"], r["recipient_email"], r["tb_task_key"], r["gmail_thread_id"]) == (None,) * 4
        assert r["outlet_id"] == outlet and r["closed_at"]
    assert rows[t_open]["close_reason"] == "deleted" and rows[t_closed]["close_reason"] == "no_reply"
    assert rows[t_closed]["batch_key"] == "pitch:2026-W40"
    msgs = {r["thread_id"]: r for r in conn.execute("SELECT * FROM outreach_messages")}
    assert msgs[t_open]["state"] == "uncertain" and msgs[t_closed]["state"] == "sent"
    assert all((m["rfc_message_id"], m["gmail_message_id"], m["angle"]) == (None, None, None) for m in msgs.values())
    assert all((m["direction"], m["kind"], m["draft_slot"]) == ("out", "first", 1) for m in msgs.values())


def test_a_service_failure_leaves_press_db_unchanged_and_a_rerun_finishes(conn, outreach_settings, fake_taskbuddy,
                                                                         fake_gmail):
    jid, outlet = _journalist(conn)
    key, g1 = _task(fake_taskbuddy), _gmail_thread(fake_gmail)
    _thread(conn, jid, outlet, task=key, gmail_thread=g1)
    fake_gmail.fail_next("trash", 1, 403)
    with pytest.raises(ApiError):
        people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert conn.execute("SELECT journalist_id, tb_task_key FROM outreach_threads").fetchone()[:] == (jid, key)
    assert conn.execute("SELECT 1 FROM contacts WHERE journalist_id = ?", (jid,)).fetchone()
    assert key not in fake_taskbuddy.tasks          # the task was deleted before Gmail failed

    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert (result["outreach_tasks_deleted"], result["gmail_threads_trashed"]) == (0, 1)
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()


def test_merge_moves_conversations_and_keeps_both_rows_of_a_shared_batch(conn):
    keep, outlet = _journalist(conn)
    drop, outlet2 = _journalist(conn, "Maija Meikäläinen 2")
    kept = _thread(conn, keep, outlet, batch="review:2026-11")
    clash = _thread(conn, drop, outlet2, batch="review:2026-11")
    moved = _thread(conn, drop, outlet2, batch="pitch:2026-W49")
    people.merge(conn, keep, drop)
    rows = {r["id"]: (r["journalist_id"], r["batch_key"]) for r in conn.execute("SELECT * FROM outreach_threads")}
    assert rows == {kept: (keep, "review:2026-11"), clash: (keep, f"review:2026-11#merged-{drop}"),
                    moved: (keep, "pitch:2026-W49")}
