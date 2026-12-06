"""VOL-58 U7: `outreach sync` (replies, opt-outs, bounces, manual answers, follow-up and closing
timing) on a real SQLite press.db with the fake Gmail and Task Buddy servers. The conversations are
real: `outreach send` mails their first messages."""

from datetime import datetime, timedelta

import pytest

from press_db import cli, outreach, outreach_sync, people
from press_db.ledger import Ledger
from press_db.mail import Gmail, html_text
from press_db.outreach_sync import opt_out_word, own_text
from press_db.taskbuddy import ZWJ, TaskBuddy

from fakes import parse_mentions
from test_outreach_send import FOOTER, NOW, _approve, _comments, _conversation, _draft, _send, _ts

DAY = timedelta(days=1)


def _sync(conn, settings, at):
    """One sync run at the simulated time `at`; its run row starts at `at`, as in production."""
    ledger = Ledger(conn, "outreach_sync", None)
    outreach_sync.sync(conn, settings, ledger, TaskBuddy(settings), Gmail(settings), now=at)
    ledger.finish("failed" if ledger.all_failed() else "ok")
    conn.execute("UPDATE runs SET started_at = ? WHERE id = ?", (_ts(at), ledger.run_id))
    return ledger


def _sent(conn, s, fake_gmail, fake_taskbuddy, **kw):
    """A conversation whose first message went out at NOW; (thread id, task key, journalist id,
    email, Gmail thread id)."""
    tid, key, jid, email = _conversation(conn, fake_taskbuddy, **kw)
    _draft(fake_taskbuddy, key)
    _send(conn, s)
    gthread = conn.execute("SELECT gmail_thread_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0]
    return tid, key, jid, email, gthread


def _thread(conn, tid):
    return conn.execute("SELECT * FROM outreach_threads WHERE id = ?", (tid,)).fetchone()


def _inbound(conn, tid):
    return [(r["kind"], r["state"]) for r in conn.execute(
        "SELECT * FROM outreach_messages WHERE thread_id = ? AND direction = 'in' ORDER BY id", (tid,))]


def _pending(conn, tid):
    return [r[0] for r in conn.execute("SELECT handoff_pending FROM outreach_messages WHERE thread_id = ? "
                                       "AND direction = 'in' ORDER BY id", (tid,))]


def _assignee(fake_taskbuddy, key):
    return (fake_taskbuddy.task(key)["assignee"] or {}).get("handle")


# -- own text and opt-out words -----------------------------------------------------------------
def test_own_text_drops_quotes_and_reply_headers():
    gmail_en = "Thanks, send more.\n\nOn Mon, 7 Dec 2026 at 10.00, Seppo Puusa\n<s@voltikka.fi> wrote:\n> ei kiitos"
    assert own_text(gmail_en) == "Thanks, send more."
    outlook = ("Kiitos!\n\n________________________________\nLähettäjä: Seppo Puusa <s@voltikka.fi>\n"
               "Lähetetty: maanantai 7. joulukuuta 2026\nJos et halua viestejä, vastaa ei kiitos")
    assert own_text(outlook) == "Kiitos!"
    assert own_text("Hyvä.\nFrom: Seppo\nSent: Monday\n\nvastaa ei kiitos") == "Hyvä."
    assert own_text("> lainaus\nOma rivi\n>> toinen") == "Oma rivi"
    words = ["ei kiitos", "poista", "älä lähetä", "unsubscribe"]
    assert opt_out_word("EI   KIITOS, en tarvitse", words) == "ei kiitos"
    assert opt_out_word("Voisitteko poistaa virheen?", words) is None   # whole words only
    assert opt_out_word("Poista minut listalta.", words) == "poista"


# -- replies ------------------------------------------------------------------------------------
def test_reply_goes_to_the_agent_with_its_own_text_and_approval_off(conn, outreach_settings, fake_gmail,
                                                                    fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")          # a follow-up waits, approved
    # The quote holds our footer with "ei kiitos": only the reply's own text counts.
    fake_gmail.reply(gthread, email, "Kiinnostavaa! Saisinko luvut kerrostaloille?", at=NOW + 3 * DAY)

    ledger = _sync(conn, outreach_settings, NOW + 3 * DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and task["status"] == "todo"
    assert _assignee(fake_taskbuddy, key) == "press-outreach"
    [row] = conn.execute("SELECT * FROM outreach_messages WHERE thread_id = ? AND direction = 'in'", (tid,)).fetchall()
    assert _comments(fake_taskbuddy, key)[-1] == (f"Reply from the journalist (2026-12-10)\nGmail message: "
                                                  f"{row['gmail_message_id']}\n\nKiinnostavaa! Saisinko luvut "
                                                  "kerrostaloille?")
    assert (row["kind"], row["state"], row["at"]) == ("reply", "received", "2026-12-10T08:00:00Z")
    assert row["handoff_pending"] == 0
    assert row["rfc_message_id"].startswith("<") and row["gmail_message_id"]
    assert _thread(conn, tid)["closed_at"] is None
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()

    # Seppo approves the agent's answer: it goes as an answer in the thread, referencing the reply.
    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä luvut.\n")
    _send(conn, outreach_settings, NOW + 4 * DAY)
    answer = fake_gmail.sent()[-1]
    assert answer["In-Reply-To"] == row["rfc_message_id"]
    assert [r["kind"] for r in conn.execute("SELECT kind FROM outreach_messages WHERE thread_id = ? AND "
                                            "direction = 'out' ORDER BY id", (tid,))] == ["first", "answer"]


def test_a_reply_archived_before_sync_is_still_read(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    gid = fake_gmail.reply(gthread, email, "Luin jo, kiitos! Saisinko CSV:n?", at=NOW + DAY)
    fake_gmail.archive(gid)                                              # Seppo archived it in Gmail (D10)
    assert "INBOX" not in fake_gmail.messages[gid]["labelIds"]

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1
    assert _inbound(conn, tid) == [("reply", "received")]
    assert _assignee(fake_taskbuddy, key) == "press-outreach"
    assert "sent: manual" not in ledger.counts                           # our own first message is not inbound


def test_opt_out_reply_suppresses_closes_and_nothing_is_sent(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")          # approved follow-up
    fake_gmail.reply(gthread, email, "Ei kiitos.", at=NOW + 2 * DAY)

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert ledger.counts["inbound: opt_out"] == 1
    assert conn.execute("SELECT reason FROM suppression_list WHERE email = ?", (email,)).fetchone()[0] == \
        "opt-out reply 2026-12-09"
    thread = _thread(conn, tid)
    assert thread["close_reason"] == "opt_out" and thread["closed_at"]
    task = fake_taskbuddy.task(key)
    assert task["status"] == "done" and "approved" not in task["labels"]
    assert _comments(fake_taskbuddy, key)[-1].startswith("Opt-out (2026-12-09)")
    assert _inbound(conn, tid) == [("opt_out", "received")]

    _approve(fake_taskbuddy, key)                                        # even approved again
    _send(conn, outreach_settings, NOW + 3 * DAY)
    assert fake_gmail.count("send") == 1


def test_auto_reply_changes_nothing(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.auto_reply(gthread, email, at=NOW + DAY)
    fake_gmail.auto_reply(gthread, email, "Ei kiitos, olen lomalla.", headers={"Precedence": "auto_reply"},
                          at=NOW + DAY + timedelta(minutes=5))
    before = (list(_comments(fake_taskbuddy, key)), fake_taskbuddy.task(key)["status"])

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["inbound: auto"] == 2
    assert _inbound(conn, tid) == [("auto", "received"), ("auto", "received")]
    assert (_comments(fake_taskbuddy, key), fake_taskbuddy.task(key)["status"]) == before
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa"
    assert _thread(conn, tid)["closed_at"] is None
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()


def test_delivery_report_in_its_own_thread_closes_with_a_bounce_check(conn, outreach_settings, fake_gmail,
                                                                     fake_taskbuddy):
    tid, key, jid, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    fake_gmail.bounce(rfc, email, at=NOW + timedelta(minutes=2))

    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["inbound: bounce"] == 1
    check = conn.execute("SELECT result, raw_status, provider FROM email_checks WHERE email = ?", (email,)).fetchone()
    assert tuple(check) == ("invalid", "bounced", "gmail")
    assert not conn.execute("SELECT 1 FROM contacts WHERE value = ?", (email,)).fetchone()
    assert _thread(conn, tid)["close_reason"] == "bounce"
    assert fake_taskbuddy.task(key)["status"] == "done"
    assert _comments(fake_taskbuddy, key)[-1].startswith("Bounced (2026-12-07)")
    assert email not in _comments(fake_taskbuddy, key)[-1]               # CodeRabbit: no address in Task Buddy
    assert _inbound(conn, tid) == [("bounce", "received")]


def test_seppos_answer_in_gmail_is_recorded_as_sent(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Voitko soittaa?", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    _draft(fake_taskbuddy, key, body="Hei,\n\nsoitan.\n")                # approved; Seppo answers by hand instead
    gid = fake_gmail.send_by_hand(gthread, email, "Soitan huomenna.", at=NOW + 2 * DAY)

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert ledger.counts["sent: manual"] == 1
    row = conn.execute("SELECT * FROM outreach_messages WHERE gmail_message_id = ?", (gid,)).fetchone()
    assert (row["direction"], row["kind"], row["state"], row["draft_slot"]) == ("out", "manual", "sent", None)
    assert row["rfc_message_id"] == fake_gmail.parsed(gid)["Message-ID"]
    task = fake_taskbuddy.task(key)
    assert task["status"] == "waiting" and task["waiting_on"] == "journalist reply"
    assert "approved" not in task["labels"]
    assert _comments(fake_taskbuddy, key)[-1].startswith("Seppo answered in Gmail (2026-12-09)")
    # Our own sends are never recorded twice as manual answers.
    assert conn.execute("SELECT COUNT(*) FROM outreach_messages WHERE thread_id = ? AND direction = 'out'",
                        (tid,)).fetchone()[0] == 2


def test_a_reply_from_another_sender_in_the_thread_is_a_reply(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, "uutisdeski@example.fi", "Välitin tämän toimitukselle.", at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["inbound: reply"] == 1
    assert _inbound(conn, tid) == [("reply", "received")]
    assert _assignee(fake_taskbuddy, key) == "press-outreach"


def test_journalist_started_mail_reopens_the_newest_thread_and_answers_go_there(conn, outreach_settings, fake_gmail,
                                                                               fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _sync(conn, outreach_settings, NOW + 21 * DAY)                       # silent: closed no_reply
    assert _thread(conn, tid)["close_reason"] == "no_reply"

    new = fake_gmail.new_message(email, "Kysymys sopimushinnoista", "Hei, mikä on halvin pörssisähkö nyt?",
                                 at=NOW + 25 * DAY)
    new_thread = fake_gmail.messages[new]["threadId"]
    ledger = _sync(conn, outreach_settings, NOW + 25 * DAY + timedelta(hours=1))
    assert ledger.counts["inbound: manual"] == 1
    thread = _thread(conn, tid)
    assert thread["closed_at"] is None and thread["close_reason"] is None
    assert thread["gmail_thread_id"] == new_thread != gthread
    assert _inbound(conn, tid) == [("manual", "received")]
    task = fake_taskbuddy.task(key)
    assert task["status"] == "todo" and _assignee(fake_taskbuddy, key) == "press-outreach"
    assert _comments(fake_taskbuddy, key)[-1] == \
        f"Reply from the journalist (2027-01-01)\nGmail message: {new}\n\nHei, mikä on halvin pörssisähkö nyt?"

    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä vastaus.\n")
    _send(conn, outreach_settings, NOW + 26 * DAY)
    answer_id = max(fake_gmail.messages, key=lambda i: fake_gmail.messages[i]["seq"])
    assert fake_gmail.messages[answer_id]["threadId"] == new_thread
    assert fake_gmail.parsed(answer_id)["In-Reply-To"] == fake_gmail.parsed(new)["Message-ID"]


def test_unknown_senders_and_journalists_without_a_thread_are_left_in_gmail(conn, outreach_settings, fake_gmail,
                                                                            fake_taskbuddy):
    _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    outlet = conn.execute("INSERT INTO outlets (key, name, type) VALUES ('muu', 'Muu', 'regional')").lastrowid
    other = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status) "
                         "VALUES ('Ville Muu', 'ville muu', ?, 'active')", (outlet,)).lastrowid
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', 'ville@example.fi', 'verified', 'https://example.fi', ?)", (other, _ts(NOW)))
    fake_gmail.new_message("someone@spam.example", "Tarjous", "Osta nyt", at=NOW + DAY)
    fake_gmail.new_message("ville@example.fi", "Hei", "Kysymys", at=NOW + DAY)
    rows = conn.execute("SELECT COUNT(*) FROM outreach_messages").fetchone()[0]

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["ignored: unknown sender"] == 2
    assert conn.execute("SELECT COUNT(*) FROM outreach_messages").fetchone()[0] == rows


def _dmarc_report(to: str, at, subject: str | None = None, from_addr: str = "noreply-dmarc-support@google.com") -> bytes:
    """A Google DMARC aggregate report: the RFC 7489 subject and a zipped XML attachment."""
    import io
    import zipfile
    from email.message import EmailMessage
    from email.utils import format_datetime, make_msgid
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w") as z:
        z.writestr("google.com!voltikka.fi!1765065600!1765151999.xml",
                   "<?xml version='1.0'?><feedback><policy_published><domain>voltikka.fi</domain>"
                   "<p>none</p></policy_published></feedback>")
    msg = EmailMessage()
    msg["From"] = from_addr
    msg["To"] = to
    msg["Subject"] = subject or "Report domain: voltikka.fi Submitter: google.com Report-ID: 1234567890"
    msg["Date"] = format_datetime(at)
    msg["Message-ID"] = make_msgid(domain="google.com")
    msg.set_content("This is an aggregate report from google.com. ei kiitos")
    msg.add_attachment(buf.getvalue(), maintype="application", subtype="zip",
                       filename="google.com!voltikka.fi!1765065600!1765151999.zip")
    return msg.as_bytes()


def test_dmarc_reports_are_never_journalist_mail(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """User decision 2026-12-06: DMARC aggregate reports come to the sender mailbox on purpose. They
    are not matched to a conversation, not a reply or opt-out, and stay in Gmail untouched; even one
    landing in the conversation's own Gmail thread, with an opt-out word in its text."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    own = fake_gmail.deliver(_dmarc_report(fake_gmail.mailbox, NOW + DAY), at=NOW + DAY)
    inside = fake_gmail.deliver(_dmarc_report(fake_gmail.mailbox, NOW + DAY), gthread, at=NOW + DAY)
    comments = len(_comments(fake_taskbuddy, key))

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)

    assert ledger.counts["ignored: dmarc report"] == 2
    assert _inbound(conn, tid) == []
    assert _thread(conn, tid)["closed_at"] is None
    assert len(_comments(fake_taskbuddy, key)) == comments
    assert conn.execute("SELECT COUNT(*) FROM suppression_list").fetchone()[0] == 0
    assert own in fake_gmail.messages and inside in fake_gmail.messages
    assert "TRASH" not in fake_gmail.messages[own]["labelIds"] + fake_gmail.messages[inside]["labelIds"]


def test_a_sender_named_dmarc_is_a_report_only_with_a_report_attachment(conn, outreach_settings, fake_gmail,
                                                                          fake_taskbuddy):
    """V8: a report is the RFC 7489 subject, or a sender local part with `dmarc` and a zip, gzip or
    XML attachment. A journalist whose address happens to contain "dmarc" is read as a reply, and
    a report under another subject is still ignored."""
    tid, key, _, _, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    report = fake_gmail.deliver(_dmarc_report(fake_gmail.mailbox, NOW + DAY, subject="Aggregate report voltikka.fi"),
                                gthread, at=NOW + DAY)
    fake_gmail.reply(gthread, "dmarconi@example.fi", "Kiitos, kerro lisää.", at=NOW + DAY + timedelta(hours=1))
    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["ignored: dmarc report"] == 1 and ledger.counts["inbound: reply"] == 1
    assert _inbound(conn, tid) == [("reply", "received")]
    assert _assignee(fake_taskbuddy, key) == "press-outreach"
    assert report in fake_gmail.messages


def test_overlapping_windows_skip_known_gmail_ids(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kiitos, palaan asiaan.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    gets, comments = fake_gmail.count("get"), len(_comments(fake_taskbuddy, key))

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=5))     # the same mail is listed again
    assert fake_gmail.count("get") == gets
    assert "inbound: reply" not in ledger.counts
    assert len(_inbound(conn, tid)) == 1 and len(_comments(fake_taskbuddy, key)) == comments


def test_a_stopped_run_repeats_its_effects_once(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Hyvä juttu.", at=NOW + DAY)
    comments = fake_taskbuddy.count("tasks.comment")
    fake_taskbuddy.fail_after("tasks.update", 1)        # approval off and the comment work; the assignment fails
    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.all_failed() == ["sync"]               # a stopped run fails, so its window does not move
    # Lead's addendum 2: the row is never deleted on a Task Buddy failure; it stays pending.
    assert _inbound(conn, tid) == [("reply", "received")] and _pending(conn, tid) == [1]

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert ledger.counts["handoff resumed"] == 1 and "inbound: reply" not in ledger.counts
    assert _inbound(conn, tid) == [("reply", "received")] and _pending(conn, tid) == [0]
    assert fake_taskbuddy.count("tasks.comment") == comments + 1   # the comment was not posted twice
    assert _assignee(fake_taskbuddy, key) == "press-outreach"


# -- follow-up and closing timing (D9) ------------------------------------------------------------
def test_seven_silent_days_open_one_follow_up_request(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    _, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _sync(conn, outreach_settings, NOW + 7 * DAY - timedelta(minutes=1))
    assert not any(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key))

    ledger = _sync(conn, outreach_settings, NOW + 7 * DAY)
    assert ledger.counts["follow-up requested"] == 1
    assert _comments(fake_taskbuddy, key)[-1].startswith("Follow-up request (2026-12-14)\n\n")
    task = fake_taskbuddy.task(key)
    assert task["status"] == "todo" and _assignee(fake_taskbuddy, key) == "press-outreach"

    _sync(conn, outreach_settings, NOW + 8 * DAY)
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1


def test_a_reply_on_day_six_means_no_follow_up_request(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    _, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kiitos tiedosta.", at=NOW + 6 * DAY)
    _sync(conn, outreach_settings, NOW + 6 * DAY + timedelta(hours=1))
    ledger = _sync(conn, outreach_settings, NOW + 8 * DAY)
    assert "follow-up requested" not in ledger.counts
    assert not any(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key))


def test_no_reply_closes_at_day_21_or_14_days_after_the_follow_up(conn, outreach_settings, fake_gmail,
                                                                 fake_taskbuddy):
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy, name="Ilman Jatkoa")
    tid2, key2, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy, name="Jatkon Saanut")
    _sync(conn, outreach_settings, NOW + 7 * DAY)                        # both get a follow-up request
    _draft(fake_taskbuddy, key2, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")         # only the second one is sent
    _send(conn, outreach_settings, NOW + 10 * DAY)

    _sync(conn, outreach_settings, NOW + 21 * DAY - timedelta(minutes=1))
    assert _thread(conn, tid)["closed_at"] is None
    ledger = _sync(conn, outreach_settings, NOW + 21 * DAY)
    assert ledger.counts["closed: no_reply"] == 1
    assert _thread(conn, tid)["close_reason"] == "no_reply"
    assert fake_taskbuddy.task(key)["status"] == "done"
    assert _comments(fake_taskbuddy, key)[-1].startswith("Closed (2026-12-28): no reply")
    assert _thread(conn, tid2)["closed_at"] is None

    _sync(conn, outreach_settings, NOW + 24 * DAY - timedelta(minutes=1))
    assert _thread(conn, tid2)["closed_at"] is None
    _sync(conn, outreach_settings, NOW + 24 * DAY)
    assert _thread(conn, tid2)["close_reason"] == "no_reply"
    assert fake_taskbuddy.task(key2)["status"] == "done"


def test_a_replied_conversation_closes_14_days_after_its_newest_message(conn, outreach_settings, fake_gmail,
                                                                        fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kiitos, kerro lisää.", at=NOW + 3 * DAY)
    _sync(conn, outreach_settings, NOW + 3 * DAY + timedelta(hours=1))
    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä lisää.\n")
    _send(conn, outreach_settings, NOW + 4 * DAY)
    fake_gmail.auto_reply(gthread, email, at=NOW + 10 * DAY)              # an auto-reply does not extend it

    _sync(conn, outreach_settings, NOW + 18 * DAY - timedelta(minutes=1))
    assert _thread(conn, tid)["closed_at"] is None
    ledger = _sync(conn, outreach_settings, NOW + 18 * DAY)
    assert ledger.counts["closed: replied_closed"] == 1
    assert _thread(conn, tid)["close_reason"] == "replied_closed"
    assert fake_taskbuddy.task(key)["status"] == "done"


def test_a_late_reply_reopens_a_closed_conversation(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _sync(conn, outreach_settings, NOW + 21 * DAY)
    assert _thread(conn, tid)["close_reason"] == "no_reply"
    fake_gmail.reply(gthread, email, "Anteeksi myöhäinen vastaus, kiinnostaa!", at=NOW + 30 * DAY)

    _sync(conn, outreach_settings, NOW + 30 * DAY + timedelta(hours=1))
    thread = _thread(conn, tid)
    assert thread["closed_at"] is None and thread["close_reason"] is None
    assert fake_taskbuddy.task(key)["status"] == "todo"
    assert _assignee(fake_taskbuddy, key) == "press-outreach"
    _sync(conn, outreach_settings, NOW + 31 * DAY)                       # not closed again right away
    assert _thread(conn, tid)["closed_at"] is None


def test_the_agents_opt_out_label_suppresses_and_closes(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "En ole kiinnostunut, älkää kirjoittako minulle.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert _thread(conn, tid)["closed_at"] is None                       # no opt-out word: a reply
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["opt-out"], "assignee": "seppo-puusa"},
                       "press-outreach")

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["opt-out label: closed"] == 1
    assert conn.execute("SELECT reason FROM suppression_list WHERE email = ?", (email,)).fetchone()[0] == \
        "opt-out reply 2026-12-09"
    assert _thread(conn, tid)["close_reason"] == "opt_out"
    assert fake_taskbuddy.task(key)["status"] == "done"
    ledger = _sync(conn, outreach_settings, NOW + 3 * DAY)
    assert "opt-out label: closed" not in ledger.counts


def test_a_declined_follow_up_only_ends_the_task_and_the_timing_closes_the_thread(conn, outreach_settings,
                                                                                 fake_gmail, fake_taskbuddy):
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _sync(conn, outreach_settings, NOW + 7 * DAY)
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["declined"], "assignee": "seppo-puusa"},
                       "press-outreach")
    ledger = _send(conn, outreach_settings, NOW + 7 * DAY + timedelta(hours=1))
    assert ledger.counts["declined: task done"] == 1
    assert _thread(conn, tid)["closed_at"] is None
    assert fake_taskbuddy.task(key)["status"] == "done"

    _sync(conn, outreach_settings, NOW + 21 * DAY)
    assert _thread(conn, tid)["close_reason"] == "no_reply"


def test_a_first_draft_never_approved_expires_after_14_days(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)                # opened at NOW - 1 day
    _draft(fake_taskbuddy, key, approve=False)                          # Seppo never approves it
    _sync(conn, outreach_settings, NOW + 13 * DAY - timedelta(minutes=1))
    assert _thread(conn, tid)["closed_at"] is None

    ledger = _sync(conn, outreach_settings, NOW + 13 * DAY)
    assert ledger.counts["closed: expired"] == 1
    assert _thread(conn, tid)["close_reason"] == "expired"
    assert fake_taskbuddy.task(key)["status"] == "done"
    assert _comments(fake_taskbuddy, key)[-1] == "Closed (2026-12-20): no first message was approved within 14 days."
    _approve(fake_taskbuddy, key)                                       # approved too late: not sent
    _send(conn, outreach_settings, NOW + 14 * DAY)
    assert fake_gmail.count("send") == 0


def test_an_approved_deferred_first_draft_does_not_expire(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, key, _, _ = _conversation(conn, fake_taskbuddy)
    _draft(fake_taskbuddy, key)                                         # approved, waiting on a send limit
    ledger = _sync(conn, outreach_settings, NOW + 20 * DAY)
    assert "closed: expired" not in ledger.counts
    assert _thread(conn, tid)["closed_at"] is None
    assert "approved" in fake_taskbuddy.task(key)["labels"]


# -- CLI ----------------------------------------------------------------------------------------
def test_cli_sync_runs_the_job(conn, outreach_settings, fake_gmail, fake_taskbuddy, capsys):
    _, _, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kiitos!")
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "sync"]) == 0
    assert "outreach_sync: ok" in capsys.readouterr().out
    run = conn.execute("SELECT job, status FROM runs ORDER BY id DESC LIMIT 1").fetchone()
    assert tuple(run) == ("outreach_sync", "ok")
    assert conn.execute("SELECT COUNT(*) FROM outreach_messages WHERE direction = 'in'").fetchone()[0] == 1


def test_cli_sync_fails_when_gmail_is_down(conn, outreach_settings, fake_gmail, fake_taskbuddy, capsys):
    fake_gmail.fail_next("list", 10, 503)
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "sync"]) == 1
    assert "outreach sync: gmail failed" in capsys.readouterr().out


def test_not_configured_sync_is_skipped_with_exit_0(settings, capsys):
    assert cli.main(["--settings", str(settings.path), "outreach", "sync"]) == 0
    assert capsys.readouterr().out.startswith("outreach sync: skipped (not configured: OUTREACH_GMAIL_CLIENT_ID,")
    assert not settings.database.exists()


# -- every Gmail thread of a conversation (review M2) ---------------------------------------------
def test_mail_in_the_earlier_gmail_thread_still_matches_and_erasure_trashes_both(conn, outreach_settings, fake_gmail,
                                                                                fake_taskbuddy):
    from press_db import people

    tid, key, jid, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    new = fake_gmail.new_message(email, "Kysymys", "Hei, mikä on halvin pörssisähkö nyt?", at=NOW + 2 * DAY)
    new_thread = fake_gmail.messages[new]["threadId"]
    _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert _thread(conn, tid)["gmail_thread_id"] == new_thread
    rows = conn.execute("SELECT direction, kind, gmail_thread_id FROM outreach_messages WHERE thread_id = ? "
                        "ORDER BY id", (tid,)).fetchall()
    assert [tuple(r) for r in rows] == [("out", "first", gthread), ("in", "manual", new_thread)]

    # A colleague answers in the original thread, from another address: still this conversation,
    # and the answer goes where they wrote (V4).
    fake_gmail.reply(gthread, "uutisdeski@example.fi", "Välitin tämän toimitukselle.", at=NOW + 3 * DAY)
    ledger = _sync(conn, outreach_settings, NOW + 3 * DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1
    assert _inbound(conn, tid) == [("manual", "received"), ("reply", "received")]
    assert _thread(conn, tid)["gmail_thread_id"] == gthread

    # Seppo answers in the original thread by hand: recorded as well.
    fake_gmail.send_by_hand(gthread, "uutisdeski@example.fi", "Kiitos!", at=NOW + 3 * DAY + timedelta(hours=2))
    assert _sync(conn, outreach_settings, NOW + 3 * DAY + timedelta(hours=3)).counts["sent: manual"] == 1

    people.delete(conn, jid, "pyyntö")
    leftovers = {r[0] for r in conn.execute("SELECT value FROM erasure_leftovers WHERE kind = 'gmail_thread'")}
    assert leftovers == {gthread, new_thread}
    assert conn.execute("SELECT COUNT(*) FROM outreach_messages WHERE thread_id = ? AND gmail_thread_id IS NOT NULL",
                        (tid,)).fetchone()[0] == 0
    people.erasure_cleanup(conn, TaskBuddy(outreach_settings), Gmail(outreach_settings))
    assert all("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())


def test_mail_after_an_erasure_is_trashed_by_sync_and_the_rerun_finds_nothing(conn, outreach_settings, fake_gmail,
                                                                               fake_taskbuddy):
    """D21/D22: after the erasure commits, a late reply in the old Gmail thread and a new mail from
    the address match no conversation (ids and addresses are gone): the closed conversation is not
    reopened and nothing is recorded or handed over. Sync trashes both (the address was suppressed
    by the erasure, CodeRabbit people.py:302), so the clean-up rerun after the tick finds nothing."""
    tid, key, jid, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'no_reply' WHERE id = ?",
                 (_ts(NOW + 21 * DAY), tid))
    other = fake_gmail.new_message("muu@example.fi", "Eri asia", "Ei liity.", at=NOW + 21 * DAY)
    people.delete(conn, jid, "pyyntö")
    tb, gmail = TaskBuddy(outreach_settings), Gmail(outreach_settings)
    people.erasure_cleanup(conn, tb, gmail)
    assert key not in fake_taskbuddy.tasks

    comments = fake_taskbuddy.count("tasks.comment")
    late = [fake_gmail.reply(gthread, email, "Vielä yksi asia.", at=NOW + 22 * DAY),
            fake_gmail.new_message(email, "Uusi asia", "Hei, ehtisitkö vastata?", at=NOW + 22 * DAY)]
    ledger = _sync(conn, outreach_settings, NOW + 22 * DAY + timedelta(hours=1))
    assert not [k for k in ledger.counts if k.startswith("inbound:")] and ledger.all_failed() == []
    assert ledger.counts["trashed: mail from an erased address"] == 2
    row = _thread(conn, tid)
    assert (row["close_reason"], row["closed_at"], row["journalist_id"]) == ("no_reply", _ts(NOW + 21 * DAY), None)
    assert _inbound(conn, tid) == [] and fake_taskbuddy.count("tasks.comment") == comments
    assert all("TRASH" in fake_gmail.messages[m]["labelIds"] for m in late)
    assert "TRASH" not in fake_gmail.messages[other]["labelIds"]       # someone else's mail stays
    assert people.erasure_cleanup(conn, tb, gmail)["left"] == 0         # the first sweep's row is confirmed


@pytest.mark.parametrize("reason, trashed", [("deleted: pyyntö", True), ("opt-out reply 2026-12-08", False)])
def test_only_an_erasure_suppression_trashes_later_mail(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                        reason, trashed):
    """CodeRabbit (people.py:302): sync trashes inbound mail from an address the erasure suppressed;
    an opt-out's suppression leaves the mail in Gmail (and the reply is not handed over, D21)."""
    gone = "poistettu@example.fi"
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, ?, ?)", (gone, reason, _ts(NOW)))
    gid = fake_gmail.new_message(gone, "Hei", "Vielä yksi viesti.", at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.all_failed() == []
    assert ("TRASH" in fake_gmail.messages[gid]["labelIds"]) is trashed
    assert ("trashed: mail from an erased address" in ledger.counts) is trashed


def test_mail_from_an_erased_persons_shared_desk_address_stays(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """The erasure suppressed a desk address another journalist still has: its mail is not trashed."""
    _, _, other, desk = _conversation(conn, fake_taskbuddy, name="Ville Muu", email="toimitus@example.fi")
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'deleted: pyyntö', ?)",
                 (desk, _ts(NOW)))
    gid = fake_gmail.new_message(desk, "Tiedote", "Ville Muun asia.", at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert "TRASH" not in fake_gmail.messages[gid]["labelIds"]
    assert "trashed: mail from an erased address" not in ledger.counts


def test_an_approved_answer_draft_is_not_sent_after_an_erasure(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """D21: erasure, then `outreach send` in the same tick before any clean-up ran: the task still
    exists with `approved`, but no conversation has its key, so nothing is claimed or sent and the
    task gets no comment."""
    from test_outreach_send import _out

    tid, key, jid, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kiitos, kerro lisää.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä vastaus.\n")
    sends, comments = fake_gmail.count("send"), len(_comments(fake_taskbuddy, key))
    people.delete(conn, jid, "pyyntö")
    _send(conn, outreach_settings, NOW + 2 * DAY)
    assert fake_gmail.count("send") == sends and [r["kind"] for r in _out(conn, tid)] == ["first"]
    assert len(_comments(fake_taskbuddy, key)) == comments


def test_sync_leaves_the_task_of_an_erased_conversation_alone(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """D21: before the clean-up deletes it, the agent's `opt-out` label and a pending merge notice
    on an erased conversation write nothing: no conversation has the task key any more."""
    tid, key, jid, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["opt-out"]}, "press-outreach")
    conn.execute("UPDATE outreach_threads SET merge_notice = 'pending' WHERE id = ?", (tid,))
    people.delete(conn, jid, "pyyntö")
    comments = _comments(fake_taskbuddy, key)
    ledger = _sync(conn, outreach_settings, NOW + DAY)
    assert "opt-out label: closed" not in ledger.counts and "merged: task closed" not in ledger.counts
    assert _comments(fake_taskbuddy, key) == comments and fake_taskbuddy.task(key)["status"] != "done"


def test_a_reply_from_a_suppressed_address_is_not_handed_over(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """D21: the suppression check runs right before the handoff, so an address suppressed after
    the send (by hand, or by an erasure of a person who shared it) gets no task comment."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'pyyntö', ?)", (email, _ts(NOW)))
    comments = _comments(fake_taskbuddy, key)
    fake_gmail.reply(gthread, email, "Kiinnostavaa!", at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["ignored: suppressed address"] == 1 and "inbound: reply" not in ledger.counts
    assert _comments(fake_taskbuddy, key) == comments and "approved" in fake_taskbuddy.task(key)["labels"]
    assert _inbound(conn, tid) == []


def _die(monkeypatch, cls, name, after=False):
    """The worker is killed in cls.name, once: before the call, or right after it (after=True)."""
    real = getattr(cls, name)
    died = []

    def dying(self, *args, **kwargs):
        if died:
            return real(self, *args, **kwargs)
        died.append(name)
        if after:
            real(self, *args, **kwargs)
        raise RuntimeError("worker killed")

    monkeypatch.setattr(cls, name, dying)
    return died


def test_a_reply_whose_handoff_was_killed_after_the_insert_is_handed_over_by_the_next_sync(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch):
    """D23: the row, the reopen and the answer target are one transaction with handoff_pending = 1.
    The worker dies before any Task Buddy call; `outreach send` then sends nothing on the
    conversation (the approved follow-up would be sent as an answer), and the next sync resumes the
    handoff: approval off, the comment once (text read from Gmail again), the agent assigned."""
    from test_outreach_send import _out

    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")      # an approved follow-up waits
    gid = fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert _inbound(conn, tid) == [("reply", "received")] and _pending(conn, tid) == [1]
    assert "approved" in fake_taskbuddy.task(key)["labels"] and _comments(fake_taskbuddy, key)[-1].startswith("Sent")

    ledger = _send(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert ledger.counts["waiting: reply handoff pending"] == 1
    assert [r["kind"] for r in _out(conn, tid)] == ["first"] and fake_gmail.count("send") == 1

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=3))
    assert ledger.counts["handoff resumed"] == 1 and _pending(conn, tid) == [0]
    task = fake_taskbuddy.task(key)
    assert "approved" not in task["labels"] and _assignee(fake_taskbuddy, key) == "press-outreach"
    replies = [c for c in _comments(fake_taskbuddy, key) if c.startswith("Reply from the journalist")]
    assert replies == [f"Reply from the journalist (2026-12-08)\nGmail message: {gid}\n\nKerro lisää."]


@pytest.mark.parametrize("newer", [False, True])
def test_a_reply_whose_handoff_was_killed_after_the_comment_is_not_replayed(conn, outreach_settings, fake_gmail,
                                                                            fake_taskbuddy, monkeypatch, newer):
    """D23: the worker dies right after the reply comment. The next sync finds the comment by its
    Gmail id: nothing is taken off and nothing posted again. When nothing newer happened since, it
    makes the assignment the dead run did not reach; when the agent drafted an answer and Seppo
    approved it meanwhile, it only clears the flag and the newer approval stays."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "comment", after=True)
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert _pending(conn, tid) == [1] and _assignee(fake_taskbuddy, key) == "seppo-puusa"
    if newer:
        _draft(fake_taskbuddy, key, body="Hei,\n\ntässä luvut.\n")              # written and approved
    comments, updates = len(_comments(fake_taskbuddy, key)), fake_taskbuddy.count("tasks.update")

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert ledger.counts["handoff resumed"] == 1 and _pending(conn, tid) == [0]
    assert len(_comments(fake_taskbuddy, key)) == comments
    if newer:
        assert "approved" in fake_taskbuddy.task(key)["labels"] and _assignee(fake_taskbuddy, key) == "seppo-puusa"
        assert fake_taskbuddy.count("tasks.update") == updates
    else:
        assert _assignee(fake_taskbuddy, key) == "press-outreach" and fake_taskbuddy.task(key)["status"] == "todo"


def test_a_killed_handoff_in_a_second_gmail_thread_keeps_that_thread_as_the_answer_target(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch):
    """CodeRabbit (outreach_sync.py:300): the journalist writes in a new Gmail thread B while the
    original thread A is the answer target, and the worker dies before the handoff. B is already
    the target (same transaction as the row), so the answer approved after the resumed handoff goes
    to B, not A."""
    from test_outreach_send import _out

    tid, key, _, email, thread_a = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    new = fake_gmail.new_message(email, "Toinen kysymys", "Hei, entä kerrostalot?", at=NOW + DAY)
    thread_b = fake_gmail.messages[new]["threadId"]
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert _thread(conn, tid)["gmail_thread_id"] == thread_b != thread_a
    assert _pending(conn, tid) == [1]

    assert _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2)).counts["handoff resumed"] == 1
    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä vastaus.\n")
    assert _send(conn, outreach_settings, NOW + DAY + timedelta(hours=3)).counts["sent: answer"] == 1
    assert _out(conn, tid)[-1]["gmail_thread_id"] == thread_b
    assert fake_gmail.parsed(_out(conn, tid)[-1]["gmail_message_id"])["In-Reply-To"] == \
        fake_gmail.parsed(new)["Message-ID"]


@pytest.mark.parametrize("to_conversation", [True, False])
def test_a_bounce_changes_only_the_address_that_failed(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                       to_conversation):
    """CodeRabbit: the failed recipient comes from the report's Final-Recipient. A bounce of Seppo's
    manual message to a colleague in the thread leaves the conversation and its address alone."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    desk = "uutisdeski@example.fi"
    fake_gmail.reply(gthread, desk, "Välitin tämän.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    manual = fake_gmail.send_by_hand(gthread, desk, "Kiitos!", at=NOW + DAY + timedelta(hours=2))
    rfc = fake_gmail.parsed(manual)["Message-ID"]
    if to_conversation:
        rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ? AND kind = 'first'",
                           (tid,)).fetchone()[0]
    fake_gmail.bounce(rfc, email if to_conversation else desk, at=NOW + DAY + timedelta(hours=3))
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=4))
    invalid = conn.execute("SELECT 1 FROM email_checks WHERE result = 'invalid' AND email IN (?, ?)",
                           (email, desk)).fetchall()
    if to_conversation:
        assert ledger.counts["inbound: bounce"] == 1 and _thread(conn, tid)["close_reason"] == "bounce"
        assert len(invalid) == 1
    else:
        assert "inbound: bounce" not in ledger.counts and invalid == []
        assert _thread(conn, tid)["closed_at"] is None
        assert conn.execute("SELECT 1 FROM contacts WHERE value = ?", (email,)).fetchone()


def test_a_reply_in_the_older_of_two_gmail_threads_is_answered_there(conn, outreach_settings, fake_gmail,
                                                                    fake_taskbuddy):
    """V4b: the journalist wrote first in a new Gmail thread, then answers in the original one; the
    answer target follows the newest message, so the answer goes to the original thread."""
    from test_outreach_send import SUBJECT, _out

    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    new = fake_gmail.new_message(email, "Kysymys", "Hei, mikä on halvin pörssisähkö nyt?", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert _thread(conn, tid)["gmail_thread_id"] == fake_gmail.messages[new]["threadId"]
    fake_gmail.reply(gthread, email, "Ja vielä: lähetätkö luvut?", at=NOW + 2 * DAY)
    _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert _thread(conn, tid)["gmail_thread_id"] == gthread

    _draft(fake_taskbuddy, key, body="Hei,\n\ntässä luvut.\n")
    ledger = _send(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=2))
    assert ledger.counts["sent: answer"] == 1
    answer = _out(conn, tid)[-1]
    assert answer["kind"] == "answer" and answer["gmail_thread_id"] == gthread
    assert fake_gmail.sent()[-1]["Subject"] == f"Re: {SUBJECT}"


@pytest.mark.parametrize("notice", ["before", "after"])
def test_mail_in_a_merged_conversations_thread_goes_to_the_kept_one(conn, outreach_settings, fake_gmail,
                                                                     fake_taskbuddy, notice):
    """V4a: the older conversation was merged into the newer one. A reply in its Gmail thread, read
    before or after the merge notice, and Seppo's own answer there, belong to the kept conversation;
    the merged row stays closed and never reopens."""
    old_tid, old_key, keep, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                   name="Vanha Rivi")
    new_tid, new_key, drop, _ = _conversation(conn, fake_taskbuddy, name="Uusi Rivi", batch="pitch:2026-W50",
                                              kind="pitch")
    conn.execute("UPDATE outreach_threads SET opened_at = ? WHERE id = ?", (_ts(NOW + timedelta(hours=1)), new_tid))
    people.merge(conn, keep, drop)
    assert _thread(conn, old_tid)["merged_into"] == new_tid
    if notice == "after":
        assert _sync(conn, outreach_settings, NOW + timedelta(hours=2)).counts["merged: task closed"] == 1
    fake_gmail.reply(gthread, email, "Kiitos, kerro lisää.", at=NOW + timedelta(hours=3))
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=4))
    assert ledger.counts["inbound: reply"] == 1
    assert _inbound(conn, new_tid) == [("reply", "received")] and _inbound(conn, old_tid) == []
    old = _thread(conn, old_tid)
    assert old["closed_at"] and old["close_reason"] == "merged"
    assert _thread(conn, new_tid)["gmail_thread_id"] == gthread and _thread(conn, new_tid)["closed_at"] is None
    assert _assignee(fake_taskbuddy, new_key) == "press-outreach"
    assert fake_taskbuddy.task(old_key)["status"] == "done"

    fake_gmail.send_by_hand(gthread, email, "Tässä lisää.", at=NOW + timedelta(hours=5))
    assert _sync(conn, outreach_settings, NOW + timedelta(hours=6)).counts["sent: manual"] == 1
    manual = conn.execute("SELECT thread_id FROM outreach_messages WHERE direction = 'out' AND kind = 'manual'"
                          ).fetchall()
    assert [r[0] for r in manual] == [new_tid]
    assert _thread(conn, old_tid)["close_reason"] == "merged"


# -- resumable follow-up handoff (review M4) ------------------------------------------------------
def _follow_up_state(conn, tid):
    return conn.execute("SELECT follow_up_request FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0]


def test_a_follow_up_request_whose_comment_answer_was_lost_is_finished_once(conn, outreach_settings, fake_gmail,
                                                                             fake_taskbuddy):
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.lose_next_response("tasks.comment")     # the comment is posted, its answer lost
    ledger = _sync(conn, outreach_settings, NOW + 7 * DAY)
    assert ledger.all_failed() == ["sync"] and _follow_up_state(conn, tid) == "requested:1"   # draft-1 then
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa"           # not handed over yet

    ledger = _sync(conn, outreach_settings, NOW + 7 * DAY + timedelta(hours=4))
    assert ledger.counts["follow-up requested"] == 1 and _follow_up_state(conn, tid) == "handed"
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1
    assert _assignee(fake_taskbuddy, key) == "press-outreach" and fake_taskbuddy.task(key)["status"] == "todo"

    # Handed: the agent passes the task on; later runs neither comment nor reassign.
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "press-outreach")
    ledger = _sync(conn, outreach_settings, NOW + 8 * DAY)
    assert "follow-up requested" not in ledger.counts and _assignee(fake_taskbuddy, key) == "seppo-puusa"


def test_a_follow_up_request_whose_assignment_failed_is_assigned_by_the_next_run(conn, outreach_settings, fake_gmail,
                                                                                  fake_taskbuddy):
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.fail_next("tasks.update", TaskBuddy.attempts, 503)   # Task Buddy down after the comment
    _sync(conn, outreach_settings, NOW + 7 * DAY)
    assert _follow_up_state(conn, tid) == "requested:1"
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa"

    _sync(conn, outreach_settings, NOW + 7 * DAY + timedelta(hours=4))
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1
    assert _assignee(fake_taskbuddy, key) == "press-outreach" and _follow_up_state(conn, tid) == "handed"


# -- review fixes F1c (M7, M16, M18, M19, M21, merge, follow-up handoff) --------------------------
_OURS = f'<div>Hei,</div><div>markkinakatsaus on julkaistu.</div><div>{FOOTER}</div>'
GMAIL_HTML = ('<div dir="ltr">Kiitos, kiinnostavaa. Lähetätkö luvut?</div><br><div class="gmail_quote">'
              # Swedish Gmail (Svenska Yle, HBL): the attribution has no "wrote"/"kirjoitti" to stop at.
              '<div dir="ltr" class="gmail_attr">Den mån 7 dec. 2026 kl 10:00 skrev Seppo Puusa &lt;<a '
              'href="mailto:s@voltikka.fi">s@voltikka.fi</a>&gt;:<br></div><blockquote class="gmail_quote" '
              f'style="margin:0 0 0 .8ex">{_OURS}</blockquote></div>')
# A client that quotes in a bare blockquote, without any attribution line.
APPLE_HTML = f'<div>Kiitos, lähetä lisää.</div><div><br><blockquote type="cite">{_OURS}</blockquote></div>'

OUTLOOK_HTML = ('<html><body><div>Kiitos, lähetä lisää.</div><div id="appendonsend"></div>'
                '<hr style="display:inline-block;width:98%"><div id="divRplyFwdMsg" dir="ltr"><font>'
                '<b>Från:</b> Seppo Puusa &lt;s@voltikka.fi&gt;<br><b>Skickat:</b> måndag</font>'
                f'<div>&nbsp;</div></div><div>{_OURS}</div></body></html>')
OUTLOOK_OLD_HTML = ('<div class="WordSection1"><p>Kiitos, lähetä lisää.</p><div><div style="border:none;'
                    'border-top:solid #E1E1E1 1.0pt;padding:3.0pt 0cm 0cm 0cm"><p><b>Från:</b> Seppo Puusa</p>'
                    f'</div></div>{_OURS}</div>')


@pytest.mark.parametrize("html, own", [(GMAIL_HTML, "Kiitos, kiinnostavaa. Lähetätkö luvut?"),
                                       (APPLE_HTML, "Kiitos, lähetä lisää."),
                                       (OUTLOOK_HTML, "Kiitos, lähetä lisää."),
                                       (OUTLOOK_OLD_HTML, "Kiitos, lähetä lisää.")],
                         ids=["gmail", "apple", "outlook", "outlook-border-top"])
def test_an_html_reply_quoting_our_footer_is_a_reply_not_an_opt_out(conn, outreach_settings, fake_gmail,
                                                                    fake_taskbuddy, html, own):
    """M7: an HTML-only reply quotes our message, footer "ei kiitos" included; only the own text counts."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply_html(gthread, email, html, at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1 and "inbound: opt_out" not in ledger.counts
    assert _thread(conn, tid)["closed_at"] is None and not conn.execute("SELECT 1 FROM suppression_list").fetchone()
    comment = _comments(fake_taskbuddy, key)[-1]
    assert own in comment and "markkinakatsaus on julkaistu" not in comment and "ei kiitos" not in comment
    assert own_text(html_text(html)) == own


@pytest.mark.parametrize("action", ["delayed", "delivered", "relayed", "expanded"])
def test_a_delivery_report_that_is_not_a_failure_changes_nothing(conn, outreach_settings, fake_gmail,
                                                                 fake_taskbuddy, action):
    """M18: only `Action: failed` marks the address invalid and closes the conversation."""
    tid, key, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    # A generic subject too, so the Action field alone decides.
    fake_gmail.bounce(rfc, email, at=NOW + timedelta(minutes=2), action=action,
                      subject="Delivery Status Notification")
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["inbound: auto"] == 1 and "inbound: bounce" not in ledger.counts
    assert not conn.execute("SELECT 1 FROM email_checks WHERE email = ?", (email,)).fetchone()
    assert conn.execute("SELECT 1 FROM contacts WHERE value = ?", (email,)).fetchone()
    assert _thread(conn, tid)["closed_at"] is None and fake_taskbuddy.task(key)["status"] != "done"
    assert _inbound(conn, tid) == [("auto", "received")]


def test_a_failed_action_bounces_even_with_a_delay_subject(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    tid, _, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    fake_gmail.bounce(rfc, email, at=NOW + timedelta(minutes=2), subject="Delivery delayed, then failed")
    assert _sync(conn, outreach_settings, NOW + timedelta(hours=1)).counts["inbound: bounce"] == 1
    assert _thread(conn, tid)["close_reason"] == "bounce"


def test_a_failed_task_update_after_the_opt_out_label_is_finished_by_the_next_run(conn, outreach_settings,
                                                                                 fake_gmail, fake_taskbuddy):
    """M16: the close is stored, then Task Buddy fails; the next run still ends the task, once."""
    tid, key, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["opt-out"]}, "press-outreach")
    fake_taskbuddy.fail_next("tasks.comment", 1, 503)   # not idempotent: one try
    ledger = _sync(conn, outreach_settings, NOW + DAY)
    assert ledger.all_failed() == ["sync"]
    assert _thread(conn, tid)["close_reason"] == "opt_out"
    assert conn.execute("SELECT 1 FROM suppression_list WHERE email = ?", (email,)).fetchone()
    assert fake_taskbuddy.task(key)["status"] != "done"

    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)                # another day: one comment still
    assert ledger.counts["opt-out label: closed"] == 1
    assert fake_taskbuddy.task(key)["status"] == "done"
    assert sum(c.startswith("Opt-out (") for c in _comments(fake_taskbuddy, key)) == 1
    assert "opt-out label: closed" not in _sync(conn, outreach_settings, NOW + 3 * DAY).counts


def test_a_reply_that_names_an_agent_notifies_nobody(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """M21: the journalist's text goes to the task without a Task Buddy mention; addresses stay."""
    _, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.reply(gthread, email, "Kysy @press-outreach tai @Seppo-Puusa, minuun saa yhteyden "
                                     "maija@example.fi.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    [stored] = [c for c in fake_taskbuddy.task(key)["comments"] if c["body_md"].startswith("Reply from")]
    assert stored["mentions"] == [] and parse_mentions(stored["body_md"]) == []
    assert f"@{ZWJ}press-outreach" in stored["body_md"] and "maija@example.fi" in stored["body_md"]
    assert parse_mentions("Kysy @press-outreach") == ["press-outreach"]      # the parser port does match


def test_a_backlog_longer_than_one_gmail_page_is_read_whole(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """M19: every list call follows nextPageToken (fake page size 2)."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.page_size = 2
    for i in range(5):
        fake_gmail.auto_reply(gthread, email, f"Lomalla {i}.", at=NOW + DAY + timedelta(minutes=i))
    fake_gmail.reply(gthread, email, "Nyt palasin.", at=NOW + DAY + timedelta(minutes=10))
    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert ledger.counts["inbound: auto"] == 5 and ledger.counts["inbound: reply"] == 1
    assert fake_gmail.count("list") >= 4
    assert len(Gmail(outreach_settings).list_ids("in:anywhere")) == len(fake_gmail.messages) == 7


def test_a_resumed_follow_up_request_whose_task_the_agent_has_is_not_assigned_again(conn, outreach_settings,
                                                                                     fake_gmail, fake_taskbuddy):
    """A stopped run assigned the agent but did not store `handed`: no second assignment (it would start
    the agent again)."""
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.act("tasks.comment", {"task": key, "body_md": "Follow-up request (2026-12-14)\n\nDraft one."},
                       "worker")
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach", "status": "todo"}, "seppo-puusa")
    conn.execute("UPDATE outreach_threads SET follow_up_request = 'requested' WHERE id = ?", (tid,))
    updates, assigned = fake_taskbuddy.count("tasks.update"), len(fake_taskbuddy.assignments)
    _sync(conn, outreach_settings, NOW + 7 * DAY + timedelta(hours=4))
    assert _follow_up_state(conn, tid) == "handed"
    assert fake_taskbuddy.count("tasks.update") == updates and len(fake_taskbuddy.assignments) == assigned
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1


def test_a_resumed_follow_up_request_after_the_agent_drafted_never_takes_the_task_back(conn, outreach_settings,
                                                                                       fake_gmail, fake_taskbuddy):
    """V11: the request stored the newest draft slot (requested:1) and stopped before `handed`. The
    agent then wrote draft-2 and handed the task back, and Seppo approved it. A newer slot than the
    stored one means the agent already ran: the request is marked handed, with no reassignment, and
    the approval stays."""
    tid, key, _, _, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_taskbuddy.act("tasks.comment", {"task": key, "body_md": "Follow-up request (2026-12-14)\n\nDraft one."},
                       "worker")
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach", "status": "todo"}, "seppo-puusa")
    conn.execute("UPDATE outreach_threads SET follow_up_request = 'requested:1' WHERE id = ?", (tid,))
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")      # draft-2, handed back, approved
    updates, assigned = fake_taskbuddy.count("tasks.update"), len(fake_taskbuddy.assignments)
    ledger = _sync(conn, outreach_settings, NOW + 7 * DAY + timedelta(hours=4))
    assert ledger.counts["follow-up already drafted"] == 1 and _follow_up_state(conn, tid) == "handed"
    assert fake_taskbuddy.count("tasks.update") == updates and len(fake_taskbuddy.assignments) == assigned
    task = fake_taskbuddy.task(key)
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa" and "approved" in task["labels"]
    assert sum(c.startswith("Follow-up request") for c in _comments(fake_taskbuddy, key)) == 1


def test_a_merge_leaves_one_open_conversation_and_tells_the_closed_task(conn, outreach_settings, fake_gmail,
                                                                        fake_taskbuddy):
    """F1c: both people had an open conversation; the newer stays open, the older closes `merged`, and
    its task gets one comment naming the kept task, also when Task Buddy fails the first time."""
    old_tid, old_key, keep, _ = _conversation(conn, fake_taskbuddy, name="Vanha Rivi")
    new_tid, new_key, drop, _ = _conversation(conn, fake_taskbuddy, name="Uusi Rivi", batch="pitch:2026-W50",
                                              kind="pitch")
    conn.execute("UPDATE outreach_threads SET opened_at = ? WHERE id = ?", (_ts(NOW), new_tid))
    _draft(fake_taskbuddy, old_key, body="Hei,\n\nvanha luonnos.\n")         # approved, never sent
    people.merge(conn, keep, drop)
    assert _thread(conn, old_tid)["close_reason"] == "merged" and _thread(conn, new_tid)["closed_at"] is None
    assert outreach.first_message_block(conn, outreach_settings, keep, _thread(conn, new_tid)["recipient_email"],
                                        "pitch", NOW.date(), new_tid) != "open conversation"

    fake_taskbuddy.fail_next("tasks.comment", 1, 503)   # not idempotent: one try
    _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert _thread(conn, old_tid)["merge_notice"] == "pending"
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=2))
    assert ledger.counts["merged: task closed"] == 1 and _thread(conn, old_tid)["merge_notice"] == "posted"
    task = fake_taskbuddy.task(old_key)
    assert task["status"] == "done" and "approved" not in task["labels"]
    [merged] = [c for c in _comments(fake_taskbuddy, old_key) if c.startswith("Merged (")]
    assert new_key in merged
    _sync(conn, outreach_settings, NOW + timedelta(hours=3))
    assert sum(c.startswith("Merged (") for c in _comments(fake_taskbuddy, old_key)) == 1
    _send(conn, outreach_settings, NOW + timedelta(hours=4))
    assert fake_gmail.count("send") == 0


# -- MIME parts (Greptile #5, CodeRabbit) ---------------------------------------------------------
def _with_attached_mail(email, mailbox, subject, own, attached_text, disposition):
    from email.message import EmailMessage
    from email.utils import make_msgid

    inner = EmailMessage()
    inner["From"], inner["To"], inner["Subject"] = "lukija@example.fi", email, "Palaute"
    inner.set_content(attached_text)
    outer = EmailMessage()
    outer["From"], outer["To"], outer["Subject"] = email, mailbox, f"Re: {subject}"
    outer["Message-ID"] = make_msgid(domain="example.fi")
    outer.set_content(own)
    outer.add_attachment(inner)
    if not disposition:
        del outer.get_payload()[1]["Content-Disposition"]
    return outer


@pytest.mark.parametrize("disposition", [True, False])
def test_a_reply_with_an_attached_email_saying_ei_kiitos_is_a_reply(conn, outreach_settings, fake_gmail,
                                                                     fake_taskbuddy, disposition):
    """Greptile #5: the text of an attached message (message/rfc822, with or without a
    Content-Disposition) is not the journalist's own text, so its "ei kiitos" is no opt-out."""
    from test_outreach_send import SUBJECT

    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    fake_gmail.deliver(_with_attached_mail(email, fake_gmail.mailbox, SUBJECT, "Tässä lukijan viesti, kiinnostaa.",
                                           "Ei kiitos, älä lähetä enää.", disposition),
                       thread_id=gthread, at=NOW + DAY)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1 and "inbound: opt_out" not in ledger.counts
    assert not conn.execute("SELECT 1 FROM suppression_list").fetchone()
    assert _comments(fake_taskbuddy, key)[-1].endswith("Tässä lukijan viesti, kiinnostaa.")


def test_a_bounce_that_returns_the_whole_original_still_finds_the_conversation(conn, outreach_settings, fake_gmail,
                                                                               fake_taskbuddy):
    """The original comes back as a message/rfc822 part and nothing else quotes its Message-ID:
    the attached part's Message-ID finds the conversation, though its text is not read."""
    tid, key, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    b = "dsnboundary"
    raw = (
        "From: Mail Delivery Subsystem <mailer-daemon@example.net>\r\n"
        f"To: {fake_gmail.mailbox}\r\nSubject: Undeliverable\r\nMessage-ID: <dsn1@example.net>\r\n"
        "Auto-Submitted: auto-replied\r\nMIME-Version: 1.0\r\n"
        f'Content-Type: multipart/report; report-type=delivery-status; boundary="{b}"\r\n\r\n'
        f"--{b}\r\nContent-Type: text/plain\r\n\r\nDelivery failed.\r\n"
        f"--{b}\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; example.net\r\n\r\n"
        f"Final-Recipient: rfc822; {email}\r\nAction: failed\r\nStatus: 5.1.1\r\n"
        f"--{b}\r\nContent-Type: message/rfc822\r\n\r\n"
        f"From: {fake_gmail.mailbox}\r\nTo: {email}\r\nSubject: Hei\r\nMessage-ID: {rfc}\r\n\r\nViesti.\r\n"
        f"--{b}--\r\n").encode()
    fake_gmail.deliver(raw, at=NOW + timedelta(minutes=2))
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["inbound: bounce"] == 1 and _thread(conn, tid)["close_reason"] == "bounce"


def test_a_text_part_gmail_gives_as_an_attachment_id_is_fetched(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """CodeRabbit: Gmail gives a large text part only as body.attachmentId; the reply text is
    fetched with messages.attachments.get."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    gid = fake_gmail.reply(gthread, email, "Pitkä vastaus: saisinko luvut?", at=NOW + DAY)
    fake_gmail.externalize(gid)
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["inbound: reply"] == 1 and fake_gmail.count("attachment") >= 1
    assert _comments(fake_taskbuddy, key)[-1].endswith("Pitkä vastaus: saisinko luvut?")


def test_a_bounce_leaves_a_task_its_conversation_no_longer_owns(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                                 monkeypatch):
    """CodeRabbit (outreach_sync.py:251): the task is changed only while the conversation still owns
    it, read right before the update (here the key goes between the close and the task update)."""
    tid, key, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    fake_gmail.bounce(rfc, email, at=NOW + timedelta(minutes=2))
    close = outreach_sync._Sync._close

    def close_then_lose_the_task(self, thread_id, reason):
        close(self, thread_id, reason)
        conn.execute("UPDATE outreach_threads SET tb_task_key = NULL WHERE id = ?", (thread_id,))

    monkeypatch.setattr(outreach_sync._Sync, "_close", close_then_lose_the_task)
    comments = _comments(fake_taskbuddy, key)
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["inbound: bounce"] == 1
    assert _comments(fake_taskbuddy, key) == comments and fake_taskbuddy.task(key)["status"] != "done"


def test_a_plain_text_bounce_without_a_failed_recipient_invalidates_nothing(conn, outreach_settings, fake_gmail,
                                                                            fake_taskbuddy):
    """Lead's addendum 2: an old-style bounce names no failed recipient. No address is marked
    invalid and the conversation stays open; the report is recorded as a bounce and the task gets
    one note for Seppo without any address."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    raw = (f"From: MAILER-DAEMON@mail.example.net\r\nTo: {fake_gmail.mailbox}\r\nSubject: Returned mail\r\n"
           "Message-ID: <plain1@example.net>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain\r\n\r\n"
           f"Your message {rfc} could not be delivered.\r\n").encode()
    fake_gmail.deliver(raw, at=NOW + timedelta(minutes=2))
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert ledger.counts["inbound: bounce, recipient unknown"] == 1 and "inbound: bounce" not in ledger.counts
    assert not conn.execute("SELECT 1 FROM email_checks WHERE email = ?", (email,)).fetchone()
    assert conn.execute("SELECT 1 FROM contacts WHERE value = ?", (email,)).fetchone()
    assert _thread(conn, tid)["closed_at"] is None
    assert _inbound(conn, tid) == [("bounce", "received")]
    note = _comments(fake_taskbuddy, key)[-1]
    assert note.startswith("Bounce with unknown recipient (2026-12-07)") and email not in note
    assert fake_taskbuddy.task(key)["status"] != "done"


def test_a_bounce_matches_only_the_returned_originals_own_message_id(conn, outreach_settings, fake_gmail,
                                                                    fake_taskbuddy):
    """CodeRabbit (mail.py:344): the returned original (an untracked message) encloses one of our
    sends as an attachment. Only the original's own Message-ID is matched, so the enclosed send's
    conversation is not closed as a bounce."""
    tid, key, _, email, _ = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    rfc = conn.execute("SELECT rfc_message_id FROM outreach_messages WHERE thread_id = ?", (tid,)).fetchone()[0]
    b, inner = "dsnb", "innerb"
    raw = (
        "From: Mail Delivery Subsystem <mailer-daemon@example.net>\r\n"
        f"To: {fake_gmail.mailbox}\r\nSubject: Undeliverable\r\nMessage-ID: <dsn2@example.net>\r\n"
        "MIME-Version: 1.0\r\n"
        f'Content-Type: multipart/report; report-type=delivery-status; boundary="{b}"\r\n\r\n'
        f"--{b}\r\nContent-Type: text/plain\r\n\r\nDelivery failed.\r\n"
        f"--{b}\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; example.net\r\n\r\n"
        f"Final-Recipient: rfc822; {email}\r\nAction: failed\r\nStatus: 5.1.1\r\n"
        f"--{b}\r\nContent-Type: message/rfc822\r\n\r\n"
        f"From: {fake_gmail.mailbox}\r\nTo: {email}\r\nSubject: Fwd\r\nMessage-ID: <untracked@voltikka.fi>\r\n"
        f'MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary="{inner}"\r\n\r\n'
        f"--{inner}\r\nContent-Type: text/plain\r\n\r\nKatso liite.\r\n"
        f"--{inner}\r\nContent-Type: message/rfc822\r\n\r\n"
        f"From: {fake_gmail.mailbox}\r\nTo: {email}\r\nSubject: Hei\r\nMessage-ID: {rfc}\r\n\r\nViesti.\r\n"
        f"--{inner}--\r\n--{b}--\r\n").encode()
    fake_gmail.deliver(raw, at=NOW + timedelta(minutes=2))
    msg = Gmail(outreach_settings).get(max(fake_gmail.messages, key=lambda i: fake_gmail.messages[i]["seq"]))
    assert msg.attached_message_ids == ["<untracked@voltikka.fi>"]
    ledger = _sync(conn, outreach_settings, NOW + timedelta(hours=1))
    assert "inbound: bounce" not in ledger.counts and ledger.counts["ignored: unmatched delivery report"] == 1
    assert _thread(conn, tid)["closed_at"] is None


def test_an_attachment_404_fails_the_sync_and_outreach_mail_sends_nothing(conn, outreach_settings, fake_gmail,
                                                                          fake_taskbuddy, capsys):
    """CodeRabbit (mail.py:143): the reply's text is a part Gmail serves by attachmentId and that
    read answers 404. The message exists, so it is not passed over as deleted: sync fails, nothing
    is recorded, `outreach mail` sends no approved follow-up, and the next sync reads it (an
    opt-out here). A missing message itself is still NotFound."""
    from press_db.apis import ApiError, NotFound

    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    _draft(fake_taskbuddy, key, body=f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")      # approved follow-up
    gid = fake_gmail.reply(gthread, email, "Ei kiitos.", at=NOW + DAY)
    fake_gmail.externalize(gid)
    fake_gmail.fail_next("attachment", 1, 404)
    gmail = Gmail(outreach_settings)
    with pytest.raises(ApiError) as caught:
        gmail.get(gid)
    assert not isinstance(caught.value, NotFound)
    with pytest.raises(NotFound):
        gmail.get("ffffffff")

    fake_gmail.fail_next("attachment", 1, 404)
    sends = fake_gmail.count("send")
    assert cli.job_outreach_mail(conn, outreach_settings) == ["failed"]
    assert fake_gmail.count("send") == sends and _inbound(conn, tid) == []
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["inbound: opt_out"] == 1


# -- PR #67 round 3 (CodeRabbit) ------------------------------------------------------------------
def test_a_resumed_handoff_whose_reply_left_gmail_tells_the_task_and_assigns_the_owner(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch):
    """CodeRabbit (AGENTS.md:482): a handoff killed after the insert, and the reply then deleted
    from Gmail. The resume does not clear silently: the task gets a comment naming the press.db row,
    the owner gets the task (the agent cannot draft from a reply it cannot read), the flag clears,
    and the ledger counts it as its own outcome, not `task missing`."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    gid = fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    row_id = conn.execute("SELECT id FROM outreach_messages WHERE gmail_message_id = ?", (gid,)).fetchone()[0]
    del fake_gmail.messages[gid]                                        # gone from Gmail for good

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert ledger.counts["handoff resumed: reply gone from Gmail"] == 1
    assert "task missing" not in ledger.counts and "handoff resumed" not in ledger.counts
    assert _pending(conn, tid) == [0] and ledger.all_failed() == []
    replies = [c for c in _comments(fake_taskbuddy, key) if c.startswith("Reply from the journalist")]
    assert replies == [f"Reply from the journalist (2026-12-08)\nGmail message: {gid}\n\n"
                       f"The reply is no longer in Gmail; see press.db message {row_id} (outreach_messages)."]
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa" and fake_taskbuddy.task(key)["status"] == "todo"
    assert "approved" not in fake_taskbuddy.task(key)["labels"]


def test_late_mail_from_an_erased_address_trashes_only_that_message(conn, outreach_settings, fake_gmail,
                                                                      fake_taskbuddy):
    """CodeRabbit (outreach_sync.py:218): the erased address writes into a Gmail thread that also
    holds another journalist's mail (a reply-all). Only the late message goes to the trash."""
    gone = "poistettu@example.fi"
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'deleted: pyyntö', ?)",
                 (gone, _ts(NOW)))
    other = fake_gmail.new_message("kollega@example.fi", "Yhteinen aihe", "Kollegan viesti.", at=NOW + DAY)
    shared = fake_gmail.messages[other]["threadId"]
    late = fake_gmail.reply(shared, gone, "Vastaan kaikille.", at=NOW + DAY + timedelta(minutes=5))
    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    assert ledger.counts["trashed: mail from an erased address"] == 1 and ledger.all_failed() == []
    assert "TRASH" in fake_gmail.messages[late]["labelIds"]
    assert "TRASH" not in fake_gmail.messages[other]["labelIds"]
    assert fake_gmail.count("trash") == 0 and fake_gmail.count("trash_message") == 1


def test_an_erasure_after_an_opt_out_still_trashes_later_mail(conn, outreach_settings, fake_gmail, fake_taskbuddy):
    """CodeRabbit (people.py:261): the journalist opted out first, then asked for erasure. The
    erasure's `deleted:` reason replaces the opt-out's, so sync trashes mail that comes later."""
    tid, key, jid, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'opt-out reply 2026-12-08', ?)",
                 (email, _ts(NOW + DAY)))
    people.delete(conn, jid, "pyyntö")
    assert conn.execute("SELECT reason FROM suppression_list WHERE email = ?", (email,)).fetchone()[0] == \
        "deleted: pyyntö"
    late = fake_gmail.new_message(email, "Vielä", "Hei vielä kerran.", at=NOW + 2 * DAY)
    ledger = _sync(conn, outreach_settings, NOW + 2 * DAY + timedelta(hours=1))
    assert ledger.counts["trashed: mail from an erased address"] == 1
    assert "TRASH" in fake_gmail.messages[late]["labelIds"]


# -- PR #67 round 4 (CodeRabbit) ------------------------------------------------------------------
def test_a_gone_reply_handoff_assigns_the_owner_even_when_the_agent_has_the_task(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch):
    """CodeRabbit (outreach_sync.py:353): the resume that found the reply gone from Gmail posted its
    comment and was killed before the owner assignment, while the agent held the task. The next
    sync finds the comment; the agent holding the task is not a handover, so it assigns the owner."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    gid = fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    del fake_gmail.messages[gid]                                        # gone from Gmail for good
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach"}, "seppo-puusa")
    _die(monkeypatch, TaskBuddy, "comment", after=True)
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert _pending(conn, tid) == [1] and _assignee(fake_taskbuddy, key) == "press-outreach"

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=3))
    assert ledger.counts["handoff resumed: reply gone from Gmail"] == 1 and _pending(conn, tid) == [0]
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa" and fake_taskbuddy.task(key)["status"] == "todo"
    assert sum(c.startswith("Reply from the journalist") for c in _comments(fake_taskbuddy, key)) == 1


@pytest.mark.parametrize("by_label", [False, True])
def test_a_manual_send_after_an_opt_out_keeps_the_opt_out(conn, outreach_settings, fake_gmail, fake_taskbuddy,
                                                          by_label):
    """CodeRabbit (outreach_sync.py:415): Seppo writes by hand in a conversation the journalist
    opted out of (an opt-out reply, or the agent's label with no opt-out row). The message is
    recorded, but the conversation stays closed as an opt-out, the month still counts the opt-out,
    and the done task is not set waiting on a reply."""
    from press_db.outreach_tally import month_tally

    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    if by_label:
        fake_gmail.reply(gthread, email, "En ole kiinnostunut, älkää kirjoittako minulle.", at=NOW + DAY)
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
        fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["opt-out"], "assignee": "seppo-puusa"},
                           "press-outreach")
    else:
        fake_gmail.reply(gthread, email, "Ei kiitos.", at=NOW + DAY)
    _sync(conn, outreach_settings, NOW + 2 * DAY)
    assert _thread(conn, tid)["close_reason"] == "opt_out" and month_tally(conn, "2026-12")[0]["opt_outs"] == 1
    comments = list(_comments(fake_taskbuddy, key))
    gid = fake_gmail.send_by_hand(gthread, email, "Selvä, en kirjoita enää.", at=NOW + 3 * DAY)

    ledger = _sync(conn, outreach_settings, NOW + 3 * DAY + timedelta(hours=1))
    assert ledger.counts["sent: manual after an opt-out"] == 1 and "sent: manual" not in ledger.counts
    row = conn.execute("SELECT direction, kind, state FROM outreach_messages WHERE gmail_message_id = ?",
                       (gid,)).fetchone()
    assert tuple(row) == ("out", "manual", "sent")
    thread = _thread(conn, tid)
    assert thread["close_reason"] == "opt_out" and thread["closed_at"]
    assert month_tally(conn, "2026-12")[0]["opt_outs"] == 1
    assert fake_taskbuddy.task(key)["status"] == "done" and _comments(fake_taskbuddy, key) == comments
    _sync(conn, outreach_settings, NOW + 20 * DAY)                      # no timing on a reopened conversation
    assert _thread(conn, tid)["close_reason"] == "opt_out" and fake_taskbuddy.task(key)["status"] == "done"


# -- PR #67 round 5 (CodeRabbit) ------------------------------------------------------------------
@pytest.mark.parametrize("newer", ["approval", "draft"])
def test_a_gone_reply_handoff_leaves_a_task_with_a_newer_approval_or_draft_alone(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch, newer):
    """CodeRabbit round 5 (outreach_sync.py): the resume that found the reply gone from Gmail posted
    its comment and was killed before the owner assignment. Then Seppo approved and gave the task
    to the agent, or the agent wrote a newer draft and kept the task. The next sync runs the normal
    path's newer-approval and newer-draft checks: it does not hand the task to the owner, so the
    owner never gets a task that still reads `approved`."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    gid = fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    del fake_gmail.messages[gid]                                        # gone from Gmail for good
    _die(monkeypatch, TaskBuddy, "comment", after=True)
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert _pending(conn, tid) == [1] and "approved" not in fake_taskbuddy.task(key)["labels"]
    if newer == "approval":
        _approve(fake_taskbuddy, key)
    else:
        slot = fake_taskbuddy.write_draft(key, "Markkinakatsaus", "hintojen lasku",
                                          f"Hei,\n\npalaan vielä.\n\n{FOOTER}\n")
        posted = next(c["created_at"] for c in fake_taskbuddy.task(key)["comments"]
                      if c["body_md"].startswith("Reply from the journalist"))
        later = datetime.fromisoformat(posted) + timedelta(seconds=1)   # the fake can write both in one ms
        fake_taskbuddy.docs[f"tasks/{key}/draft-{slot}.md"]["updated_at"] = later.isoformat()
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "press-outreach"}, "seppo-puusa")
    labels = fake_taskbuddy.task(key)["labels"]

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=3))
    assert ledger.counts["handoff resumed: reply gone from Gmail"] == 1 and _pending(conn, tid) == [0]
    assert _assignee(fake_taskbuddy, key) == "press-outreach" and fake_taskbuddy.task(key)["labels"] == labels
    assert sum(c.startswith("Reply from the journalist") for c in _comments(fake_taskbuddy, key)) == 1


# -- PR #67 round 6 (CodeRabbit) ------------------------------------------------------------------
def test_a_gone_reply_handoff_sets_todo_when_the_owner_already_has_the_task(
        conn, outreach_settings, fake_gmail, fake_taskbuddy, monkeypatch):
    """CodeRabbit round 6 (outreach_sync.py:360): the sent task is still the owner's and `waiting`.
    The resume that found the reply gone from Gmail posted its comment and was killed before setting
    `todo`. The owner holding the task is not a finished handoff: the next sync sets only the status
    to `todo` (the assignee stays) and clears the flag, so the task returns to the owner's queue."""
    tid, key, _, email, gthread = _sent(conn, outreach_settings, fake_gmail, fake_taskbuddy)
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa" and fake_taskbuddy.task(key)["status"] == "waiting"
    gid = fake_gmail.reply(gthread, email, "Kerro lisää.", at=NOW + DAY)
    _die(monkeypatch, TaskBuddy, "get_task")
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=1))
    del fake_gmail.messages[gid]                                        # gone from Gmail for good
    _die(monkeypatch, TaskBuddy, "comment", after=True)
    with pytest.raises(RuntimeError):
        _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=2))
    assert _pending(conn, tid) == [1] and _assignee(fake_taskbuddy, key) == "seppo-puusa"
    assert fake_taskbuddy.task(key)["status"] == "waiting"

    ledger = _sync(conn, outreach_settings, NOW + DAY + timedelta(hours=3))
    assert ledger.counts["handoff resumed: reply gone from Gmail"] == 1 and _pending(conn, tid) == [0]
    assert _assignee(fake_taskbuddy, key) == "seppo-puusa" and fake_taskbuddy.task(key)["status"] == "todo"
    assert "approved" not in fake_taskbuddy.task(key)["labels"]
    assert sum(c.startswith("Reply from the journalist") for c in _comments(fake_taskbuddy, key)) == 1
