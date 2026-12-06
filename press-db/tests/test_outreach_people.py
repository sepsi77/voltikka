"""VOL-58 U10: GDPR delete and manual merge of a journalist with outreach conversations."""

from datetime import UTC, datetime, timedelta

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


def _thread(conn, jid, outlet, batch="review:2026-11", task=None, gmail_thread=None, closed=False, state="sent",
            at=None):
    """A conversation with one first message, claimed at `at` (default now; a `sending` claim older
    than 15 minutes is a send in doubt, a younger one a send in flight: V2)."""
    tid = conn.execute(
        "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, tb_task_key, "
        "gmail_thread_id, opened_at, closed_at, close_reason) VALUES (?, ?, 'review', ?, ?, ?, ?, ?, ?, ?)",
        (jid, batch, f"j{jid}@example.fi", outlet, task, gmail_thread, now(), now() if closed else None,
         "no_reply" if closed else None)).lastrowid
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, rfc_message_id, "
                 "gmail_message_id, state, at) VALUES (?, 'out', 'first', 1, 'kulma', ?, ?, ?, ?)",
                 (tid, f"<outreach.{tid}.1.x@voltikka.fi>", f"g{tid}", state, at or now()))
    return tid


def _ago(minutes):
    return (datetime.now(UTC) - timedelta(minutes=minutes)).strftime("%Y-%m-%dT%H:%M:%SZ")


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
    t_open = _thread(conn, jid, outlet, task=open_key, gmail_thread=g1, state="sending", at=_ago(60))
    t_closed = _thread(conn, jid, outlet, batch="pitch:2026-W40", task=closed_key, gmail_thread=g2, closed=True)
    fake_taskbuddy.act("tasks.delete", {"task": closed_key}, "seppo-puusa")   # already gone: not an error

    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert result["outreach_threads_anonymised"] == 2 and result["outreach_tasks_deleted"] == 1
    assert result["gmail_threads_trashed"] == 2
    calls = [c for c in fake_taskbuddy.calls if c.startswith("tasks.")]
    assert calls.index("tasks.update") < calls.index("tasks.delete")   # approved off before anything is deleted
    assert not fake_taskbuddy.tasks
    assert fake_taskbuddy.deleted_titles[1:] == [people.ERASED_TITLE]   # [0]: the task deleted by hand above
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
    # Only the fence (PLT-V-001) is written: it stays for the rerun, and the closed row keeps its reason.
    fence = conn.execute("SELECT erasing_at, close_reason FROM outreach_threads").fetchone()
    assert fence["erasing_at"] and fence["close_reason"] == "deleted"
    assert conn.execute("SELECT 1 FROM contacts WHERE journalist_id = ?", (jid,)).fetchone()
    assert key not in fake_taskbuddy.tasks          # the task was deleted before Gmail failed

    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert (result["outreach_tasks_deleted"], result["gmail_threads_trashed"]) == (0, 1)
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()


def test_a_fenced_person_gets_no_new_first_message(conn, settings):
    """PLT-V-001: while an erasure runs (a conversation fenced), `outreach plan` and `outreach
    send` refuse a first message to the person, so no conversation the erasure does not know of
    starts."""
    from press_db import outreach

    jid, outlet = _journalist(conn)
    tid = _thread(conn, jid, outlet, closed=True)
    conn.execute("UPDATE outreach_messages SET at = '2025-01-01T00:00:00Z'")   # no gap rule in the way
    today = outreach.helsinki_today()
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch", today) is None
    conn.execute("UPDATE outreach_threads SET erasing_at = ? WHERE id = ?", (now(), tid))
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch", today) == \
        "erasure in progress"


def test_merge_moves_conversations_and_keeps_both_rows_of_a_shared_batch(conn):
    keep, outlet = _journalist(conn)
    drop, outlet2 = _journalist(conn, "Maija Meikäläinen 2")
    kept = _thread(conn, keep, outlet, batch="review:2026-11")
    clash = _thread(conn, drop, outlet2, batch="review:2026-11")
    moved = _thread(conn, drop, outlet2, batch="pitch:2026-W49")
    people.merge(conn, keep, drop)
    rows = {r["id"]: (r["journalist_id"], r["batch_key"]) for r in conn.execute("SELECT * FROM outreach_threads")}
    assert rows == {kept: (keep, "review:2026-11"), clash: (keep, f"review:2026-11#merged-t{clash}"),
                    moved: (keep, "pitch:2026-W49")}


def test_a_chained_merge_with_a_reused_journalist_id_keeps_every_conversation(conn):
    """V9: SQLite gives a merged-away journalist's id to the next new journalist. The collision
    suffix is the moved conversation's own id, so a second merge in the same batch never repeats
    the batch key of the first."""
    keep, outlet = _journalist(conn, "Pysyvä Henkilö")
    first, outlet2 = _journalist(conn, "Ensimmäinen Kaksoiskappale")
    kept = _thread(conn, keep, outlet)
    moved1 = _thread(conn, first, outlet2)
    people.merge(conn, keep, first)
    second, outlet3 = _journalist(conn, "Toinen Kaksoiskappale")
    assert second == first                                    # the id was given out again
    moved2 = _thread(conn, second, outlet3)
    people.merge(conn, keep, second)
    rows = {r["id"]: (r["journalist_id"], r["batch_key"]) for r in conn.execute("SELECT * FROM outreach_threads")}
    assert rows == {kept: (keep, "review:2026-11"), moved1: (keep, f"review:2026-11#merged-t{moved1}"),
                    moved2: (keep, f"review:2026-11#merged-t{moved2}")}


# -- pipeline clean-up keeps journalists with a conversation (review M1) ---------------------------
@pytest.mark.parametrize("name, status", [("Maija Meikäläinen", "orphan"), ("SÄHKÖN HINTA", "invalid_name")])
def test_reclassify_never_frees_the_id_of_a_journalist_with_a_conversation(conn, settings, name, status):
    from press_db import outreach, pipeline, scoring
    from press_db.ledger import Ledger

    plain, _ = _journalist(conn, "Ville Virtanen")          # no article, no outreach: still removed
    jid, outlet = _journalist(conn, name)                    # the highest id; no article left
    if status == "invalid_name":
        aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, "
                           "discovered_via, status, is_relevant) VALUES ('electricity_prices', 'https://example.fi/a', "
                           "?, 'Juttu', ?, ?, 'rss', 'enriched', 1)", (outlet, now(), now())).lastrowid
        conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))
    tid = _thread(conn, jid, outlet)

    result = pipeline.reclassify(conn, settings)
    assert result["journalists_removed"] == 1
    assert not conn.execute("SELECT 1 FROM journalists WHERE id = ?", (plain,)).fetchone()
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == status
    assert not conn.execute("SELECT 1 FROM article_authors WHERE journalist_id = ?", (jid,)).fetchone()
    pipeline.reclassify(conn, settings)                      # idempotent
    scoring.run(conn, settings, Ledger(conn, "freshness", None))
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == status

    new, _ = _journalist(conn, "Uusi Toimittaja")
    assert new != jid
    assert conn.execute("SELECT journalist_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == jid
    assert not conn.execute("SELECT 1 FROM outreach_threads WHERE journalist_id = ?", (new,)).fetchone()
    assert outreach.first_message_block(conn, settings, jid, f"j{jid}@example.fi", "pitch",
                                        outreach.helsinki_today()) == f"journalist {status}"


def test_an_orphan_with_new_stories_is_a_journalist_again(conn, settings):
    from press_db import pipeline, scoring
    from press_db.ledger import Ledger

    jid, outlet = _journalist(conn)
    _thread(conn, jid, outlet)
    pipeline.reclassify(conn, settings)
    aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, "
                       "discovered_via, status, is_relevant) VALUES ('electricity_prices', 'https://example.fi/b', ?, "
                       "'Uusi juttu', ?, ?, 'rss', 'enriched', 1)", (outlet, now(), now())).lastrowid
    conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))
    scoring.run(conn, settings, Ledger(conn, "freshness", None))
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == "active"


# -- erasure finds every Gmail thread, lost creates and sends in doubt (review M2) ---------------
def test_erasure_deletes_a_task_whose_create_answer_was_lost(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    from press_db.taskbuddy import marker_line

    jid, outlet = _journalist(conn)
    tid = conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, "
                       "opened_at, marker) VALUES (?, 'pitch:2026-W49', 'pitch', ?, ?, ?, ?)",
                       (jid, f"j{jid}@example.fi", outlet, now(), f"outreach:pitch:2026-W49:{jid}")).lastrowid
    lost = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "x", "labels": ["outreach"],
                                               "body_md": marker_line(f"outreach:pitch:2026-W49:{jid}")},
                              "worker")["task"]["key"]
    with pytest.raises(RuntimeError, match="outreach is not configured"):
        people.delete(conn, jid, "pyyntö")                   # the lookup needs Task Buddy
    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert result["outreach_tasks_deleted"] == 1 and lost not in fake_taskbuddy.tasks
    assert conn.execute("SELECT marker, journalist_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[:] == \
        (None, None)


@pytest.mark.parametrize("state", ["sending", "uncertain"])
def test_erasure_trashes_the_gmail_thread_of_a_send_whose_answer_was_lost(conn, outreach_settings, fake_taskbuddy,
                                                                         fake_gmail, state):
    from email.message import EmailMessage

    jid, outlet = _journalist(conn)
    tid = _thread(conn, jid, outlet, state=state, at=_ago(60))
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    conn.execute("UPDATE outreach_messages SET gmail_message_id = NULL WHERE thread_id = ?", (tid,))
    msg = EmailMessage()                                     # Gmail took the send; press.db never heard back
    msg["From"], msg["To"], msg["Subject"], msg["Message-ID"] = "outreach@voltikka.fi", f"j{jid}@example.fi", "Hei", rfc
    msg.set_content("Viesti")
    sent = fake_gmail.deliver(msg, labels=("SENT",))
    other = _gmail_thread(fake_gmail)                        # someone else's mail stays
    with pytest.raises(RuntimeError, match="outreach is not configured"):
        people.delete(conn, jid, "pyyntö")                   # the lookup needs Gmail
    result = people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert result["gmail_threads_trashed"] == 1
    assert "TRASH" in fake_gmail.messages[sent]["labelIds"]
    assert "TRASH" not in fake_gmail.messages[other]["labelIds"]


def test_the_address_sweep_leaves_a_shared_desk_address_alone(conn, outreach_settings, fake_taskbuddy, fake_gmail):
    """A desk address another journalist also has is not swept: its threads belong to other people.
    The person's own address is swept."""
    jid, outlet = _journalist(conn)
    other, _ = _journalist(conn, "Ville Muu")
    for person in (jid, other):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (?, 'email', 'toimitus@example.fi', 'found_on_page', 'https://example.fi', ?)",
                     (person, now()))
    _thread(conn, jid, outlet, task=_task(fake_taskbuddy), gmail_thread=_gmail_thread(fake_gmail))
    desk = fake_gmail.new_message("toimitus@example.fi", "Lehdistötiedote", "Ville Muun asia")
    own = fake_gmail.new_message(f"j{jid}@example.fi", "Hei", "Myöhäinen viesti")

    people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert "TRASH" not in fake_gmail.messages[desk]["labelIds"]
    assert "TRASH" in fake_gmail.messages[own]["labelIds"]


def test_a_person_without_conversations_is_fenced_from_new_ones_during_erasure(conn, outreach_settings,
                                                                               fake_taskbuddy, fake_gmail):
    """No conversation row to fence: the person's status leaves `active`, so `outreach plan` opens no
    conversation while the erasure is under way (it stays so after a failed run)."""
    from datetime import date

    from press_db import outreach
    jid, _ = _journalist(conn)
    fake_gmail.new_message(f"j{jid}@example.fi", "Hei", "Viesti ilman keskustelua")
    fake_gmail.fail_next("trash", 1, 403)
    with pytest.raises(ApiError):
        people.delete(conn, jid, "pyyntö", tb=TaskBuddy(outreach_settings), gmail=Gmail(outreach_settings))
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == "erasing"
    assert outreach.first_message_block(conn, outreach_settings, jid, f"j{jid}@example.fi", "review",
                                        date(2026, 12, 7)) is not None
