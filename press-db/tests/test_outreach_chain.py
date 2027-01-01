"""VOL-58 real chain: plan → agent draft → Seppo's edit and approval → send → reply → sync → agent
answer → send in the same Gmail thread → GDPR delete and clean-up rerun → tally. Every step runs through `cli.main`
against a real SQLite press.db file, the fake Gmail and Task Buddy HTTP servers and a loopback
web server for the market-review check; only the plan/tally dates are injected."""

from datetime import UTC, date, datetime, timedelta

import pytest
from conftest import write_settings
from test_outreach_plan import _Site

from press_db import cli, outreach
from press_db.config import load_settings
from press_db.db import now

PRIVACY = "https://voltikka.fi/tietosuoja#toimittajat"
FOOTER = f"Jos et halua jatkossa viestejä Voltikalta, vastaa ”ei kiitos”. Näin käsittelemme tietojasi: {PRIVACY}"


def _run(settings, *args) -> int:
    return cli.main(["--settings", str(settings.path), *args])


def _text(msg) -> str:
    return msg.get_body(("plain",)).get_content().replace("\r\n", "\n")


@pytest.fixture
def chain_settings(outreach_settings, fake_gmail, tmp_path):
    """outreach_settings with site_url on a loopback server that has last month's edition."""
    today = datetime.now(outreach.HELSINKI).date()
    site = _Site(f"{today.replace(day=1) - timedelta(days=1):%Y-%m}")
    yield load_settings(write_settings(tmp_path, "chain.yaml", (
        "outreach:\n"
        f"  site_url: '{site.url}'\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
    site.close()


def test_the_real_chain_from_plan_to_deletion_and_tally(conn, chain_settings, fake_gmail, fake_taskbuddy,
                                                       monkeypatch):
    outreach_settings = chain_settings
    today = datetime.now(outreach.HELSINKI).date()
    monkeypatch.setattr(outreach, "helsinki_today", lambda: today.replace(day=3))   # a review check day

    outlet = conn.execute("INSERT INTO outlets (key, name, type) VALUES ('chain', 'Ketjulehti', 'regional')").lastrowid
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status, topic_score_90d) "
                       "VALUES ('Maija Meikäläinen', 'maija meikäläinen', ?, 'active', 5)", (outlet,)).lastrowid
    email = "maija@ketjulehti.fi"
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', ?, 'verified', 'https://ketjulehti.fi', ?)", (jid, email, now()))
    aid = conn.execute(
        "INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, discovered_via, "
        "status, is_relevant, angles, summary_fi, content_type) VALUES ('electricity_prices', "
        "'https://ketjulehti.fi/sahko', ?, 'Sähkön hinta nousee', ?, ?, 'rss', 'enriched', 1, '[\"spot_market\"]', "
        "'Hinnat nousevat.', 'article')", (outlet, now(), now())).lastrowid
    conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))

    # 1. The review notice opens one conversation task, assigned to the drafting agent.
    assert _run(outreach_settings, "outreach", "plan", "--reviews") == 0
    [thread] = conn.execute("SELECT * FROM outreach_threads").fetchall()
    key = thread["tb_task_key"]
    assert thread["journalist_id"] == jid and thread["recipient_email"] == email and key
    assert fake_taskbuddy.task(key)["assignee"]["handle"] == "press-outreach"
    assert _run(outreach_settings, "outreach", "plan", "--reviews") == 0      # a rerun opens nothing
    assert len(fake_taskbuddy.tasks) == 1

    # 2. The agent drafts and hands over; Seppo edits the draft and approves it.
    fake_taskbuddy.write_draft(key, "Marraskuun markkinakatsaus", "katsaus",
                               f"Hei Maija,\n\nkatsaus on julkaistu.\n\n{FOOTER}\n")
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "press-outreach")
    edited = f"Hei Maija,\n\nSepon muokkaama teksti: marraskuun katsaus on julkaistu.\n\n{FOOTER}\n"
    fake_taskbuddy.act("docs.write", {"task": key, "path": "draft-1.md",
                                      "body_md": f"Subject: Marraskuun markkinakatsaus\nAngle: katsaus\n\n{edited}"},
                       "seppo-puusa")
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"]}, "seppo-puusa")

    # 3. The send tick sends the edited text, once.
    assert _run(outreach_settings, "outreach", "send") == 0
    [first] = fake_gmail.sent()
    assert _text(first) == edited and first["To"] == email
    gmail_thread = conn.execute("SELECT gmail_thread_id FROM outreach_threads").fetchone()[0]
    assert gmail_thread and fake_taskbuddy.task(key)["status"] == "waiting"
    assert _run(outreach_settings, "outreach", "send") == 0
    assert len(fake_gmail.sent()) == 1

    # 4. The journalist replies; sync posts the reply's own text and gives the task to the agent.
    # press.db times have one-second resolution: the reply comes a second after the send, as in life.
    fake_gmail.reply(gmail_thread, email, "Kiitos, kiinnostavaa. Mistä alueen hinnat löytyvät?",
                     at=datetime.now(UTC) + timedelta(seconds=1))
    assert _run(outreach_settings, "outreach", "sync") == 0
    task = fake_taskbuddy.task(key)
    reply = [c["body_md"] for c in task["comments"] if c["body_md"].startswith("Reply from the journalist")]
    assert len(reply) == 1 and "Mistä alueen hinnat löytyvät?" in reply[0] and "Sepon muokkaama" not in reply[0]
    assert task["assignee"]["handle"] == "press-outreach" and task["status"] == "todo"

    # 5. The agent suggests an answer, Seppo approves it, and it goes into the same Gmail thread.
    fake_taskbuddy.write_draft(key, "Marraskuun markkinakatsaus", "alueet", "Hei Maija,\n\nalueittain: ...\n")
    fake_taskbuddy.act("tasks.update", {"task": key, "assignee": "seppo-puusa"}, "press-outreach")
    fake_taskbuddy.act("tasks.update", {"task": key, "add_labels": ["approved"]}, "seppo-puusa")
    assert _run(outreach_settings, "outreach", "send") == 0
    first_sent, answer = fake_gmail.sent()
    assert answer["Subject"] == "Re: Marraskuun markkinakatsaus"
    assert answer["In-Reply-To"] and first["Message-ID"] in answer["References"]
    assert {m["threadId"] for m in fake_gmail.messages.values()} == {gmail_thread}
    kinds = conn.execute("SELECT direction, kind, state FROM outreach_messages ORDER BY id").fetchall()
    assert [tuple(r) for r in kinds] == [("out", "first", "sent"), ("in", "reply", "received"),
                                         ("out", "answer", "sent")]

    # 6. GDPR delete: task deleted, Gmail thread trashed, only anonymous outreach rows stay. The
    # first run's address sweep trashed the thread, so the address waits for the documented rerun
    # (D21), which finds nothing left and ends 0.
    assert _run(outreach_settings, "delete-journalist", str(jid), "--reason", "pyyntö") == 1
    assert [tuple(r) for r in conn.execute("SELECT kind, value FROM erasure_leftovers")] == [("address", email)]
    assert _run(outreach_settings, "erasure-cleanup") == 0
    assert not conn.execute("SELECT 1 FROM erasure_leftovers").fetchone()
    assert key not in fake_taskbuddy.tasks
    assert all("TRASH" in m["labelIds"] for m in fake_gmail.messages.values())
    t = conn.execute("SELECT * FROM outreach_threads").fetchone()
    assert (t["journalist_id"], t["recipient_email"], t["tb_task_key"], t["gmail_thread_id"]) == (None,) * 4
    assert (t["kind"], t["batch_key"], t["outlet_id"], t["close_reason"]) == \
        ("review", thread["batch_key"], outlet, "deleted") and t["closed_at"]
    for m in conn.execute("SELECT * FROM outreach_messages"):
        assert (m["rfc_message_id"], m["gmail_message_id"], m["angle"]) == (None, None, None)
    assert conn.execute("SELECT 1 FROM suppression_list WHERE email = ?", (email,)).fetchone()

    # 7. Next month's tally still counts the anonymous first message and reply.
    next_month = (date(today.year, today.month, 28) + timedelta(days=4)).replace(day=1)
    monkeypatch.setattr(outreach, "helsinki_today", lambda: next_month)
    # The month waits (exit 0, nothing posted) until a sync, an article discovery, an article
    # fetch and an author matching ran after it ended (review M9, V5).
    assert _run(outreach_settings, "outreach", "tally") == 0
    assert not [task for task in fake_taskbuddy.tasks.values() if "outreach-tally" in task["labels"]]
    for hour, job in enumerate(("outreach_sync", "discover", "fetch_and_enrich", "match"), 8):
        after = f"{next_month:%Y-%m}-01T{hour:02d}:00:00Z"
        conn.execute("INSERT INTO runs (job, started_at, finished_at, status) VALUES (?, ?, ?, 'ok')",
                     (job, after, after))
    assert _run(outreach_settings, "outreach", "tally") == 0
    [tally] = [task for task in fake_taskbuddy.tasks.values() if "outreach-tally" in task["labels"]]
    [posted] = [c["body_md"] for c in tally["comments"]]
    assert posted.startswith(f"Outreach tally {today:%Y-%m}")
    assert "- First messages: 1\n" in posted and "- Replies: 1\n" in posted and "- Follow-ups: 0\n" in posted
