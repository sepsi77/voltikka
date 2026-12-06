"""VOL-58 U6: `outreach send`, on a real SQLite press.db with the fake Gmail and Task Buddy servers."""

import re
from datetime import UTC, datetime, timedelta

from conftest import write_settings
from press_db import cli, outreach_mail
from press_db.config import load_settings
from press_db.db import now as db_now
from press_db.ledger import Ledger
from press_db.mail import Gmail
from press_db.taskbuddy import TaskBuddy

NOW = datetime(2026, 12, 7, 8, 0, tzinfo=UTC)     # Monday 10:00 Helsinki, ISO week 50
PRIVACY = "https://voltikka.fi/tietosuoja#toimittajat"
FOOTER = f"Jos et halua näitä viestejä, vastaa \"ei kiitos\". Tietosuoja: {PRIVACY}"
SUBJECT = "Sähkösopimusten hinnat marraskuussa"


def _ts(at: datetime) -> str:
    return at.strftime("%Y-%m-%dT%H:%M:%SZ")


def _outlet(conn, key):
    return conn.execute("INSERT INTO outlets (key, name, type) VALUES (?, ?, 'regional')",
                        (key, f"Outlet {key}")).lastrowid


def _conversation(conn, fake_taskbuddy, name="Maija Meikäläinen", outlet=None, kind="review",
                  batch="review:2026-11", email=None):
    """An active journalist with a verified address, an open thread and its task (assigned to the agent)."""
    outlet = outlet or _outlet(conn, name.lower().replace(" ", "-"))
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status) "
                       "VALUES (?, ?, ?, 'active')", (name, name.lower(), outlet)).lastrowid
    email = email or f"j{jid}@example.fi"
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', ?, 'verified', 'https://example.fi', ?)", (jid, email, db_now()))
    task = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": f"Outreach: {name}", "body_md": "x",
                                               "labels": ["outreach"], "assignee": "press-outreach"}, "press-outreach")
    key = task["task"]["key"]
    tid = conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, "
                       "tb_task_key, opened_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
                       (jid, batch, kind, email, outlet, key, _ts(NOW - timedelta(days=1)))).lastrowid
    return tid, key, jid, email


def _draft(fake_taskbuddy, key, body=None, subject=SUBJECT, angle="hintojen lasku", approve=True):
    """The agent writes the next draft and hands the task to Seppo, who approves it."""
    slot = fake_taskbuddy.write_draft(key, subject, angle, body or f"Hei,\n\nmarkkinakatsaus on julkaistu.\n\n{FOOTER}\n")
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "press-outreach")
    if approve:
        _approve(fake_taskbuddy, key)
    return slot


def _approve(fake_taskbuddy, key):
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"]}, "seppo-puusa")


def _send(conn, settings, at=NOW):
    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(conn, settings, ledger, TaskBuddy(settings), Gmail(settings), now=at)
    ledger.finish("failed" if ledger.all_failed() else "ok")
    return ledger


def _out(conn, tid):
    return conn.execute("SELECT * FROM outreach_messages WHERE thread_id = ? AND direction = 'out' ORDER BY id",
                        (tid,)).fetchall()


def _comments(fake_taskbuddy, key):
    return [c["body_md"] for c in fake_taskbuddy.task(key)["comments"]]


def _text(msg) -> str:
    return msg.get_body(("plain",)).get_content().replace("\r\n", "\n")


# -- happy path ------------------------------------------------------------------------------
def test_the_draft_seppo_edited_is_sent_once_with_our_headers_and_ids_recorded(conn, outreach_settings, fake_gmail,
                                                                              fake_taskbuddy):
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key, approve=False)
    edited = f"Hei Maija,\n\nSepon muokkaama teksti: hinnat laskivat.\n\n{FOOTER}\n"
    fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md",
                                      "body_md": f"Subject: {SUBJECT} (muokattu)\nAngle: lasku\n\n{edited}"},
                       "seppo-puusa")
    _approve(fake_taskbuddy, key)

    ledger = _send(conn, outreach_settings)
    assert ledger.counts["sent: first"] == 1
    [msg] = fake_gmail.sent()
    assert _text(msg) == edited
    assert msg["Subject"] == f"{SUBJECT} (muokattu)" and msg["To"] == email
    assert msg["From"].addresses[0].display_name == "Seppo Puusa, Voltikka"
    assert msg["From"].addresses[0].addr_spec == "outreach@voltikka.fi"
    assert re.fullmatch(rf"<outreach\.{tid}\.1\.[0-9a-f]{{16}}@voltikka\.fi>", msg["Message-ID"])
    assert msg["In-Reply-To"] is None and msg["References"] is None

    [row] = _out(conn, tid)
    gmail_id = next(iter(fake_gmail.messages))
    assert (row["kind"], row["draft_slot"], row["angle"], row["state"]) == ("first", 1, "lasku", "sent")
    assert row["rfc_message_id"] == msg["Message-ID"] and row["gmail_message_id"] == gmail_id
    assert conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == \
        fake_gmail.messages[gmail_id]["threadId"] == row["gmail_thread_id"]
    task = fake_taskbuddy.task(key)
    assert task["labels"] == ["outreach"] and task["status"] == "waiting"
    assert task["waiting_on"] == "journalist reply"
    assert _comments(fake_taskbuddy, key) == ["Sent first (draft-1) 2026-12-07T08:00:00Z"]

    # Approved again by mistake: the slot is claimed, nothing goes out twice.
    _approve(fake_taskbuddy, key)
    _send(conn, outreach_settings, NOW + timedelta(hours=4))
    _send(conn, outreach_settings, NOW + timedelta(hours=8))
    assert fake_gmail.count("send") == 1 and len(_out(conn, tid)) == 1
    assert "approved" not in fake_taskbuddy.task(key)["labels"]


def test_follow_up_and_answer_thread_in_gmail_and_a_second_follow_up_is_refused(conn, outreach_settings, fake_gmail,
                                                                              fake_taskbuddy):
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    first = fake_gmail.sent()[0]

    _draft(fake_taskbuddy, key, body="Hei,\n\npalaan vielä katsaukseen.\n")
    _send(conn, outreach_settings, NOW + timedelta(days=7))
    follow = fake_gmail.sent()[1]
    assert follow["Subject"] == f"Re: {SUBJECT}"
    assert follow["In-Reply-To"] == first["Message-ID"] and follow["References"] == first["Message-ID"]
    gmail_thread = conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0]
    assert [m["threadId"] for m in fake_gmail.messages.values()] == [gmail_thread] * 2
    assert [r["kind"] for r in _out(conn, tid)] == ["first", "follow_up"]
    assert _comments(fake_taskbuddy, key)[-1] == "Sent follow_up (draft-2) 2026-12-14T08:00:00Z"

    _draft(fake_taskbuddy, key, body="Hei,\n\nvielä kerran.\n")
    ledger = _send(conn, outreach_settings, NOW + timedelta(days=8))
    assert ledger.counts["not sent: second follow-up"] == 1
    assert fake_gmail.count("send") == 2 and len(_out(conn, tid)) == 2
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    assert "second follow-up" in _comments(fake_taskbuddy, key)[-1]

    # The journalist answers from another address (sync, U7, records it); the answer goes to the
    # pinned address (D7) in the same Gmail thread, replying to their message.
    reply_id = fake_gmail.reply(gmail_thread, "maija.private@example.com", "Kiitos, kerro lisää.")
    reply = fake_gmail.parsed(reply_id)
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, rfc_message_id, gmail_message_id, "
                 "state, at) VALUES (?, 'in', 'reply', ?, ?, 'received', ?)",
                 (tid, reply["Message-ID"], reply_id, _ts(NOW + timedelta(days=9))))
    _draft(fake_taskbuddy, key, subject=f"Re: {SUBJECT}", body="Hei,\n\ntässä lisää.\n")
    _send(conn, outreach_settings, NOW + timedelta(days=10))
    answer = fake_gmail.sent()[2]
    assert answer["To"] == email and answer["Subject"] == f"Re: {SUBJECT}"
    assert answer["In-Reply-To"] == reply["Message-ID"]
    assert answer["References"] == " ".join([first["Message-ID"], follow["Message-ID"], reply["Message-ID"]])
    assert len(fake_gmail.thread(gmail_thread)) == 4
    assert [r["kind"] for r in _out(conn, tid)] == ["first", "follow_up", "answer"]
    assert _out(conn, tid)[-1]["draft_slot"] == 4


# -- defer rules ------------------------------------------------------------------------------
def test_outlet_week_defers_a_first_message_once_commented_and_it_sends_next_week(conn, outreach_settings,
                                                                                  fake_gmail, fake_taskbuddy):
    outlet = _outlet(conn, "shared")
    t1, k1, _, _ = _conversation(conn, fake_taskbuddy, "Anna A", outlet)
    t2, k2, _, _ = _conversation(conn, fake_taskbuddy, "Bertta B", outlet)
    _draft(fake_taskbuddy, k1)
    _draft(fake_taskbuddy, k2)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["sent: first"] == 1 and ledger.counts["deferred"] == 1
    assert [r["state"] for r in _out(conn, t1)] == ["sent"] and _out(conn, t2) == []
    deferred = [c for c in _comments(fake_taskbuddy, k2) if c.startswith("Deferred (draft-1):")]
    assert deferred == ["Deferred (draft-1): the outlet already had 1 first message(s) in ISO week 2026-W50; "
                        "it sends on a later run."]
    assert "approved" in fake_taskbuddy.task(k2)["labels"]

    _send(conn, outreach_settings, NOW + timedelta(days=3))          # Thursday, same week: still deferred
    assert len(_comments(fake_taskbuddy, k2)) == 1 and fake_gmail.count("send") == 1
    _send(conn, outreach_settings, NOW + timedelta(days=7))          # next ISO week
    assert [r["state"] for r in _out(conn, t2)] == ["sent"] and fake_gmail.count("send") == 2
    assert len([c for c in _comments(fake_taskbuddy, k2) if c.startswith("Deferred")]) == 1


def test_daily_cap_defers_and_the_rest_send_the_next_day(conn, fake_gmail, fake_taskbuddy, outreach_settings,
                                                         tmp_path):
    capped = load_settings(write_settings(tmp_path, "cap.yaml", (
        "outreach:\n  daily_send_cap: 2\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    convs = [_conversation(conn, fake_taskbuddy, f"Toimittaja {i}") for i in range(3)]
    for _, key, _, _ in convs:
        _draft(fake_taskbuddy, key)
    ledger = _send(conn, capped)
    assert ledger.counts["sent: first"] == 2 and ledger.counts["deferred"] == 1
    last_key = convs[2][1]
    assert _comments(fake_taskbuddy, last_key) == [
        "Deferred (draft-1): the daily cap of 2 sends is reached for 2026-12-07; it sends on a later run."]
    _send(conn, capped, NOW + timedelta(hours=5))
    assert fake_gmail.count("send") == 2 and len(_comments(fake_taskbuddy, last_key)) == 1
    # 23:30 Helsinki is still the same day; 00:30 the next day is not.
    _send(conn, capped, datetime(2026, 12, 7, 21, 30, tzinfo=UTC))
    assert fake_gmail.count("send") == 2
    _send(conn, capped, datetime(2026, 12, 7, 22, 30, tzinfo=UTC))
    assert fake_gmail.count("send") == 3 and [r["state"] for r in _out(conn, convs[2][0])] == ["sent"]


# -- refusals ---------------------------------------------------------------------------------
def test_a_block_rule_found_at_send_time_closes_the_conversation_unsent(conn, outreach_settings, fake_gmail,
                                                                        fake_taskbuddy):
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'request', ?)", (email, db_now()))
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["not sent: blocked"] == 1
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []
    assert _comments(fake_taskbuddy, key) == ["Not sent: email suppressed. The conversation is closed."]
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and task["status"] == "done"
    thread = conn.execute("SELECT closed_at, close_reason FROM outreach_threads WHERE id = ?", (tid,)).fetchone()
    assert thread["closed_at"] and thread["close_reason"] == "blocked"


def test_a_first_message_without_the_privacy_link_is_not_sent(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body="Hei,\n\nei tietosuojalinkkiä.\n")
    _send(conn, outreach_settings)
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []
    assert PRIVACY in _comments(fake_taskbuddy, key)[0]
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    assert conn.execute("SELECT closed_at FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] is None
    # A fixed draft sends.
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    assert [r["draft_slot"] for r in _out(conn, tid)] == [2]


def test_a_malformed_draft_or_a_closed_conversation_sends_nothing(conn, outreach_settings, fake_gmail,
                                                                  fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md", "body_md": "Hei,\n\nei otsikkoa.\n"},
                       "press-outreach")
    _approve(fake_taskbuddy, key)
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "seppo-puusa")
    _send(conn, outreach_settings)
    assert "draft-1 is malformed (the first line is not Subject:)" in _comments(fake_taskbuddy, key)[0]

    conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'opt_out' WHERE id = ?", (db_now(), tid))
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    assert _comments(fake_taskbuddy, key)[-1] == "Not sent: the conversation is closed (opt_out)."
    assert fake_gmail.count("send") == 0 and "approved" not in fake_taskbuddy.task(key)["labels"]


def test_gmail_refusing_the_message_releases_the_claim(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.fail_next("send", 1, 400)
    _send(conn, outreach_settings)
    assert _out(conn, tid) == [] and fake_gmail.sent() == []
    assert _comments(fake_taskbuddy, key)[-1].startswith("Not sent: Gmail refused draft-1 (Gmail send: HTTP 400")
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    _approve(fake_taskbuddy, key)                 # nothing was sent, so approving again sends it
    _send(conn, outreach_settings)
    assert len(fake_gmail.sent()) == 1 and _out(conn, tid)[0]["state"] == "sent"


def test_gmail_down_keeps_the_approval_for_the_next_run(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.fail_next("send", Gmail.attempts, 429)
    ledger = _send(conn, outreach_settings)
    assert ledger.all_failed() == ["gmail"] and _out(conn, tid) == []
    assert "approved" in fake_taskbuddy.task(key)["labels"] and _comments(fake_taskbuddy, key) == []
    _send(conn, outreach_settings)
    assert len(fake_gmail.sent()) == 1


# -- lost runs --------------------------------------------------------------------------------
def test_a_send_whose_answer_was_lost_is_found_by_message_id_and_never_sent_twice(conn, outreach_settings,
                                                                                 fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.lose_next_response("send")
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["send uncertain"] == 1
    [row] = _out(conn, tid)
    assert row["state"] == "sending" and row["gmail_message_id"] is None
    assert "approved" in fake_taskbuddy.task(key)["labels"]

    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert ledger.counts["recovered: sent"] == 1
    [row] = _out(conn, tid)
    [gmail_id] = fake_gmail.messages
    assert row["state"] == "sent" and row["gmail_message_id"] == gmail_id
    assert conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == \
        fake_gmail.messages[gmail_id]["threadId"] == row["gmail_thread_id"]
    assert fake_gmail.count("send") == 1 and len(fake_gmail.sent()) == 1
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and task["waiting_on"] == "journalist reply"
    assert _comments(fake_taskbuddy, key) == ["Sent first (draft-1) 2026-12-07T08:00:00Z"]


def test_a_send_gmail_does_not_have_becomes_uncertain_and_waits_on_seppo(conn, outreach_settings, fake_gmail,
                                                                         fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.fail_next("send", 1, 503)          # a 5xx on send: unknown, never retried
    _send(conn, outreach_settings)
    assert _out(conn, tid)[0]["state"] == "sending" and fake_gmail.count("send") == 1

    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert ledger.counts["recovered: uncertain"] == 1
    [row] = _out(conn, tid)
    assert row["state"] == "uncertain"
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and task["status"] == "waiting"
    assert task["waiting_on"] == "Seppo: check in Gmail whether draft-1 was sent"
    assert task["assignee"]["handle"] == "seppo-puusa"
    assert _comments(fake_taskbuddy, key)[0].startswith(f"Not confirmed (draft-1): Gmail has no message with "
                                                        f"Message-ID {row['rfc_message_id']}")
    # It counts: the next draft on this thread is a follow-up, and nothing of draft-1 is sent again.
    _approve(fake_taskbuddy, key)
    _send(conn, outreach_settings, NOW + timedelta(hours=8))
    assert fake_gmail.count("send") == 1 and len(_comments(fake_taskbuddy, key)) == 1
    _draft(fake_taskbuddy, key, body="Hei,\n\npalaan asiaan.\n")
    _send(conn, outreach_settings, NOW + timedelta(days=7))
    assert [r["kind"] for r in _out(conn, tid)] == ["first", "follow_up"]


def test_task_buddy_failing_after_the_send_is_finished_by_the_next_run(conn, outreach_settings, fake_gmail,
                                                                       fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_taskbuddy.lose_next_response("tasks.comment")     # the comment is posted, the answer lost
    ledger = _send(conn, outreach_settings)
    assert ledger.outcomes["taskbuddy"][1] == 1 and ledger.counts["sent: first"] == 1
    assert _out(conn, tid)[0]["state"] == "sent"
    assert "approved" in fake_taskbuddy.task(key)["labels"]

    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert ledger.counts["finished"] == 1
    assert fake_gmail.count("send") == 1
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and task["status"] == "waiting"
    assert _comments(fake_taskbuddy, key) == ["Sent first (draft-1) 2026-12-07T08:00:00Z"]   # not twice


def test_follow_up_and_answer_are_refused_for_a_suppressed_or_invalid_address(conn, outreach_settings, fake_gmail,
                                                                             fake_taskbuddy):
    from press_db import contacts

    tid, key, _, email = _conversation(conn, fake_taskbuddy, name="Kielletty Osoite")
    tid2, key2, _, email2 = _conversation(conn, fake_taskbuddy, name="Kimmonnut Osoite")
    _draft(fake_taskbuddy, key)
    _draft(fake_taskbuddy, key2)
    _send(conn, outreach_settings)                                      # two outlets: both first messages go
    assert fake_gmail.count("send") == 2
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'by hand', ?)", (email, db_now()))
    contacts.record_check(conn, email2, "invalid", "bounced", "test", "manual")
    _draft(fake_taskbuddy, key, body="Hei,\n\npalaan vielä.\n")      # approved follow-ups (D12)
    _draft(fake_taskbuddy, key2, body="Hei,\n\npalaan vielä.\n")

    ledger = _send(conn, outreach_settings, NOW + timedelta(days=8))
    assert fake_gmail.count("send") == 2
    assert ledger.counts["not sent: address opt_out"] == 1 and ledger.counts["not sent: address bounce"] == 1
    for t, k, reason, why in ((tid, key, "opt_out", f"{email} is on the suppression list"),
                              (tid2, key2, "bounce", f"{email2} is invalid (bounced or failed a check)")):
        assert conn.execute("SELECT close_reason FROM outreach_threads WHERE id = ?", (t,)).fetchone()[0] == reason
        task = fake_taskbuddy.task(k)
        assert task["status"] == "done" and "approved" not in task["labels"]
        assert _comments(fake_taskbuddy, k)[-1] == f"Not sent: {why}. The conversation is closed."
        assert [r["kind"] for r in _out(conn, t)] == ["first"]


# -- declined, CLI ----------------------------------------------------------------------------
def test_the_declined_label_closes_the_conversation(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy, kind="pitch", batch="pitch:2026-W50")
    fake_taskbuddy.act("tasks.comment", {"task": key, "body_md": "No checkable hook."}, "press-outreach")
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["declined"], "assignee": "seppo-puusa"},
                       "press-outreach")
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["declined: closed"] == 1
    thread = conn.execute("SELECT closed_at, close_reason FROM outreach_threads WHERE id = ?", (tid,)).fetchone()
    assert thread["closed_at"] == "2026-12-07T08:00:00Z" and thread["close_reason"] == "declined"
    assert fake_taskbuddy.task(key)["status"] == "done" and fake_gmail.count("send") == 0
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert "declined: closed" not in ledger.counts                     # done tasks are not listed again


def test_cli_send_runs_the_job(conn, outreach_settings, fake_gmail, fake_taskbuddy, capsys):
    _, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "send"]) == 0
    assert "outreach_send: ok" in capsys.readouterr().out
    assert len(fake_gmail.sent()) == 1
    run = conn.execute("SELECT job, status FROM runs ORDER BY id DESC LIMIT 1").fetchone()
    assert tuple(run) == ("outreach_send", "ok")


def test_not_configured_send_is_skipped_with_exit_0(settings, capsys):
    assert cli.main(["--settings", str(settings.path), "outreach", "send"]) == 0
    assert capsys.readouterr().out.startswith("outreach send: skipped (not configured: OUTREACH_GMAIL_CLIENT_ID,")
    assert not settings.database.exists()
