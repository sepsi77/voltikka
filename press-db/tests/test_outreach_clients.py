"""VOL-58 U2 + U3: outreach tables, the Gmail and Task Buddy clients, against the fake servers."""

import base64
import sqlite3
from datetime import UTC, datetime, timedelta
from email import policy
from email.message import EmailMessage
from email.parser import BytesParser

import pytest

from press_db.apis import ApiError, Conflict, NotFound, Uncertain
from press_db.db import MIGRATIONS, connect, migrate, now
from press_db.mail import Gmail, compose
from press_db.taskbuddy import TaskBuddy, draft_slot, marker_line


# -- migration 007 -------------------------------------------------------------------------
def _columns(conn, table):
    return {r[1] for r in conn.execute(f"PRAGMA table_info({table})")}


def test_migration_007_creates_the_outreach_tables(conn):
    assert {"journalist_id", "batch_key", "kind", "recipient_email", "outlet_id", "tb_task_key",
            "gmail_thread_id", "opened_at", "closed_at", "close_reason", "marker"} <= _columns(conn, "outreach_threads")
    assert {"thread_id", "direction", "kind", "draft_slot", "angle", "rfc_message_id", "gmail_message_id",
            "gmail_thread_id", "state", "at"} <= _columns(conn, "outreach_messages")
    insert = ("INSERT INTO outreach_threads (journalist_id, batch_key, kind, opened_at, marker) "
              "VALUES (?, ?, 'pitch', 'x', ?)")
    conn.execute(insert, (1, "pitch:2026-W49", "outreach:pitch:2026-W49:1"))
    conn.execute(insert, (None, "pitch:2026-W49", None))
    conn.execute(insert, (None, "pitch:2026-W49", None))      # erased rows: NULL markers are distinct
    with pytest.raises(sqlite3.IntegrityError):
        conn.execute(insert, (2, "pitch:2026-W49#merged-1", "outreach:pitch:2026-W49:1"))
    assert "links_voltikka" in _columns(conn, "articles")


def test_migration_007_reaches_a_database_at_version_6(tmp_path):
    path = tmp_path / "old.db"
    old = sqlite3.connect(path, isolation_level=None)
    old.execute("CREATE TABLE schema_version (version INTEGER PRIMARY KEY, applied_at TEXT)")
    for file in sorted(MIGRATIONS.glob("*.sql")):
        version = int(file.name.split("_", 1)[0])
        if version <= 6:
            for statement in file.read_text().split(";\n"):
                if statement.strip():
                    old.execute(statement)
            old.execute("INSERT INTO schema_version VALUES (?, 'x')", (version,))
    old.execute("INSERT INTO outlets (key, name) VALUES ('yle', 'Yle')")
    old.execute("INSERT INTO articles (topic, canonical_url, outlet_id, discovered_at, discovered_via) "
                "VALUES ('t', 'https://yle.fi/a/1', 1, 'x', 'rss')")
    migrate(old)
    assert max(r[0] for r in old.execute("SELECT version FROM schema_version")) == 7
    assert old.execute("SELECT links_voltikka FROM articles").fetchone()[0] is None
    assert "outreach_threads" in {r[0] for r in old.execute("SELECT name FROM sqlite_master WHERE type = 'table'")}


def _thread(conn, journalist_id, batch="review:2026-11"):
    return conn.execute(
        "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, opened_at) "
        "VALUES (?, ?, 'review', 'a@yle.fi', 1, ?)", (journalist_id, batch, now())).lastrowid


def _message(conn, thread_id, direction="out", slot=1, gmail_id=None, kind="first", state="sending"):
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, gmail_message_id, state, at) "
                 "VALUES (?, ?, ?, ?, ?, ?, ?)", (thread_id, direction, kind, slot, gmail_id, state, now()))


def test_outreach_rows_survive_the_journalist_and_claim_one_send_per_slot(conn):
    outlet = conn.execute("SELECT id FROM outlets WHERE key = 'yle'").fetchone()[0]
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id) VALUES ('Maija M', 'maija m', ?)",
                       (outlet,)).lastrowid
    tid = _thread(conn, jid)
    with pytest.raises(sqlite3.IntegrityError):
        _thread(conn, jid)                                 # one conversation per batch and journalist
    _thread(conn, jid, "pitch:2026-W50")
    # No foreign key: deleting the journalist neither fails nor removes the conversation; people.delete
    # anonymises the rows itself (journalist_id NULL), and NULLs do not collide.
    conn.execute("DELETE FROM journalists WHERE id = ?", (jid,))
    assert conn.execute("SELECT journalist_id FROM outreach_threads WHERE id = ?", (tid,)).fetchone()[0] == jid
    conn.execute("UPDATE outreach_threads SET journalist_id = NULL")
    _thread(conn, None)
    _message(conn, tid, slot=1)
    with pytest.raises(sqlite3.IntegrityError):
        _message(conn, tid, slot=1)                        # the send claim: one out row per draft slot
    _message(conn, tid, slot=2)
    _message(conn, tid, direction="in", slot=None, gmail_id="g1", kind="reply", state="received")
    _message(conn, tid, direction="out", slot=None, gmail_id="g2", kind="manual", state="sent")
    _message(conn, tid, direction="out", slot=None, gmail_id="g3", kind="manual", state="sent")
    with pytest.raises(sqlite3.IntegrityError):
        _message(conn, tid, direction="in", slot=None, gmail_id="g1", kind="reply", state="received")


# -- compose -------------------------------------------------------------------------------
def test_compose_sets_threading_headers_and_keeps_the_subject():
    raw = compose("outreach@voltikka.fi", "Seppo Puusa | Voltikka", "maija@yle.fi", "Re: Sähkön hinta",
                  "Hei Maija,\n\nkiitos vastauksesta. Äöå €.\n", "outreach.3.2.abc@voltikka.fi",
                  in_reply_to="<reply-1@yle.fi>", references=["<outreach.3.1.x@voltikka.fi>", "reply-1@yle.fi"])
    msg = BytesParser(policy=policy.default).parsebytes(raw)
    assert msg["From"].addresses[0].display_name == "Seppo Puusa | Voltikka"
    assert msg["From"].addresses[0].addr_spec == "outreach@voltikka.fi"
    assert msg["To"] == "maija@yle.fi"
    assert msg["Subject"] == "Re: Sähkön hinta"
    assert msg["Message-ID"] == "<outreach.3.2.abc@voltikka.fi>"
    assert msg["In-Reply-To"] == "<reply-1@yle.fi>"
    assert msg["References"] == "<outreach.3.1.x@voltikka.fi> <reply-1@yle.fi>"
    assert msg["Date"].datetime.tzinfo is not None
    assert msg.get_content_type() == "text/plain" and msg.get_content_charset() == "utf-8"
    assert msg.get_content().replace("\r\n", "\n") == "Hei Maija,\n\nkiitos vastauksesta. Äöå €.\n"
    assert b"\r\n" in raw and all(b < 128 for b in raw)    # RFC 5322: CRLF, 7-bit on the wire

    first = BytesParser(policy=policy.default).parsebytes(
        compose("outreach@voltikka.fi", "Seppo Puusa | Voltikka", "maija@yle.fi", "Sähkön hinta", "x", "<m@voltikka.fi>"))
    assert first["Subject"] == "Sähkön hinta" and first["In-Reply-To"] is None and first["References"] is None


# -- Gmail ---------------------------------------------------------------------------------
@pytest.fixture
def gmail(outreach_settings):
    return Gmail(outreach_settings)


def _first(gmail, to="maija@yle.fi", mid="outreach.1.1.r@voltikka.fi", subject="Sähkön hinta"):
    raw = compose(gmail.sender, gmail.sender_name, to, subject, "Hei,\n\nviesti.\n", mid)
    return gmail.send(raw)


def test_gmail_send_reply_and_read_back_one_thread(gmail, fake_gmail):
    sent = _first(gmail)
    assert set(sent) == {"id", "threadId"}
    reply_id = fake_gmail.reply(sent["threadId"], "Maija.M@Yle.fi", "Kiitos, palaan tähän.", name="Maija M")
    second = gmail.send(compose(gmail.sender, gmail.sender_name, "maija@yle.fi", "Re: Sähkön hinta", "Hyvä.",
                                "outreach.1.2.r@voltikka.fi", in_reply_to="<outreach.1.1.r@voltikka.fi>",
                                references="<outreach.1.1.r@voltikka.fi>"), thread_id=sent["threadId"])
    assert second["threadId"] == sent["threadId"]
    assert [m["id"] for m in fake_gmail.thread(sent["threadId"])] == [sent["id"], reply_id, second["id"]]

    reply = gmail.get(reply_id)
    assert reply.thread_id == sent["threadId"] and reply.from_addr == "maija.m@yle.fi"
    assert reply.to_addrs == [fake_gmail.mailbox]
    assert reply.subject == "Re: Sähkön hinta"
    assert reply.header("in-reply-to") == "<outreach.1.1.r@voltikka.fi>" == reply.header("IN-REPLY-TO")
    assert reply.text.startswith("Kiitos, palaan tähän.") and "> Hei," in reply.text
    assert reply.label_ids == ["INBOX", "UNREAD"]
    assert datetime.strptime(reply.date, "%Y-%m-%dT%H:%M:%SZ")
    mine = gmail.get(sent["id"])
    assert mine.rfc_message_id == "<outreach.1.1.r@voltikka.fi>" and mine.label_ids == ["SENT"]
    assert mine.text == "Hei,\n\nviesti." and mine.subject == "Sähkön hinta"


def test_gmail_token_is_fetched_once_and_renewed_after_401(gmail, fake_gmail):
    _first(gmail)
    gmail.list_ids("in:sent")
    gmail.list_ids("in:inbox")
    assert fake_gmail.token_requests == 1
    fake_gmail.expire_tokens()
    assert len(gmail.list_ids("in:sent")) == 1
    assert fake_gmail.token_requests == 2


def test_gmail_token_error_names_the_code_not_the_secret(outreach_settings, fake_gmail, monkeypatch):
    fake_gmail.refresh_token = "another-token"
    gmail = Gmail(outreach_settings)
    with pytest.raises(ApiError) as exc:
        gmail.list_ids("in:inbox")
    assert exc.value.status == 400 and "invalid_grant" in str(exc.value)
    assert "test-refresh-token" not in str(exc.value) and "test-client-secret" not in str(exc.value)


def test_gmail_search_terms_and_pages(gmail, fake_gmail):
    old = datetime.now(UTC) - timedelta(days=5)
    early = fake_gmail.new_message("liisa@mt.fi", "Kysymys", "Hei", at=old)
    sent = _first(gmail, mid="outreach.2.1.q@voltikka.fi")
    reply = fake_gmail.reply(sent["threadId"], "maija@yle.fi", "Vastaus")
    other = fake_gmail.new_message("liisa@mt.fi", "Toinen", "Hei taas")
    cutoff = int((old + timedelta(days=1)).timestamp())
    assert gmail.list_ids("in:inbox") == [other, reply, early]
    assert gmail.list_ids(f"in:inbox after:{cutoff}") == [other, reply]
    assert gmail.list_ids("in:sent") == [sent["id"]]
    assert gmail.list_ids("rfc822msgid:outreach.2.1.q@voltikka.fi") == [sent["id"]]
    assert gmail.list_ids(f"in:sent after:{cutoff} rfc822msgid:outreach.2.1.q@voltikka.fi") == [sent["id"]]
    fake_gmail.page_size = 2
    assert gmail.list_ids("in:inbox") == [other, reply, early]
    assert gmail.list_ids("in:inbox", max_results=2) == [other, reply]
    assert fake_gmail.count("list") == 8
    with pytest.raises(ApiError) as exc:
        gmail.list_ids("is:unread")
    assert exc.value.status == 400


def test_gmail_find_by_message_id_and_trash(gmail, fake_gmail):
    sent = _first(gmail, mid="outreach.4.1.z@voltikka.fi")
    found = gmail.find_by_rfc_message_id("<outreach.4.1.z@voltikka.fi>")
    assert found.id == sent["id"]
    assert gmail.find_by_rfc_message_id("outreach.4.9.z@voltikka.fi") is None
    fake_gmail.reply(sent["threadId"], "maija@yle.fi", "Vastaus")
    gmail.trash_thread(sent["threadId"])
    assert gmail.list_ids("in:inbox") == [] and gmail.list_ids("in:sent") == []
    assert all("TRASH" in m["labelIds"] for m in fake_gmail.thread(sent["threadId"]))
    with pytest.raises(NotFound):
        gmail.trash_thread("nope")
    with pytest.raises(NotFound):
        gmail.get("nope")


def test_gmail_reads_auto_replies_bounces_and_html(gmail, fake_gmail):
    sent = _first(gmail, mid="outreach.5.1.b@voltikka.fi")
    auto = gmail.get(fake_gmail.auto_reply(sent["threadId"], "maija@yle.fi"))
    assert auto.header("auto-submitted") == "auto-replied" and auto.header("x-autoreply") == "yes"
    only_x = gmail.get(fake_gmail.auto_reply(sent["threadId"], "maija@yle.fi", headers={"X-Autoreply": "yes"}))
    assert only_x.header("Auto-Submitted") is None and only_x.header("X-Autoreply") == "yes"

    bounce = gmail.get(fake_gmail.bounce("<outreach.5.1.b@voltikka.fi>", "maija@yle.fi"))
    assert bounce.from_addr == "mailer-daemon@googlemail.com" and bounce.thread_id != sent["threadId"]
    assert "<outreach.5.1.b@voltikka.fi>" in bounce.text and "Address not found" in bounce.text

    html = EmailMessage()
    html["From"], html["To"], html["Subject"] = "Uutiset <news@hs.fi>", fake_gmail.mailbox, "=?utf-8?q?S=C3=A4hk=C3=B6?="
    html.set_content("<p>Hei <b>Seppo</b></p>", subtype="html")
    msg = gmail.get(fake_gmail.deliver(html))
    assert msg.subject == "Sähkö" and "Hei" in msg.text and "Seppo" in msg.text and "<b>" not in msg.text

    hand = gmail.get(fake_gmail.send_by_hand(sent["threadId"], "maija@yle.fi", "Vastasin käsin."))
    assert hand.label_ids == ["SENT"] and hand.thread_id == sent["threadId"] and hand.text == "Vastasin käsin."


def test_gmail_reads_a_windows_1252_reply_as_gmail_serves_it(gmail, fake_gmail):
    # Outlook sends Windows-1252; Gmail serves the text as UTF-8 and keeps the charset header.
    reply = EmailMessage()
    reply["From"], reply["To"], reply["Subject"] = "Jan <jan@lehti.fi>", fake_gmail.mailbox, "VS: Juttuvinkki"
    reply.set_content("Laitan lähettämäsi materiaalin talteen. Hyvää joulua!", charset="windows-1252")
    reply.add_alternative("<p>Laitan lähettämäsi materiaalin talteen.</p>", subtype="html", charset="windows-1252")
    msg = gmail.get(fake_gmail.deliver(reply))
    assert "lähettämäsi" in msg.text and "Hyvää joulua" in msg.text and "Ã" not in msg.text


def test_parse_message_falls_back_to_the_declared_charset_for_bytes_that_are_not_utf8():
    from press_db.mail import parse_message

    data = base64.urlsafe_b64encode("Kiitos, hyvää joulua!".encode("windows-1252")).decode()
    msg = parse_message({"id": "m1", "threadId": "t1", "labelIds": ["INBOX"], "internalDate": "0", "payload": {
        "mimeType": "text/plain", "filename": "",
        "headers": [{"name": "From", "value": "jan@lehti.fi"},
                    {"name": "Content-Type", "value": 'text/plain; charset="Windows-1252"'}],
        "body": {"data": data}}})
    assert msg.text == "Kiitos, hyvää joulua!"


def test_gmail_send_is_never_repeated_after_gmail_may_have_sent(gmail, fake_gmail):
    _first(gmail, mid="outreach.6.0.a@voltikka.fi")   # token in hand, so only send calls are counted below
    fake_gmail.lose_next_response("send")
    with pytest.raises(Uncertain):
        _first(gmail, mid="outreach.6.1.a@voltikka.fi")
    assert fake_gmail.count("send") == 2 and len(fake_gmail.sent()) == 2
    assert gmail.find_by_rfc_message_id("outreach.6.1.a@voltikka.fi") is not None   # the next tick's lookup

    fake_gmail.fail_next("send", 1, 503)
    with pytest.raises(Uncertain) as exc:
        _first(gmail, mid="outreach.6.2.a@voltikka.fi")
    assert exc.value.status == 503 and fake_gmail.count("send") == 3

    fake_gmail.fail_next("send", 2, 429)               # rate limited: Gmail refused, so a retry is safe
    _first(gmail, mid="outreach.6.3.a@voltikka.fi")
    assert fake_gmail.count("send") == 6 and len(fake_gmail.sent()) == 3

    fake_gmail.fail_next("list", 2, 503)               # reads are retried
    assert len(gmail.list_ids("in:sent")) == 3
    fake_gmail.fail_next("list", 4, 503)
    with pytest.raises(ApiError) as exc:
        gmail.list_ids("in:sent")
    assert exc.value.status == 503 and not isinstance(exc.value, NotFound)


def test_clients_name_missing_configuration(settings):
    with pytest.raises(ApiError, match="OUTREACH_GMAIL_CLIENT_ID, .*OUTREACH_SENDER"):
        Gmail(settings)
    with pytest.raises(ApiError, match="TASKBUDDY_URL, TASKBUDDY_TOKEN"):
        TaskBuddy(settings)


# -- Task Buddy ----------------------------------------------------------------------------
@pytest.fixture
def tb(outreach_settings):
    return TaskBuddy(outreach_settings)


def _open(tb, marker="outreach:review:2026-11:12", **kwargs):
    return tb.create_task(f"Outreach: Maija M (Yle) – {marker}", f"Dossier\n\n{marker_line(marker)}\n",
                          labels=["outreach"], **kwargs)


def test_taskbuddy_task_lifecycle(tb, fake_taskbuddy):
    task = _open(tb, assignee="press-outreach")
    key = task["key"]
    assert task["status"] == "todo" and task["labels"] == ["outreach"] and task["assignee"]["type"] == "agent"
    assert fake_taskbuddy.assignments[-1] == {**fake_taskbuddy.assignments[-1], "task": key,
                                              "assignee": "press-outreach", "by": "press-db worker"}

    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"], "assignee": "seppo-puusa"})
    assert [t["key"] for t in tb.list_tasks(labels=["outreach", "approved"], assignee="seppo-puusa")] == [key]
    hit = tb.list_tasks(labels=["outreach"])[0]
    assert "body_md" not in hit and hit["body_preview"].startswith("Dossier")
    assert hit["assignee"]["handle"] == "seppo-puusa"

    tb.comment(key, "Lähetetty.")
    updated = tb.update_task(key, remove_labels=["approved"], status="waiting", waiting_on="journalist reply")
    assert updated["labels"] == ["outreach"] and updated["waiting_on"] == "journalist reply"
    assert tb.list_tasks(labels=["approved"]) == []
    assert tb.list_tasks(status="waiting")[0]["key"] == key
    assert tb.update_task(key, status="todo", labels=["outreach", "Opt Out"])["waiting_on"] is None
    assert fake_taskbuddy.task(key)["labels"] == ["opt-out", "outreach"]

    full = tb.get_task(key)
    assert full["task"]["body_md"].endswith("Marker: outreach:review:2026-11:12\n")
    assert [c["body_md"] for c in full["comments"]] == ["Lähetetty."]
    assert full["comments"][0]["author"]["name"] == "press-db worker"
    assert [a["assignee"] for a in fake_taskbuddy.assignments] == ["press-outreach", "seppo-puusa"]
    tb.update_task(key, assignee=None)
    assert fake_taskbuddy.assignments[-1]["assignee"] is None and tb.get_task(key)["task"]["assignee"] is None

    with pytest.raises(ApiError) as exc:
        tb.update_task(key, status="waiting")              # waiting needs waiting_on
    assert exc.value.status == 400 and not isinstance(exc.value, NotFound)
    with pytest.raises(ApiError) as exc:
        tb.update_task(key, status="done", waiting_on="x")
    assert exc.value.status == 400
    with pytest.raises(NotFound):
        tb.update_task(key, assignee="nobody")

    assert tb.delete_task(key) == [key]
    with pytest.raises(NotFound):
        tb.get_task(key)
    with pytest.raises(NotFound):
        tb.delete_task(key)


def test_taskbuddy_drafts_and_revisions(tb, fake_taskbuddy):
    key = _open(tb)["key"]
    assert tb.list_task_docs(key) == [] and tb.draft_slots(key) == []
    assert fake_taskbuddy.write_draft(key, "Sähkön hinta", "Joulukuun katsaus", "Hei Maija,\n\nteksti.") == 1
    doc = tb.get_doc(key, "draft-1.md")
    assert doc["body_md"].startswith("Subject: Sähkön hinta\nAngle: Joulukuun katsaus\n\nHei Maija")
    assert doc["revision"] == 1 and doc["updated_by"]["type"] == "agent"
    # Seppo edits the draft; the worker reads the newest revision.
    fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md", "body_md": doc["body_md"] + "\nTerv. S",
                                      "expected_revision": 1})
    assert tb.get_doc(key, "draft-1.md")["revision"] == 2
    with pytest.raises(Conflict):
        tb.write_doc(key, "draft-1.md", "x", expected_revision=1)
    with pytest.raises(Conflict):
        tb.write_doc(key, "draft-1.md", "x", expected_revision=0)
    assert tb.write_doc(key, "notes.md", "muistiinpano", expected_revision=0)["path"] == f"tasks/{key}/notes.md"
    for _ in range(9):
        fake_taskbuddy.write_draft(key, "S", "A", "B")
    assert tb.draft_slots(key) == list(range(1, 11))
    assert [d["path"] for d in tb.get_task(key)["documents"]][:2] == [f"tasks/{key}/draft-1.md",
                                                                      f"tasks/{key}/draft-10.md"]
    with pytest.raises(NotFound):
        tb.get_doc(key, "draft-99.md")
    tb.delete_task(key)
    assert fake_taskbuddy.docs == {}


def test_only_root_level_draft_n_without_leading_zeros_is_a_draft(tb, fake_taskbuddy):
    """Review M6: a nested copy or a zero-padded name beside draft-1.md is not the current draft."""
    key = _open(tb)["key"]
    fake_taskbuddy.write_draft(key, "Sähkön hinta", "Kulma", "Hei,\n\nteksti.")
    for path in ("archive/draft-2.md", "draft-02.md", "draft-0.md", "draft-3.md.bak", "vanha-draft-4.md"):
        fake_taskbuddy.act("docs.write", {"task": key, "path": path, "body_md": "Subject: x\nAngle: y\n\nz"},
                           "press-outreach")
    assert len(tb.list_task_docs(key)) == 6
    assert tb.draft_slots(key) == [1]
    assert fake_taskbuddy.write_draft(key, "S", "A", "B") == 2            # the agent's next slot as well
    assert draft_slot(f"tasks/{key}/draft-12.md", key) == 12
    assert draft_slot(f"tasks/{key.lower()}/draft-1.md", key) == 1
    assert draft_slot("tasks/VOL-999/draft-1.md", key) is None             # another task's draft
    assert draft_slot(f"tasks/{key}/archive/draft-2.md", key) is None
    assert draft_slot(f"tasks/{key}/draft-02.md", key) is None


def test_taskbuddy_find_by_marker_needs_the_exact_line(tb):
    one = _open(tb, "outreach:review:2026-11:12")["key"]
    two = _open(tb, "outreach:review:2026-12:11")["key"]     # the same search tokens
    tb.create_task("Muistio", "Ei markeria: Marker: outreach:pitch:2026-W50:7 tekstin keskellä.")
    assert tb.find_by_marker("outreach:review:2026-11:12")["task"]["key"] == one
    assert tb.find_by_marker("outreach:review:2026-12:11")["task"]["key"] == two
    assert tb.find_by_marker("outreach:review:2026-11:1") is None
    assert tb.find_by_marker("outreach:review:2026-11") is None
    assert tb.find_by_marker("outreach:pitch:2026-W50:7") is None


def test_taskbuddy_lists_never_act_on_a_cut_page_and_the_marker_search_stays_narrow(tb, fake_taskbuddy):
    """Review M19: tasks.list has no cursor. A full page raises instead of being read as complete;
    find_by_marker searches the quoted marker, so a batch of tasks sharing its tokens does not cut it."""
    target = _open(tb, "outreach:review:2026-11:12")["key"]
    for i in range(4):     # newer tasks with every token of the marker, but not the marker line
        tb.create_task(f"Outreach {i}", f"Kind: review (batch review:2026-11), journalist 12, note {i}")
    with pytest.raises(ApiError, match="limit 3"):
        tb.list_tasks(query="outreach:review:2026-11:12", limit=3)
    assert len(tb.list_tasks(query="outreach:review:2026-11:12", limit=3, allow_cut=True)) == 3
    assert len(tb.list_tasks(query='"outreach:review:2026-11:12"')) == 1
    assert tb.find_by_marker("outreach:review:2026-11:12")["task"]["key"] == target


def test_taskbuddy_find_by_marker_never_reads_a_full_page_without_the_marker_as_absence(tb, monkeypatch):
    """V6: None means "no such task" to every caller. A search page that reaches the limit without
    the exact marker line raises (absence cannot be established); an exact hit on a full page is
    still a hit."""
    monkeypatch.setattr(TaskBuddy, "search_limit", 2)
    marker = "outreach:review:2026-11:12"
    for i in range(2):     # the marker in running text, not on its own line: phrase hits, not exact
        tb.create_task(f"Muistio {i}", f"Katso {marker} myöhemmin.")
    with pytest.raises(ApiError, match="absence cannot be established"):
        tb.find_by_marker(marker)
    target = _open(tb, marker)["key"]                    # newest: on the full page
    assert tb.find_by_marker(marker)["task"]["key"] == target

    other = "outreach:pitch:2026-W50:7"     # its words scattered in other tasks: no phrase hit, so absent
    for i in range(3):
        tb.create_task(f"Pitch {i}", f"outreach pitch 2026 W50 ja 7 erikseen {i}")
    assert tb.find_by_marker(other) is None


def test_taskbuddy_create_and_comment_are_not_repeated(tb, fake_taskbuddy):
    fake_taskbuddy.lose_next_response("tasks.create")
    with pytest.raises(Uncertain):
        _open(tb, "outreach:pitch:2026-W50:3")
    assert fake_taskbuddy.count("tasks.create") == 1 and len(fake_taskbuddy.tasks) == 1
    found = tb.find_by_marker("outreach:pitch:2026-W50:3")       # the rerun finds it instead of a second create
    assert found is not None

    fake_taskbuddy.fail_next("tasks.create", 1, 503)
    with pytest.raises(Uncertain) as exc:
        _open(tb, "outreach:pitch:2026-W50:4")
    assert exc.value.status == 503 and fake_taskbuddy.count("tasks.create") == 2

    key = found["task"]["key"]
    fake_taskbuddy.lose_next_response("tasks.comment")
    with pytest.raises(Uncertain):
        tb.comment(key, "Vastaus tuli.")
    assert len(fake_taskbuddy.task(key)["comments"]) == 1 and fake_taskbuddy.count("tasks.comment") == 1


def test_taskbuddy_reads_retry_and_down_is_not_gone(tb, fake_taskbuddy, outreach_settings, monkeypatch):
    key = _open(tb)["key"]
    fake_taskbuddy.fail_next("tasks.get", 2, 503)
    assert tb.get_task(key)["task"]["key"] == key
    fake_taskbuddy.lose_next_response("tasks.update")           # idempotent: repeated
    assert tb.update_task(key, add_labels=["declined"])["labels"] == ["declined", "outreach"]
    fake_taskbuddy.fail_next("tasks.get", 4, 503)
    with pytest.raises(ApiError) as exc:
        tb.get_task(key)
    assert exc.value.status == 503 and not isinstance(exc.value, NotFound)
    assert "test-taskbuddy-token" not in str(exc.value)

    monkeypatch.setenv("TASKBUDDY_TOKEN", "wrong")
    from press_db.config import load_settings

    with pytest.raises(ApiError) as exc:
        TaskBuddy(load_settings(outreach_settings.path)).get_task(key)
    assert exc.value.status == 401 and "wrong" not in str(exc.value)
