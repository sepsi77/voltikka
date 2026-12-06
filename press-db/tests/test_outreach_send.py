"""VOL-58 U6: `outreach send`, on a real SQLite press.db with the fake Gmail and Task Buddy servers."""

import re
from datetime import UTC, datetime, timedelta

import pytest
from conftest import write_settings
from press_db import cli, outreach_mail, outreach_sync, people
from press_db.config import load_settings
from press_db.db import now as db_now
from press_db.ledger import Ledger
from press_db.mail import Gmail
from press_db.taskbuddy import TaskBuddy

NOW = datetime(2026, 12, 7, 8, 0, tzinfo=UTC)     # Monday 10:00 Helsinki, ISO week 50
PRIVACY = "https://voltikka.fi/tietosuoja#toimittajat"
FOOTER = f"Jos et halua jatkossa viestejä Voltikalta, vastaa ”ei kiitos”. Näin käsittelemme tietojasi: {PRIVACY}"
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
    assert msg["From"].addresses[0].display_name == "Seppo Puusa | Voltikka"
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

    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä katsaukseen.\n\n{FOOTER}\n")
    _send(conn, outreach_settings, NOW + timedelta(days=7))
    follow = fake_gmail.sent()[1]
    assert follow["Subject"] == f"Re: {SUBJECT}"
    assert follow["In-Reply-To"] == first["Message-ID"] and follow["References"] == first["Message-ID"]
    gmail_thread = conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0]
    assert [m["threadId"] for m in fake_gmail.messages.values()] == [gmail_thread] * 2
    assert [r["kind"] for r in _out(conn, tid)] == ["first", "follow_up"]
    assert _comments(fake_taskbuddy, key)[-1] == "Sent follow_up (draft-2) 2026-12-14T08:00:00Z"

    _draft(fake_taskbuddy, key, body=f"Hei,\n\nvielä kerran.\n\n{FOOTER}\n")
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
                 "gmail_thread_id, state, at) VALUES (?, 'in', 'reply', ?, ?, ?, 'received', ?)",
                 (tid, reply["Message-ID"], reply_id, gmail_thread, _ts(NOW + timedelta(days=9))))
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


@pytest.mark.parametrize("subject", ["Hinnat marraskuussa", "Hinnat\rmarraskuussa", "Hinnat\x85marraskuussa"])
def test_a_subject_the_composer_rejects_is_refused_before_the_claim(conn, outreach_settings, fake_gmail,
                                                                    fake_taskbuddy, subject):
    # CodeRabbit round 4: parse_draft lets these through and the composer raises; nothing may be
    # claimed (a claim left `sending` would be called uncertain by the next run), and the run goes on.
    bad_tid, bad_key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, bad_key, subject=subject)
    ok_tid, ok_key, _, _ = _conversation(conn, fake_taskbuddy, name="Matti Toinen")
    _draft(fake_taskbuddy, ok_key)
    _send(conn, outreach_settings)
    assert _out(conn, bad_tid) == []
    assert _comments(fake_taskbuddy, bad_key)[-1].startswith("Not sent: draft-1 could not be composed (")
    assert "approved" not in fake_taskbuddy.task(bad_key)["labels"]
    assert len(fake_gmail.sent()) == 1 and _out(conn, ok_tid)[0]["state"] == "sent"
    _send(conn, outreach_settings, at=NOW + timedelta(hours=4))   # no recovery finds anything to call uncertain
    assert _out(conn, bad_tid) == [] and not any("uncertain" in c for c in _comments(fake_taskbuddy, bad_key))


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
    assert ledger.all_failed() == ["gmail", "send"] and _out(conn, tid) == []   # a stopped run fails (M17)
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
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan asiaan.\n\n{FOOTER}\n")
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
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")      # approved follow-ups (D12)
    _draft(fake_taskbuddy, key2, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")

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


# -- review fixes F1b (M3, M5, M13, M15, M17, M22, M26, M27, M29) ------------------------------

def _sync(conn, settings, at):
    ledger = Ledger(conn, "outreach_sync", None)
    outreach_sync.sync(conn, settings, ledger, TaskBuddy(settings), Gmail(settings), now=at)
    ledger.finish("failed" if ledger.all_failed() else "ok")
    conn.execute("UPDATE runs SET started_at = ? WHERE id = ?", (_ts(at), ledger.run_id))
    return ledger


def _gthread(conn, tid):
    return conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0]


@pytest.mark.parametrize("change, skipped", [
    ("unlabel", "skipped: approval removed"),
    ("reassign", "skipped: reassigned"),
])
def test_an_approval_that_changed_after_the_list_sends_nothing(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                               monkeypatch, change, skipped):
    """M13/M26: the task is read again right before the claim; the change happens between the
    list of approved tasks and the claim (here: while the draft document is read)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    get_doc = TaskBuddy.get_doc

    def get_doc_then_change(self, task_key, path):
        doc = get_doc(self, task_key, path)
        if change == "unlabel":
            fake_taskbuddy.act("tasks.update", {"task": key, "remove_labels": ["approved"]}, "seppo-puusa")
        else:
            fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach"}, "seppo-puusa")
        return doc

    monkeypatch.setattr(TaskBuddy, "get_doc", get_doc_then_change)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts[skipped] == 1 and "sent: first" not in ledger.counts
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []
    assert _comments(fake_taskbuddy, key) == []                          # a skip, not a refusal


def test_a_claim_another_run_changed_meanwhile_is_not_trashed(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                              monkeypatch):
    """Only an erasure makes the send trash its thread: when another run's recovery set the live
    claim `uncertain` while Gmail took it, the sent mail stays (that run asks Seppo to check)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    send = Gmail.send

    def recovered_meanwhile(self, raw, thread_id=None):
        conn.execute("UPDATE outreach_messages SET state = 'uncertain' WHERE thread_id = ?", (tid,))
        return send(self, raw, thread_id)

    monkeypatch.setattr(Gmail, "send", recovered_meanwhile)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["sent; claim changed meanwhile"] == 1 and fake_gmail.count("trash") == 0
    assert not any("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())


@pytest.mark.parametrize("change", ["newer draft", "draft edited"])
def test_a_draft_that_changed_after_the_approval_needs_a_new_approval(conn, outreach_settings, fake_gmail,
                                                                       fake_taskbuddy, monkeypatch, change):
    """V1 (D18): the approval is for the draft slot and revision read before the claim. A newer
    draft-2, or an edit of draft-1, between that read and the claim sends nothing, now or on the
    next run: `approved` is removed with one comment, and only a new approval sends the new text."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    get_doc = TaskBuddy.get_doc
    changed = []

    def get_doc_then_change(self, task_key, path):
        doc = get_doc(self, task_key, path)
        if not changed:                                                  # once, after the first read
            changed.append(path)
            if change == "newer draft":
                fake_taskbuddy.write_draft(key, SUBJECT, "uusi kulma", f"Hei,\n\nuusi versio.\n\n{FOOTER}\n")
            else:
                fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md", "body_md":
                                   f"Subject: {SUBJECT}\nAngle: uusi kulma\n\nHei,\n\nuusi versio.\n\n{FOOTER}\n"},
                                   "press-outreach")
        return doc

    monkeypatch.setattr(TaskBuddy, "get_doc", get_doc_then_change)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts[f"approval removed: {change}"] == 1
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    removed = [c for c in _comments(fake_taskbuddy, key) if c.startswith("Approval removed (draft-1):")]
    assert removed == ["Approval removed (draft-1): the draft changed after approval; approve again to send."]

    # The next run, without a new approval, sends nothing and posts nothing more.
    _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []
    assert sum(c.startswith("Approval removed") for c in _comments(fake_taskbuddy, key)) == 1

    # Seppo approves again: the new text goes out.
    _approve(fake_taskbuddy, key)
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=5))
    assert ledger.counts["sent: first"] == 1
    [row] = _out(conn, tid)
    assert row["draft_slot"] == (2 if change == "newer draft" else 1)
    assert "uusi versio" in _text(fake_gmail.sent()[0])


@pytest.mark.parametrize("change", [
    "UPDATE outreach_threads SET closed_at = ?, close_reason = 'deleted' WHERE id = ?",
    "UPDATE outreach_threads SET journalist_id = NULL WHERE ? != '' AND id = ?",   # anonymised (D21)
    "INSERT INTO suppression_list (email, reason, added_at) "
    "SELECT recipient_email, 'opt-out', ? FROM outreach_threads WHERE id = ?",     # suppressed (D21, D12)
])
def test_a_send_whose_conversation_changed_after_the_list_is_not_claimed(conn, outreach_settings, fake_gmail,
                                                                          fake_taskbuddy, monkeypatch, change):
    """The claim itself refuses a closed or anonymised conversation and a suppressed recipient (an
    erasure or an opt-out committed after the worker read the thread and checked the first-message
    rules: the change comes with the draft's second read, right before the claim)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    get_doc = TaskBuddy.get_doc
    reads = []

    def get_doc_then_change(self, task_key, path):
        reads.append(path)
        if len(reads) == 2:
            conn.execute(change, (_ts(NOW), tid))
        return get_doc(self, task_key, path)

    monkeypatch.setattr(TaskBuddy, "get_doc", get_doc_then_change)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["skipped: closed or suppressed before the claim"] == 1
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []


def test_approval_removed_while_the_draft_is_read_sends_nothing(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                                monkeypatch):
    """CodeRabbit: the label and the assignee are read again after the draft reads, right before the
    claim, so Seppo taking `approved` off during them stops the send."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    get_doc = TaskBuddy.get_doc
    reads = []

    def get_doc_then_unapprove(self, task_key, path):
        reads.append(path)
        if len(reads) == 2:
            fake_taskbuddy.act("tasks.update", {"task": key, "remove_labels": ["approved"]}, "seppo-puusa")
        return get_doc(self, task_key, path)

    monkeypatch.setattr(TaskBuddy, "get_doc", get_doc_then_unapprove)
    ledger = _send(conn, outreach_settings)
    assert ledger.counts["skipped: approval removed"] == 1
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == []


def test_each_claim_has_the_time_it_was_taken(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """Greptile #2: a run that works for minutes stamps each claim when it is taken, not when the run
    started."""
    claims = []
    for name in ("Maija Meikäläinen", "Ville Virtanen"):
        tid, key, _, _ = _conversation(conn, fake_taskbuddy, name=name)
        _draft(fake_taskbuddy, key)
        claims.append(tid)
    # Each send reads the clock once: its claim, whose time the cap check also uses (round 4).
    times = iter([NOW + timedelta(minutes=7), NOW + timedelta(minutes=19)])
    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(conn, outreach_settings, ledger, TaskBuddy(outreach_settings), Gmail(outreach_settings),
                       now=NOW, clock=lambda: next(times))
    assert ledger.counts["sent: first"] == 2
    assert [_out(conn, tid)[0]["at"] for tid in claims] == [_ts(NOW + timedelta(minutes=7)),
                                                            _ts(NOW + timedelta(minutes=19))]


def test_without_now_or_clock_a_claim_takes_the_live_time(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                          monkeypatch):
    """CodeRabbit (outreach_mail.py:66): the CLI passes neither now nor clock. The run's date stays
    on its start; each claim takes the real time of its insert (here 19 minutes later)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    times = iter([NOW, NOW + timedelta(minutes=19)])                     # start, claim (with its cap check)

    class Clock(datetime):
        @classmethod
        def now(cls, tz=None):
            return next(times)

    monkeypatch.setattr(outreach_mail, "datetime", Clock)
    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(conn, outreach_settings, ledger, TaskBuddy(outreach_settings), Gmail(outreach_settings))
    assert ledger.counts["sent: first"] == 1
    assert _out(conn, tid)[0]["at"] == _ts(NOW + timedelta(minutes=19))


@pytest.mark.parametrize("change, skipped", [
    ("unlabel", "skipped: approval removed"),
    ("reassign", "skipped: reassigned"),
])
def test_a_removed_approval_wins_over_an_edited_draft(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                      monkeypatch, change, skipped):
    """CodeRabbit (outreach_mail.py:348): Seppo edits the draft and takes the approval off (or gives
    the task away) before the claim. The task is read last on every path, so the worker skips: it
    takes nothing off and posts nothing on a task it no longer holds."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    get_doc = TaskBuddy.get_doc
    reads = []

    def get_doc_then_change(self, task_key, path):
        doc = get_doc(self, task_key, path)
        reads.append(path)
        if len(reads) == 1:
            fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md", "body_md":
                               f"Subject: {SUBJECT}\nAngle: uusi\n\nHei,\n\nmuokattu.\n\n{FOOTER}\n"},
                               "seppo-puusa")
            if change == "unlabel":
                fake_taskbuddy.act("tasks.update", {"task": key, "remove_labels": ["approved"]}, "seppo-puusa")
            else:
                fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach"}, "seppo-puusa")
        return doc

    monkeypatch.setattr(TaskBuddy, "get_doc", get_doc_then_change)
    labels = list(fake_taskbuddy.task(key)["labels"])
    ledger = _send(conn, outreach_settings)
    assert ledger.counts[skipped] == 1 and not [k for k in ledger.counts if k.startswith("approval removed")]
    assert fake_gmail.count("send") == 0 and _out(conn, tid) == [] and _comments(fake_taskbuddy, key) == []
    if change == "reassign":
        assert fake_taskbuddy.task(key)["labels"] == labels               # `approved` was not taken off


@pytest.mark.parametrize("change, skipped", [
    ("unlabel", "skipped after the claim: approval removed"),
    ("reassign", "skipped after the claim: reassigned"),
    ("down", None),
])
def test_approval_removed_while_the_claim_waits_deletes_the_claim(conn, outreach_settings, fake_gmail,
                                                                  fake_taskbuddy, monkeypatch, change, skipped):
    """Lead's addendum: label and assignee are read once more after the claim insert, right before
    Gmail. An approval gone by then deletes the unsent `sending` claim and sends nothing; a failed
    read deletes it too, so no recovery ever calls it uncertain. A new approval sends it."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    execute = conn.execute
    hooked = []

    class Conn:
        """Changes the task right after the claim insert (sqlite3 connections cannot be patched)."""

        def __getattr__(self, name):
            return getattr(conn, name)

        def execute(self, sql, *args):
            cur = execute(sql, *args)
            if sql.startswith("INSERT INTO outreach_messages") and "'sending'" in sql and not hooked:
                hooked.append(True)
                if change == "unlabel":
                    fake_taskbuddy.act("tasks.update", {"task": key, "remove_labels": ["approved"]}, "seppo-puusa")
                elif change == "reassign":
                    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach"}, "seppo-puusa")
                else:
                    fake_taskbuddy.fail_next("tasks.get", TaskBuddy.attempts, 503)
            return cur

    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(Conn(), outreach_settings, ledger, TaskBuddy(outreach_settings), Gmail(outreach_settings),
                       now=NOW)
    assert hooked and fake_gmail.count("send") == 0
    assert _out(conn, tid) == []                                         # the claim is gone
    if skipped:
        assert ledger.counts[skipped] == 1 and ledger.all_failed() == []
    else:
        assert ledger.all_failed()                                       # Task Buddy down: the run fails
    if change == "unlabel":
        _approve(fake_taskbuddy, key)
    elif change == "reassign":
        fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "seppo-puusa")
    assert _send(conn, outreach_settings, NOW + timedelta(hours=1)).counts["sent: first"] == 1


@pytest.mark.parametrize("kind", ["first", "follow_up"])
@pytest.mark.parametrize("footer", [
    "",                                                                            # none
    f"Tietosuoja: {PRIVACY}",                                                      # link only
    FOOTER.replace(PRIVACY, PRIVACY + "-old"),                                     # another fragment
    'Jos et halua jatkossa viestejä Voltikalta, vastaa "ei kiitos".',              # no link
])
def test_a_message_we_start_needs_the_exact_opt_out_line(conn, outreach_settings, fake_gmail, fake_taskbuddy, kind,
                                                         footer):
    """Greptile #8, CodeRabbit: a first message and a follow-up go out only with the exact opt-out
    line, the full privacy URL in it (straight quotes count as the typographic ones)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    at = NOW
    if kind == "follow_up":
        _draft(fake_taskbuddy, key)
        _send(conn, outreach_settings)
        at = NOW + timedelta(days=7)
    sends = fake_gmail.count("send")
    _draft(fake_taskbuddy, key, body=f"Hei,\n\nteksti.\n\n{footer}\n")
    ledger = _send(conn, outreach_settings, at)
    assert ledger.counts["not sent: no opt-out line"] == 1 and fake_gmail.count("send") == sends
    assert _comments(fake_taskbuddy, key)[-1].endswith(FOOTER)
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    _draft(fake_taskbuddy, key, body=f'Hei,\n\nteksti.\n\n{FOOTER.replace("”", chr(34))}\n')
    assert _send(conn, outreach_settings, at).counts[f"sent: {kind}"] == 1


def test_a_journalist_who_wrote_first_gets_an_answer_in_their_thread_with_its_subject(conn, outreach_settings,
                                                                                     fake_gmail, fake_taskbuddy):
    """M3/M27: no first message went out; the journalist's own mail makes the next draft an answer,
    sent in their Gmail thread with "Re: <their subject>" read from Gmail, not the draft's Subject."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)            # opened NOW - 1 day, no first sent
    new = fake_gmail.new_message(email, "Kysymys sopimushinnoista", "Hei, mikä on halvin pörssisähkö?",
                                 at=NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    assert _gthread(conn, tid) == fake_gmail.messages[new]["threadId"]
    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä vastaus.\n")       # no privacy line: not a first message
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    assert ledger.counts["sent: answer"] == 1
    [row] = _out(conn, tid)
    assert row["kind"] == "answer"
    answer = fake_gmail.sent()[0]
    assert answer["Subject"] == "Re: Kysymys sopimushinnoista"
    assert answer["In-Reply-To"] == fake_gmail.parsed(new)["Message-ID"]
    assert fake_gmail.subject_mismatches == 0
    assert row["gmail_thread_id"] == fake_gmail.messages[new]["threadId"]

    # The conversation closes 14 days after the newest message, not by the expiry of an unsent first draft.
    _sync(conn, outreach_settings, NOW + timedelta(days=14))
    assert conn.execute("SELECT closed_at FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] is None
    _sync(conn, outreach_settings, NOW + timedelta(hours=3, days=14))
    assert conn.execute("SELECT close_reason FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == \
        "replied_closed"


def test_an_answer_in_a_journalist_started_thread_references_only_that_threads_mail(conn, outreach_settings,
                                                                                  fake_gmail, fake_taskbuddy):
    """F1c: after our first message (Gmail thread A) the journalist writes a new mail (thread B, D8).
    The answer goes to B, and In-Reply-To/References name only B's messages, never A's."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    first = fake_gmail.sent()[0]
    new = fake_gmail.new_message(email, "Toinen asia", "Hei, entä kiinteät hinnat?", at=NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    assert _gthread(conn, tid) == fake_gmail.messages[new]["threadId"]
    _draft(fake_taskbuddy, key, body=f"Hei,\n\nkiinteistä hinnoista.\n\n{FOOTER}\n")
    _send(conn, outreach_settings, NOW + timedelta(hours=3))
    answer = fake_gmail.sent()[1]
    theirs = fake_gmail.parsed(new)["Message-ID"]
    assert answer["In-Reply-To"] == theirs and answer["References"] == theirs
    assert first["Message-ID"] not in answer["References"]
    sent_thread = fake_gmail.messages[_out(conn, tid)[-1]["gmail_message_id"]]["threadId"]
    assert sent_thread == fake_gmail.messages[new]["threadId"]


def test_a_follow_up_takes_the_gmail_thread_subject_not_the_drafts(conn, outreach_settings, fake_gmail,
                                                                   fake_taskbuddy):
    """M27: the fake Gmail starts a new thread when the subject does not match, as Gmail does."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    _draft(fake_taskbuddy, key, subject="Ihan eri otsikko", body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")
    _send(conn, outreach_settings, NOW + timedelta(days=7))
    follow = fake_gmail.sent()[1]
    assert follow["Subject"] == f"Re: {SUBJECT}" and fake_gmail.subject_mismatches == 0
    assert {m["threadId"] for m in fake_gmail.messages.values()} == {_gthread(conn, tid)}


@pytest.mark.parametrize("deleted", ["newest", "all"])
def test_an_answer_whose_gmail_messages_were_deleted_takes_an_earlier_subject_or_waits(conn, outreach_settings,
                                                                                      fake_gmail, fake_taskbuddy,
                                                                                      deleted):
    """V7: the reply subject comes from the newest readable recorded message of the Gmail thread.
    A message deleted from Gmail is passed over for an earlier one; when none can be read, the send
    is deferred before the claim (the draft's subject would start a new Gmail thread)."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    gthread = _gthread(conn, tid)
    reply = fake_gmail.reply(gthread, email, "Kiitos, kerro lisää.", at=NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    gone = [reply] if deleted == "newest" else [g for g, m in fake_gmail.messages.items() if m["threadId"] == gthread]
    for gid in gone:
        del fake_gmail.messages[gid]                                    # deleted for good: get is 404
    _draft(fake_taskbuddy, key, subject="Ihan eri otsikko", body="Hei,\n\ntässä lisää.\n")
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    if deleted == "newest":
        assert ledger.counts["sent: answer"] == 1
        assert fake_gmail.sent()[-1]["Subject"] == f"Re: {SUBJECT}" and fake_gmail.subject_mismatches == 0
        assert _out(conn, tid)[-1]["gmail_thread_id"] == gthread
    else:
        assert ledger.counts["deferred"] == 1 and [r["kind"] for r in _out(conn, tid)] == ["first"]
        assert fake_gmail.count("send") == 1 and "approved" in fake_taskbuddy.task(key)["labels"]
        assert [c for c in _comments(fake_taskbuddy, key) if c.startswith("Deferred")] == [
            "Deferred (draft-2): the Gmail thread's subject could not be read; it sends on a later run."]
        _send(conn, outreach_settings, NOW + timedelta(hours=4))
        assert sum(c.startswith("Deferred") for c in _comments(fake_taskbuddy, key)) == 1


def _blank_subject_reply(fake_gmail, gthread, email, at):
    """The journalist answers in the thread with an empty subject line (some clients do)."""
    from email.message import EmailMessage

    last = fake_gmail.parsed(fake_gmail.thread(gthread)[-1]["id"])
    msg = EmailMessage()
    msg["From"], msg["To"], msg["Subject"] = email, "outreach@voltikka.fi", "  "
    msg["Message-ID"], msg["In-Reply-To"] = "<blank-subject@example.fi>", last["Message-ID"]
    msg.set_content("Kiitos, kerro lisää.")
    return fake_gmail.deliver(msg, gthread, at=at)


def test_a_blank_newest_subject_is_passed_over_for_an_earlier_one(conn, outreach_settings, fake_gmail,
                                                                  fake_taskbuddy):
    """PLT-V-003: the journalist's reply has a blank subject; the answer takes the subject of the
    earlier recorded message in the Gmail thread (our first message), never the draft's."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    gthread = _gthread(conn, tid)
    _blank_subject_reply(fake_gmail, gthread, email, NOW + timedelta(hours=1))
    assert _sync(conn, outreach_settings, NOW + timedelta(hours=2)).counts["inbound: reply"] == 1
    _draft(fake_taskbuddy, key, subject="Ihan eri otsikko", body="Hei,\n\ntässä lisää.\n")
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    assert ledger.counts["sent: answer"] == 1
    assert fake_gmail.sent()[-1]["Subject"] == f"Re: {SUBJECT}" and fake_gmail.subject_mismatches == 0
    assert _out(conn, tid)[-1]["gmail_thread_id"] == gthread


@pytest.mark.parametrize("case", ["no candidates", "only blank or gone"])
def test_an_answer_without_a_usable_thread_subject_is_deferred_before_the_claim(conn, outreach_settings, fake_gmail,
                                                                               fake_taskbuddy, case):
    """PLT-V-003: the target Gmail thread exists, but no recorded message of it gives a subject:
    none has a Gmail id to read (empty candidate list), or the only readable one is blank and the
    rest are gone. The send defers before the claim instead of using the draft's subject."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    gthread = _gthread(conn, tid)
    _blank_subject_reply(fake_gmail, gthread, email, NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    if case == "no candidates":
        conn.execute("UPDATE outreach_messages SET gmail_message_id = NULL WHERE thread_id = ?", (tid,))
    else:
        del fake_gmail.messages[_out(conn, tid)[0]["gmail_message_id"]]   # our first message: gone (404)
    _draft(fake_taskbuddy, key, subject="Ihan eri otsikko", body="Hei,\n\ntässä lisää.\n")
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    assert ledger.counts["deferred"] == 1 and "sent: answer" not in ledger.counts
    assert fake_gmail.count("send") == 1 and [r["kind"] for r in _out(conn, tid)] == ["first"]
    assert "approved" in fake_taskbuddy.task(key)["labels"]
    assert [c for c in _comments(fake_taskbuddy, key) if c.startswith("Deferred")] == [
        "Deferred (draft-2): the Gmail thread's subject could not be read; it sends on a later run."]


def test_a_reply_in_the_same_second_as_our_send_is_answered(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """M29: `_kind` compares with >=, so a reply stamped in the second of our last send is answered."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, rfc_message_id, state, at) "
                 "VALUES (?, 'in', 'reply', '<same-second@example.fi>', 'received', ?)", (tid, _ts(NOW)))
    _draft(fake_taskbuddy, key, body="Hei,\n\nkiitos vastauksesta.\n")
    _send(conn, outreach_settings, NOW + timedelta(hours=1))
    assert [r["kind"] for r in _out(conn, tid)] == ["first", "answer"]


def test_seppos_gmail_message_counts_as_the_follow_up_and_toward_the_daily_cap(conn, fake_gmail, fake_taskbuddy,
                                                                               outreach_settings, tmp_path):
    """M5/M22: an outbound message Seppo wrote by hand in Gmail uses the one follow-up and counts
    toward the daily send cap."""
    capped = load_settings(write_settings(tmp_path, "cap1.yaml", (
        "outreach:\n  daily_send_cap: 1\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, capped)
    later = NOW + timedelta(days=7)
    fake_gmail.send_by_hand(_gthread(conn, tid), email, "Hei, palaan vielä katsaukseen.", at=later)
    _sync(conn, capped, later + timedelta(minutes=5))
    assert [(r["kind"], r["draft_slot"]) for r in _out(conn, tid)] == [("first", 1), ("manual", None)]

    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")
    ledger = _send(conn, capped, later + timedelta(hours=1))
    assert ledger.counts["not sent: second follow-up"] == 1 and fake_gmail.count("send") == 1

    # Seppo's manual message is today's one send under a cap of 1: another first message defers.
    t2, k2, _, _ = _conversation(conn, fake_taskbuddy, name="Toinen Toimittaja")
    _draft(fake_taskbuddy, k2)
    ledger = _send(conn, capped, later + timedelta(hours=2))
    assert ledger.counts["deferred"] == 1 and _out(conn, t2) == []
    assert "daily cap of 1 sends" in _comments(fake_taskbuddy, k2)[-1]


def test_recovery_does_not_move_a_task_a_newer_reply_already_moved(conn, outreach_settings, fake_gmail,
                                                                   fake_taskbuddy):
    """M15: a send whose answer was lost is recovered after the journalist already replied; the
    recovery records it and comments, but leaves the task with the agent (todo), not waiting."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.lose_next_response("send")
    _send(conn, outreach_settings)
    assert _out(conn, tid)[0]["state"] == "sending"
    [gid] = fake_gmail.messages
    fake_gmail.reply(fake_gmail.messages[gid]["threadId"], email, "Kiitos, kerro lisää.",
                     at=NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    task = fake_taskbuddy.task(key)
    assert task["status"] == "todo" and task["assignee"]["handle"] == "press-outreach"

    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    assert ledger.counts["recovered: sent"] == 1
    assert ledger.counts["recovered: superseded, task not moved"] == 1
    assert _out(conn, tid)[0]["state"] == "sent"
    task = fake_taskbuddy.task(key)
    assert task["status"] == "todo" and task["assignee"]["handle"] == "press-outreach"
    assert "Sent first (draft-1) 2026-12-07T08:00:00Z" in _comments(fake_taskbuddy, key)


def test_a_recovered_send_whose_draft_documents_were_removed_does_not_move_the_task(conn, outreach_settings,
                                                                                    fake_gmail, fake_taskbuddy):
    """PLT-V-004: a send whose answer was lost is recovered after every draft document of the task
    was removed. No draft is not "nothing newer": the recovery comments, but does not move the
    task (no waiting status, no waiting_on)."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.lose_next_response("send")
    _send(conn, outreach_settings)
    assert _out(conn, tid)[0]["state"] == "sending"
    for path in [p for p in fake_taskbuddy.docs if p.startswith(f"tasks/{key}/")]:
        del fake_taskbuddy.docs[path]
    before = fake_taskbuddy.task(key)["status"]

    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["recovered: sent"] == 1
    assert ledger.counts["recovered: superseded, task not moved"] == 1
    task = fake_taskbuddy.task(key)
    assert task["status"] == before != "waiting" and not task.get("waiting_on")
    assert "Sent first (draft-1) 2026-12-07T08:00:00Z" in _comments(fake_taskbuddy, key)
    assert fake_gmail.count("send") == 1


@pytest.mark.parametrize("tb_error", [False, True])
def test_a_recovered_send_on_a_closed_conversation_never_moves_its_task(conn, outreach_settings, fake_gmail,
                                                                        fake_taskbuddy, tb_error):
    """V3: a send whose answer was lost is recovered after the conversation closed locally, while
    its task still carries `approved` (and a newer status). Recovery and the unfinished-trail step
    (`finish_claimed`) share one supersession check, so neither moves the task to waiting; with a
    Task Buddy error in between, the retry run does not either."""
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.lose_next_response("send")
    _send(conn, outreach_settings)
    assert _out(conn, tid)[0]["state"] == "sending"
    conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'opt_out' WHERE id = ?",
                 (_ts(NOW + timedelta(hours=1)), tid))
    fake_taskbuddy.act("tasks.update", {"task": key, "status": "done"}, "seppo-puusa")
    if tb_error:
        fake_taskbuddy.fail_next("tasks.comment", 1, 503)
        ledger = _send(conn, outreach_settings, NOW + timedelta(hours=2))
        assert ledger.counts["recovered: sent"] == 1 and ledger.outcomes["taskbuddy"][1] >= 1
        assert _out(conn, tid)[0]["state"] == "sent"
    _send(conn, outreach_settings, NOW + timedelta(hours=3))
    _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert _out(conn, tid)[0]["state"] == "sent" and fake_gmail.count("send") == 1
    task = fake_taskbuddy.task(key)
    assert task["status"] == "done" and not task.get("waiting_on")
    assert _comments(fake_taskbuddy, key).count("Sent first (draft-1) 2026-12-07T08:00:00Z") == 1


def test_a_send_run_stopped_after_a_success_exits_non_zero(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                          capsys):
    """M17: Task Buddy failing after one finished send stops the run, and the job fails."""
    for name in ("Eka Toimittaja", "Toka Toimittaja"):
        _, key, _, _ = _conversation(conn, fake_taskbuddy, name=name)
        _draft(fake_taskbuddy, key)
    fake_taskbuddy.fail_after("tasks.comment", 1, 503)       # the second Sent comment: unknown, stop
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "send"]) == 1
    assert "outreach_send: failed" in capsys.readouterr().out
    assert fake_gmail.count("send") == 2
    run = conn.execute("SELECT job, status FROM runs ORDER BY id DESC LIMIT 1").fetchone()
    assert tuple(run) == ("outreach_send", "failed")


def test_cli_mail_syncs_then_sends_and_a_reply_stops_the_approved_draft(conn, outreach_settings, fake_gmail,
                                                                       fake_taskbuddy, capsys):
    """M10: one command, one process: the reply read by sync takes `approved` off before send runs."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy, name="Vastaaja Ensin")
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")      # an approved follow-up waits
    fake_gmail.reply(_gthread(conn, tid), email, "Kiitos, kerro lisää.")
    t2, k2, _, _ = _conversation(conn, fake_taskbuddy, name="Uusi Toimittaja")
    _draft(fake_taskbuddy, k2)

    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "mail"]) == 0
    out = capsys.readouterr().out
    assert out.index("outreach_sync: ok") < out.index("outreach_send: ok")
    assert [r["kind"] for r in _out(conn, tid)] == ["first"]          # the follow-up was not sent
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    assert [r["kind"] for r in _out(conn, t2)] == ["first"]
    jobs = [r[0] for r in conn.execute("SELECT job FROM runs ORDER BY id")]
    assert jobs[-2:] == ["outreach_sync", "outreach_send"]


def test_cli_mail_sends_nothing_after_a_failed_sync(conn, outreach_settings, fake_gmail, fake_taskbuddy, capsys):
    _, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    fake_gmail.fail_next("list", 10, 503)
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "mail"]) == 1
    assert "outreach mail: sync ended failed; nothing is sent" in capsys.readouterr().out
    assert fake_gmail.count("send") == 0 and "approved" in fake_taskbuddy.task(key)["labels"]
    assert [tuple(r) for r in conn.execute("SELECT job, status FROM runs")] == [("outreach_sync", "failed")]


# -- PR #67 round 3 (CodeRabbit) ------------------------------------------------------------------
def test_a_subject_read_that_gmail_fails_takes_an_earlier_subject_and_the_run_goes_on(conn, outreach_settings,
                                                                                      fake_gmail, fake_taskbuddy):
    """CodeRabbit (mail.py:153): the newest recorded message of the thread has a text part Gmail
    serves by attachmentId, and that read answers 404 (ApiError, not NotFound). The subject comes
    from the earlier message; the send run does not stop, so the next approved draft goes out too."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    gthread = _gthread(conn, tid)
    reply = fake_gmail.reply(gthread, email, "Kiitos, kerro lisää.", at=NOW + timedelta(hours=1))
    _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    fake_gmail.externalize(reply)
    fake_gmail.fail_next("attachment", 5, 404)
    _draft(fake_taskbuddy, key, subject="Ihan eri otsikko", body="Hei,\n\ntässä lisää.\n")
    _, other, _, _ = _conversation(conn, fake_taskbuddy, name="Ville Muu", outlet=_outlet(conn, "muu"))
    _draft(fake_taskbuddy, other)                                         # a later approved draft
    ledger = _send(conn, outreach_settings, NOW + timedelta(hours=3))
    assert ledger.counts["sent: answer"] == 1 and ledger.counts["sent: first"] == 1
    assert ledger.all_failed() == []
    answer = next(m for m in fake_gmail.sent() if m["To"] == email and m["Subject"].startswith("Re:"))
    assert answer["Subject"] == f"Re: {SUBJECT}" and fake_gmail.subject_mismatches == 0
    assert _out(conn, tid)[-1]["gmail_thread_id"] == gthread


@pytest.mark.parametrize("pending", [1, 0])
def test_mail_recorded_after_the_claim_deletes_the_claim(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                         pending):
    """CodeRabbit (outreach_mail.py:451): a sync beside this send records the journalist's reply
    after the claim insert, its handoff pending or already done, while the task still reads
    approved. The check after the post-claim task read finds the newer inbound row: the unsent
    claim goes and nothing reaches Gmail."""
    tid, key, _, email = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)
    _send(conn, outreach_settings)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")   # an approved follow-up
    execute = conn.execute
    hooked = []

    class Conn:
        """Records an inbound reply right after the claim insert, as a concurrent sync would."""

        def __getattr__(self, name):
            return getattr(conn, name)

        def execute(self, sql, *args):
            cur = execute(sql, *args)
            if sql.startswith("INSERT INTO outreach_messages") and "'sending'" in sql and not hooked:
                hooked.append(True)
                execute("INSERT INTO outreach_messages (thread_id, direction, kind, gmail_message_id, state, at, "
                        "handoff_pending) VALUES (?, 'in', 'reply', 'g-late', 'received', ?, ?)",
                        (tid, _ts(NOW), pending))
            return cur

    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(Conn(), outreach_settings, ledger, TaskBuddy(outreach_settings), Gmail(outreach_settings),
                       now=NOW + timedelta(days=7))
    assert hooked and fake_gmail.count("send") == 1                      # only the first message, earlier
    assert ledger.counts["skipped after the claim: mail came in"] == 1 and ledger.all_failed() == []
    assert [r["kind"] for r in _out(conn, tid)] == ["first"]             # the claim is gone


@pytest.mark.parametrize("limit", ["daily cap", "outlet week"])
def test_a_run_across_helsinki_midnight_counts_the_later_claim_on_the_new_day(conn, fake_gmail, fake_taskbuddy,
                                                                             outreach_settings, tmp_path, limit):
    """Lead's round 3 addendum: the run starts Sunday 23:50 Helsinki (ISO week 50); its second claim
    comes at Monday 00:05 (week 51). The daily cap (1 here) and the outlet-week limit (1, same
    outlet) take the date and week of the live clock read at each claim, so the second first
    message is a new day's and a new week's, and goes out in the same run."""
    capped = load_settings(write_settings(tmp_path, "midnight.yaml", (
        f"outreach:\n  daily_send_cap: {1 if limit == 'daily cap' else 15}\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    outlet = _outlet(conn, "sama") if limit == "outlet week" else None
    convs = [_conversation(conn, fake_taskbuddy, name, outlet=outlet) for name in ("Maija Meikäläinen", "Ville Muu")]
    for _, key, _, _ in convs:
        _draft(fake_taskbuddy, key)
    start = datetime(2026, 12, 13, 21, 50, tzinfo=UTC)                  # Sunday 23:50 Helsinki
    times = iter([start + timedelta(minutes=5), start + timedelta(minutes=15)])   # one read per claim
    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(conn, capped, ledger, TaskBuddy(capped), Gmail(capped), now=start, clock=lambda: next(times))
    assert ledger.counts["sent: first"] == 2 and "deferred" not in ledger.counts
    assert [_out(conn, tid)[0]["at"] for tid, _, _, _ in convs] == [_ts(start + timedelta(minutes=5)),
                                                                    _ts(start + timedelta(minutes=15))]


@pytest.mark.parametrize("limit", ["daily cap", "outlet week"])
def test_a_claim_after_midnight_sees_another_runs_claim_on_the_new_day(conn, fake_gmail, fake_taskbuddy,
                                                                     outreach_settings, tmp_path, monkeypatch,
                                                                     limit):
    """CodeRabbit round 4 (outreach_mail.py:72): the run reaches this draft at Sunday 23:58 Helsinki,
    where the limit (1) has room, and Helsinki midnight passes during its Task Buddy reads before the
    claim. Another run has already claimed a send at Monday 00:01 (same outlet for the week limit).
    The limits are counted with the claim's own time in the claim's transaction, so this send is
    deferred instead of becoming the new day's (and new week's) second."""
    capped = load_settings(write_settings(tmp_path, "midnight.yaml", (
        f"outreach:\n  daily_send_cap: {1 if limit == 'daily cap' else 15}\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    outlet = _outlet(conn, "sama") if limit == "outlet week" else None
    other, _, _, _ = _conversation(conn, fake_taskbuddy, "Ville Muu", outlet=outlet)
    monday = datetime(2026, 12, 13, 22, 1, tzinfo=UTC)                  # Monday 00:01 Helsinki, ISO week 51
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, rfc_message_id, state, at) "
                 "VALUES (?, 'out', 'first', 1, '<other@voltikka.fi>', 'sent', ?)", (other, _ts(monday)))
    tid, key, _, _ = _conversation(conn, fake_taskbuddy, outlet=outlet)
    _draft(fake_taskbuddy, key)
    clock = [datetime(2026, 12, 13, 21, 58, tzinfo=UTC)]                # Sunday 23:58 Helsinki, ISO week 50
    real_get_task = TaskBuddy.get_task

    def get_task(self, *args, **kwargs):                                # midnight passes during the reads
        clock[0] = monday + timedelta(minutes=1)
        return real_get_task(self, *args, **kwargs)

    monkeypatch.setattr(TaskBuddy, "get_task", get_task)
    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(conn, capped, ledger, TaskBuddy(capped), Gmail(capped), now=clock[0], clock=lambda: clock[0])
    assert ledger.counts["deferred"] == 1 and "sent: first" not in ledger.counts
    assert _out(conn, tid) == [] and fake_gmail.count("send") == 0
    assert _comments(fake_taskbuddy, key)[-1].startswith("Deferred (draft-1):")
    assert "approved" in fake_taskbuddy.task(key)["labels"]


# -- PR #67 round 5 (CodeRabbit) ------------------------------------------------------------------
@pytest.mark.parametrize("case", ["daily cap", "outlet week", "room"])
def test_a_lock_wait_across_midnight_counts_and_claims_on_the_new_day(conn, fake_gmail, fake_taskbuddy,
                                                                    outreach_settings, tmp_path, case):
    """CodeRabbit round 5 (outreach_mail.py:72): the claim waits on BEGIN IMMEDIATE from Sunday
    23:59 Helsinki (ISO week 50) while another run claims a send at Monday 00:00:30 (week 51, same
    outlet for the week limit), and gets the lock at Monday 00:01. The clock is read after the lock:
    with a limit of 1 this send is deferred as the new day's (new week's) second; with room, its
    claim is recorded at the Monday time, not the Sunday one."""
    capped = load_settings(write_settings(tmp_path, "midnight.yaml", (
        f"outreach:\n  daily_send_cap: {1 if case == 'daily cap' else 15}\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    outlet = _outlet(conn, "sama") if case == "outlet week" else None
    other, _, _, _ = _conversation(conn, fake_taskbuddy, "Ville Muu", outlet=outlet)
    tid, key, _, _ = _conversation(conn, fake_taskbuddy, outlet=outlet)
    _draft(fake_taskbuddy, key)
    sunday = datetime(2026, 12, 13, 21, 59, tzinfo=UTC)                 # Sunday 23:59 Helsinki
    monday = datetime(2026, 12, 13, 22, 1, tzinfo=UTC)                  # Monday 00:01 Helsinki
    clock = [sunday]
    execute = conn.execute
    hooked = []

    class Conn:
        """The lock wait: while BEGIN IMMEDIATE waits, another run commits its claim (limit cases)
        and Helsinki midnight passes."""

        def __getattr__(self, name):
            return getattr(conn, name)

        def execute(self, sql, *args):
            if sql == "BEGIN IMMEDIATE" and not hooked:
                hooked.append(True)
                if case != "room":
                    execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, rfc_message_id, "
                            "state, at) VALUES (?, 'out', 'first', 1, '<other@voltikka.fi>', 'sent', ?)",
                            (other, _ts(monday - timedelta(seconds=30))))
                clock[0] = monday
            return execute(sql, *args)

    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(Conn(), capped, ledger, TaskBuddy(capped), Gmail(capped), now=sunday, clock=lambda: clock[0])
    assert hooked
    if case == "room":
        assert ledger.counts["sent: first"] == 1 and "deferred" not in ledger.counts
        assert [r["at"] for r in _out(conn, tid)] == [_ts(monday)]
    else:
        assert ledger.counts["deferred"] == 1 and "sent: first" not in ledger.counts
        assert _out(conn, tid) == [] and fake_gmail.count("send") == 0


# -- PR #67 round 6 (CodeRabbit) ------------------------------------------------------------------
def test_an_outlet_fold_during_the_lock_wait_counts_the_new_outlet(conn, fake_gmail, fake_taskbuddy,
                                                                   outreach_settings):
    """CodeRabbit round 6 (outreach_mail.py:450): the run reads the conversation at outlet A. While
    its claim waits on BEGIN IMMEDIATE, an outlet fold commits and moves the conversation to outlet B,
    which already had its first message of the ISO week. The outlet is read under the write lock, so
    the limit counts outlet B and the send is deferred, not claimed on B as a second first message."""
    a, b = _outlet(conn, "vanha"), _outlet(conn, "uusi")
    other, _, _, _ = _conversation(conn, fake_taskbuddy, "Ville Muu", outlet=b)
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, rfc_message_id, state, at) "
                 "VALUES (?, 'out', 'first', 1, '<other@voltikka.fi>', 'sent', ?)", (other, _ts(NOW - timedelta(hours=1))))
    tid, key, _, _ = _conversation(conn, fake_taskbuddy, outlet=a)
    _draft(fake_taskbuddy, key)
    execute = conn.execute
    hooked = []

    class Conn:
        """The lock wait: while BEGIN IMMEDIATE waits, an outlet fold moves the conversation from A to B."""

        def __getattr__(self, name):
            return getattr(conn, name)

        def execute(self, sql, *args):
            if sql == "BEGIN IMMEDIATE" and not hooked:
                hooked.append(True)
                execute("UPDATE outreach_threads SET outlet_id = ? WHERE id = ?", (b, tid))
            return execute(sql, *args)

    ledger = Ledger(conn, "outreach_send", None)
    outreach_mail.send(Conn(), outreach_settings, ledger, TaskBuddy(outreach_settings), Gmail(outreach_settings),
                       now=NOW)
    assert hooked
    assert ledger.counts["deferred"] == 1 and "sent: first" not in ledger.counts
    assert _out(conn, tid) == [] and fake_gmail.count("send") == 0
    assert "ISO week 2026-W50" in _comments(fake_taskbuddy, key)[-1]
