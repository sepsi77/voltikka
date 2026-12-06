"""VOL-58 U4: `outreach plan` and the first-message rules, on a real SQLite press.db with the fake
Task Buddy server and an injected market-review check."""

from datetime import UTC, date, datetime, time, timedelta

import pytest

from conftest import write_settings
from press_db import cli, outreach
from press_db.config import load_settings
from press_db.db import jdump, now
from press_db.ledger import Ledger
from press_db.taskbuddy import TaskBuddy, marker_line

TODAY = date(2026, 12, 3)   # Thursday, ISO week 49; the review batch is review:2026-11


def published(calls=None):
    def check(settings, month):
        if calls is not None:
            calls.append(month)
        return True, ""
    return check


def _at(day: date) -> str:
    return datetime.combine(day, time(10, 0), UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


def _outlet(conn, key, restricted=False):
    return conn.execute("INSERT INTO outlets (key, name, type, config) VALUES (?, ?, 'regional', ?)",
                        (key, f"Outlet {key}", jdump({"ai_restricted": restricted}))).lastrowid


def _journalist(conn, name, outlet, score=1.0, status="active", email="auto", contact_status="verified"):
    jid = conn.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id, status, topic_score_90d) "
                       "VALUES (?, ?, ?, ?, ?)", (name, name.lower(), outlet, status, score)).lastrowid
    if email:
        email = f"j{jid}@example.fi" if email == "auto" else email
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (?, 'email', ?, ?, 'https://example.fi', ?)", (jid, email, contact_status, now()))
    return jid


def _article(conn, jid, outlet, day, title="Sähkön hinta nousee", mentions=None, links=None, relevant=1,
             summary="Tiivistelmä hinnoista.", angles=("spot_market",), scope="body", alias="mentions"):
    """alias: voltikka_alias_match; by default the same as mentions (the model flag held by the text)."""
    alias = mentions if alias == "mentions" else alias
    aid = conn.execute(
        "INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, discovered_via, "
        "status, is_relevant, angles, summary_fi, mentions_voltikka, voltikka_alias_match, links_voltikka, llm_scope) "
        "VALUES ('electricity_prices', ?, ?, ?, ?, ?, 'rss', 'enriched', ?, ?, ?, ?, ?, ?, ?)",
        (f"https://example.fi/{jid}/{title.replace(' ', '-')}/{day}", outlet, title, _at(day), now(), relevant,
         jdump(list(angles)), summary, mentions, alias, links, scope)).lastrowid
    conn.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (?, ?)", (aid, jid))
    return aid


def _sent_first(conn, jid, outlet, day, batch, kind="review", state="sent", angle=None, inbound=None, close=True):
    tid = conn.execute(
        "INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, opened_at, "
        "closed_at, close_reason) VALUES (?, ?, ?, 'x@example.fi', ?, ?, ?, ?)",
        (jid, batch, kind, outlet, _at(day), _at(day) if close else None, "no_reply" if close else None)).lastrowid
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, state, at) "
                 "VALUES (?, 'out', 'first', 1, ?, ?, ?)", (tid, angle, state, _at(day)))
    if inbound:
        conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, state, at) "
                     "VALUES (?, 'in', ?, 'received', ?)", (tid, inbound, _at(day + timedelta(days=1))))
    return tid


def _plan(conn, settings, kind="review", today=TODAY, check=None):
    ledger = Ledger(conn, cli.OUTREACH_PLAN_JOBS[kind], None)
    key = outreach.plan(conn, settings, ledger, TaskBuddy(settings), kind, today, check_edition=check or published())
    ledger.finish("failed" if ledger.all_failed() else "ok")
    return key, ledger


def _threads(conn, batch=None):
    sql = "SELECT * FROM outreach_threads" + (" WHERE batch_key = ?" if batch else "") + " ORDER BY id"
    return conn.execute(sql, (batch,) if batch else ()).fetchall()


# -- happy path, rerun, cap ------------------------------------------------------------------
def test_published_edition_opens_capped_tasks_with_a_dossier_assigned_to_the_agent(conn, outreach_settings,
                                                                                  fake_taskbuddy):
    ids = [_journalist(conn, f"Toimittaja {i}", _outlet(conn, f"o{i}"), score=100 - i) for i in range(30)]
    calls = []
    key, ledger = _plan(conn, outreach_settings, check=published(calls))
    assert key == "review:2026-11" and calls == ["2026-11"]
    threads = _threads(conn, key)
    assert [t["journalist_id"] for t in threads] == ids[:25]          # topic_score_90d order, capped at 25
    assert all(t["tb_task_key"] and t["kind"] == "review" for t in threads)
    first = threads[0]
    assert first["recipient_email"] == f"j{ids[0]}@example.fi"
    assert first["outlet_id"] == conn.execute("SELECT primary_outlet_id FROM journalists WHERE id = ?",
                                              (ids[0],)).fetchone()[0]
    assert len(fake_taskbuddy.tasks) == 25
    task = fake_taskbuddy.task(first["tb_task_key"])
    assert all(part in task["title"] for part in ("Toimittaja 0", "Outlet o0", "review:2026-11"))
    assert task["labels"] == ["outreach"] and task["assignee"]["handle"] == "press-outreach"
    body = task["body_md"]
    assert marker_line(f"outreach:review:2026-11:{ids[0]}") in body.splitlines()
    assert "Edition: https://voltikka.fi/markkinakatsaus/2026-11" in body
    assert "CSV: https://voltikka.fi/markkinakatsaus/2026-11.csv" in body
    assert f"Recipient: j{ids[0]}@example.fi" in body and "Engagement: not engaged" in body
    assert "Last outbound angle: none" in body.splitlines()
    assert "press-outreach" in body
    assert ledger.counts["selected"] == 25 and ledger.counts["tasks_created"] == 25

    # A rerun opens nothing, also after the agent declined some: declined tasks still count.
    for t in threads[:5]:
        fake_taskbuddy.act("tasks.update", {"task": t["tb_task_key"], "add_labels": ["declined"],
                                            "assignee": "seppo-puusa"}, "press-outreach")
        conn.execute("UPDATE outreach_threads SET closed_at = ?, close_reason = 'declined' WHERE id = ?",
                     (now(), t["id"]))
    _plan(conn, outreach_settings, today=TODAY + timedelta(days=1))
    assert len(_threads(conn, key)) == 25 and len(fake_taskbuddy.tasks) == 25
    assert fake_taskbuddy.count("tasks.create") == 25


def test_one_journalist_per_outlet_and_none_at_an_outlet_with_a_first_message_this_week(conn, outreach_settings):
    a, b, c = _outlet(conn, "a"), _outlet(conn, "b"), _outlet(conn, "c")
    a1, a2 = _journalist(conn, "A one", a, 9), _journalist(conn, "A two", a, 8)
    b1 = _journalist(conn, "B one", b, 5)
    c1, c_old = _journalist(conn, "C one", c, 7), _journalist(conn, "C old", c, 1)
    _sent_first(conn, c_old, c, TODAY - timedelta(days=2), "pitch:2026-W49", kind="pitch")   # Tuesday, same week
    _plan(conn, outreach_settings)
    assert [t["journalist_id"] for t in _threads(conn)[1:]] == [a1, b1]
    opened = [t["journalist_id"] for t in _threads(conn)]
    assert a2 not in opened and c1 not in opened


def test_pitches_take_new_relevant_articles_newest_first_and_ignore_the_silent_rule(conn, outreach_settings,
                                                                                 fake_taskbuddy):
    o1, o2, o3, o4 = (_outlet(conn, k) for k in ("p1", "p2", "p3", "p4"))
    old_star = _journalist(conn, "Older article", o1, score=50)
    _article(conn, old_star, o1, TODAY - timedelta(days=5))
    newest = _journalist(conn, "Newest article", o2, score=1)
    _article(conn, newest, o2, TODAY)
    stale = _journalist(conn, "Too old", o3, score=99)
    _article(conn, stale, o3, TODAY - timedelta(days=8))
    silent = _journalist(conn, "Two silent", o4, score=2)                  # no review notices, pitches allowed
    _article(conn, silent, o4, TODAY - timedelta(days=1))
    _sent_first(conn, silent, o4, TODAY - timedelta(days=200), "review:2026-05")
    _sent_first(conn, silent, o4, TODAY - timedelta(days=100), "review:2026-08")
    key, _ = _plan(conn, outreach_settings, kind="pitch")
    assert key == "pitch:2026-W49"
    assert [t["journalist_id"] for t in _threads(conn, key)] == [newest, silent, old_star]
    body = fake_taskbuddy.task(_threads(conn, key)[0]["tb_task_key"])["body_md"]
    assert "Kind: pitch (batch pitch:2026-W49)" in body and "markkinakatsaus" not in body
    own = _threads(conn, key)[1]["id"]
    assert outreach.first_message_block(conn, outreach_settings, silent, f"j{silent}@example.fi", "review",
                                        TODAY, own) == "2 silent first messages (no review notices)"


# -- first-message rules ---------------------------------------------------------------------
def test_every_block_rule_excludes_a_journalist_from_the_review_batch(conn, outreach_settings):
    s, d = outreach_settings, timedelta
    out = {}

    def j(name, **kw):
        jid = _journalist(conn, name, _outlet(conn, name.lower().replace(" ", "-")), **kw)
        out[name] = jid
        return jid

    ok = j("Fresh")
    eng20 = j("Engaged 20 days")                       # replied once; last first message 20 days ago
    _sent_first(conn, eng20, None, TODAY - d(days=60), "review:2026-09", inbound="reply")
    _sent_first(conn, eng20, None, TODAY - d(days=20), "review:2026-10")
    eng40 = j("Engaged 40 days")                       # engaged by an article: 30-day gap and every notice
    _article(conn, eng40, None, TODAY - d(days=90), mentions=1)
    for days in (100, 70, 40):
        _sent_first(conn, eng40, None, TODAY - d(days=days), f"review:x{days}")
    links = j("Links Voltikka")
    _article(conn, links, None, TODAY - d(days=90), links=1)
    for days in (100, 40):
        _sent_first(conn, links, None, TODAY - d(days=days), f"review:x{days}")
    model_only = j("Model flag only")                  # mentions_voltikka from the model alone: not engaged (D13)
    _article(conn, model_only, None, TODAY - d(days=90), mentions=1, alias=0)
    _sent_first(conn, model_only, None, TODAY - d(days=40), "review:2026-10")
    cold60 = j("Cold 60 days")
    _sent_first(conn, cold60, None, TODAY - d(days=60), "review:2026-09")
    cold100 = j("Cold 100 days")                       # one silent first message, 90 days passed
    _sent_first(conn, cold100, None, TODAY - d(days=100), "review:2026-08")
    silent = j("Two silent")
    for days in (200, 100):
        _sent_first(conn, silent, None, TODAY - d(days=days), f"review:x{days}")
    uncertain = j("Uncertain send")                    # an uncertain send counts as sent
    _sent_first(conn, uncertain, None, TODAY - d(days=10), "review:2026-10", state="uncertain")
    sending = j("Lost claim only")                     # a sending row (never sent) does not count
    _sent_first(conn, sending, None, TODAY - d(days=10), "review:2026-10", state="sending")
    optout = j("Opt-out is not engagement")
    _sent_first(conn, optout, None, TODAY - d(days=40), "review:2026-10", inbound="opt_out")
    auto = j("Auto-reply is not engagement")
    _sent_first(conn, auto, None, TODAY - d(days=40), "review:2026-10", inbound="auto")
    suppressed = j("Suppressed")
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'asked', ?)",
                 (f"j{suppressed}@example.fi", now()))
    invalid = j("Invalid")
    conn.execute("INSERT INTO email_checks (email, result, provider, checked_at) VALUES (?, 'invalid', 'bouncer', ?)",
                 (f"j{invalid}@example.fi", now()))
    unverified = j("Unverified", contact_status="pattern_generated")
    no_email = j("No email", email=None)
    inactive = j("Inactive", status="inactive_at_outlet")
    open_thread = j("Open thread")
    _sent_first(conn, open_thread, None, TODAY - d(days=120), "pitch:2026-W30", kind="pitch", close=False)

    key, ledger = _plan(conn, s)
    assert {t["journalist_id"] for t in _threads(conn, key)} == {ok, eng40, links, cold100, sending}

    def why(jid, kind="review", email="auto", thread_id=None):
        return outreach.first_message_block(conn, s, jid, f"j{jid}@example.fi" if email == "auto" else email,
                                            kind, TODAY, thread_id)
    assert why(eng20).startswith("gap 30 days")
    assert why(cold60).startswith("gap 90 days")
    assert why(model_only).startswith("gap 90 days") and outreach.engagement(conn, model_only) is None
    assert "mentions Voltikka" in outreach.engagement(conn, eng40)
    assert why(silent) == "2 silent first messages (no review notices)"
    assert why(silent, "pitch") is None
    assert why(uncertain).startswith("gap 90 days")
    assert why(optout).startswith("gap 90 days") and why(auto).startswith("gap 90 days")
    assert why(suppressed) == "email suppressed" and why(invalid) == "email invalid"
    assert why(unverified) == "email not verified" and why(no_email, email=None) == "email not verified"
    assert why(inactive) == "journalist inactive_at_outlet"
    assert why(open_thread) == "open conversation"
    # The sender re-checks its own thread: that one is not "another open conversation".
    own = _threads(conn, key)[0]
    assert why(own["journalist_id"]) == "open conversation"
    assert why(own["journalist_id"], thread_id=own["id"]) is None
    assert why(999_999) == "journalist missing" and why(None) == "journalist missing"
    assert ledger.counts["blocked: email suppressed"] == 1 and ledger.counts["blocked: gap 90 days"] >= 2
    assert outreach.engagement(conn, ok) is None
    assert outreach.engagement(conn, eng20).startswith("replied on")
    assert "links to Voltikka" in outreach.engagement(conn, links)


# -- gates -----------------------------------------------------------------------------------
def test_no_review_batch_before_the_edition_answers_200_or_after_day_10(conn, outreach_settings, fake_taskbuddy,
                                                                       tmp_path, capsys):
    _journalist(conn, "Someone", _outlet(conn, "x"))
    _plan(conn, outreach_settings, check=lambda settings, month: (False, "HTTP 404"))
    assert "edition 2026-11 not published (HTTP 404)" in capsys.readouterr().out
    calls = []
    _plan(conn, outreach_settings, today=date(2026, 12, 11), check=published(calls))
    assert calls == [] and "day 11 is after the review check days 1-10" in capsys.readouterr().out
    assert _threads(conn) == [] and fake_taskbuddy.tasks == {}

    # The real check: a 404 (the fake server has no such page) and a refused connection open nothing.
    for site in (fake_taskbuddy.url, "http://127.0.0.1:1"):
        cfg = load_settings(write_settings(tmp_path, "edition.yaml", f"outreach:\n  site_url: '{site}'\n"))
        assert outreach.edition_published(cfg, "2026-11")[0] is False
        _plan(conn, cfg, check=outreach.edition_published)
    assert "HTTP 404" in capsys.readouterr().out
    assert _threads(conn) == [] and fake_taskbuddy.count("tasks.create") == 0


class _Site:
    """A loopback web server for the edition check (no network): 200 for the edition of `month`, a
    redirect for any other path; it records each request's path and User-Agent."""

    def __init__(self, month: str = "2026-11"):
        from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
        import threading

        site = self
        self.requests: list[tuple[str, str]] = []

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def do_GET(self):
                site.requests.append((self.path, self.headers.get("User-Agent", "")))
                if self.path == f"/markkinakatsaus/{month}":
                    body = b"<html>Marraskuu</html>"
                    self.send_response(200)
                    self.send_header("Content-Length", str(len(body)))
                    self.end_headers()
                    self.wfile.write(body)
                    return
                self.send_response(301)
                self.send_header("Location", "/markkinakatsaus")
                self.send_header("Content-Length", "0")
                self.end_headers()

        self.httpd = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        self.url = f"http://127.0.0.1:{self.httpd.server_address[1]}"
        threading.Thread(target=self.httpd.serve_forever, kwargs={"poll_interval": 0.02}, daemon=True).start()

    def close(self):
        self.httpd.shutdown()
        self.httpd.server_close()


def test_the_real_edition_check_opens_the_batch_on_200_and_not_on_a_redirect(conn, outreach_settings,
                                                                              fake_taskbuddy, tmp_path):
    """Review M25: edition_published against a loopback server, no stub."""
    site = _Site()
    try:
        cfg = load_settings(write_settings(tmp_path, "edition.yaml", f"outreach:\n  site_url: '{site.url}/'\n"))
        assert outreach.edition_published(cfg, "2026-10") == (False, f"{site.url}/markkinakatsaus/2026-10: HTTP 301")
        assert outreach.edition_published(cfg, "2026-11") == (True, "")
        _journalist(conn, "Someone", _outlet(conn, "x"))
        key, ledger = _plan(conn, cfg, check=outreach.edition_published)
    finally:
        site.close()
    assert key == "review:2026-11" and ledger.counts["selected"] == 1 and len(fake_taskbuddy.tasks) == 1
    assert [path for path, _ in site.requests] == ["/markkinakatsaus/2026-10", "/markkinakatsaus/2026-11",
                                                   "/markkinakatsaus/2026-11"]
    assert all(agent == cfg.get("user_agent", "VoltikkaPressBot/1.0") for _, agent in site.requests)


def test_not_configured_skips_with_exit_0(settings, capsys):
    assert cli.main(["--settings", str(settings.path), "outreach", "plan", "--reviews"]) == 0
    out = capsys.readouterr().out
    assert out.startswith("outreach plan: skipped (not configured: OUTREACH_GMAIL_CLIENT_ID,")
    assert "TASKBUDDY_TOKEN" in out and "OUTREACH_OWNER" in out
    assert not settings.database.exists()     # no run, not even a database


# -- Task Buddy failures ---------------------------------------------------------------------
def test_a_lost_create_answer_is_found_by_marker_and_never_created_twice(conn, outreach_settings, fake_taskbuddy):
    first = _journalist(conn, "Lost answer", _outlet(conn, "l1"), 9)
    _journalist(conn, "Second", _outlet(conn, "l2"), 8)
    fake_taskbuddy.lose_next_response("tasks.create")
    _, ledger = _plan(conn, outreach_settings)
    assert fake_taskbuddy.count("tasks.create") == 2 and len(fake_taskbuddy.tasks) == 2
    thread = _threads(conn)[0]
    assert thread["journalist_id"] == first and thread["tb_task_key"]
    assert fake_taskbuddy.task(thread["tb_task_key"])["assignee"]["handle"] == "press-outreach"
    assert ledger.counts["tasks_found"] == 1 and ledger.counts["tasks_created"] == 1


def test_an_unconfirmed_create_waits_for_the_next_run(conn, outreach_settings, fake_taskbuddy):
    _journalist(conn, "Refused", _outlet(conn, "r1"))
    fake_taskbuddy.fail_next("tasks.create", 1, 503)          # 5xx on a create: Uncertain, nothing was made
    _, ledger = _plan(conn, outreach_settings)
    assert ledger.counts["tasks_uncertain"] == 1 and _threads(conn)[0]["tb_task_key"] is None
    assert ledger.all_failed() == ["plan"]                      # CodeRabbit: a run that opened no task fails
    _plan(conn, outreach_settings)
    assert len(fake_taskbuddy.tasks) == 1 and _threads(conn)[0]["tb_task_key"]


def test_an_unconfirmed_create_stops_the_run_even_after_a_task_was_opened(conn, outreach_settings, fake_taskbuddy):
    """CodeRabbit (outreach.py:295) and the lead's addendum: an unconfirmed create stops the loop and
    fails the run although an earlier create of the run succeeded; its reservation and marker stay,
    and the journalists after it wait for the next run."""
    first, second, third = (_journalist(conn, name, _outlet(conn, name), score)
                            for name, score in (("Eka", 9), ("Toka", 8), ("Kolmas", 7)))
    fake_taskbuddy.fail_after("tasks.create", 1, 503)          # the second create: Uncertain, nothing made
    _, ledger = _plan(conn, outreach_settings)
    assert ledger.counts["tasks_created"] == 1 and ledger.counts["tasks_uncertain"] == 1
    assert fake_taskbuddy.count("tasks.create") == 2           # the third journalist was not tried
    assert ledger.all_failed() == ["plan"]
    rows = {t["journalist_id"]: t for t in _threads(conn)}
    assert rows[first]["tb_task_key"] and rows[second]["tb_task_key"] is None and rows[second]["marker"]
    assert rows[third]["tb_task_key"] is None and rows[third]["closed_at"] is None

    _, ledger = _plan(conn, outreach_settings)
    assert ledger.all_failed() == [] and all(t["tb_task_key"] for t in _threads(conn))
    assert len(fake_taskbuddy.tasks) == 3


def test_a_reconciliation_failure_fails_the_run_even_when_its_own_batch_succeeds(conn, outreach_settings,
                                                                                fake_taskbuddy):
    """CodeRabbit (outreach.py:324): the marker search of an earlier batch's taskless row fails, the
    run goes on and opens its own batch's task, and still ends failed; the old row waits."""
    today = outreach.helsinki_today()
    old = _journalist(conn, "Vanha Erä", _outlet(conn, "old"))
    conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, opened_at, marker) "
                 "VALUES (?, 'pitch:2026-W40', 'pitch', ?, ?, 'outreach:pitch:2026-W40:1')",
                 (old, f"j{old}@example.fi", now()))
    o = _outlet(conn, "new")
    new = _journalist(conn, "Uusi Erä", o)
    _article(conn, new, o, today)
    fake_taskbuddy.fail_next("tasks.list", TaskBuddy.attempts, 503)     # the reconciliation's marker search
    _, ledger = _plan(conn, outreach_settings, kind="pitch", today=today)
    assert ledger.counts["tasks_created"] == 1
    assert ledger.all_failed() == ["plan"]
    stale = conn.execute("SELECT * FROM outreach_threads WHERE journalist_id = ?", (old,)).fetchone()
    assert stale["closed_at"] is None and stale["tb_task_key"] is None


def test_a_batch_another_run_reserved_meanwhile_is_not_selected_again(conn, outreach_settings, fake_taskbuddy,
                                                                      monkeypatch):
    """CodeRabbit (outreach.py:148): a manual run reserved the batch after this run's empty-batch
    check; the check repeats under the write lock and this run reserves and opens nothing."""
    mine = _journalist(conn, "Tämä Ajo", _outlet(conn, "m1"), 9)
    theirs = _journalist(conn, "Toinen Ajo", _outlet(conn, "m2"), 8)
    select = outreach._select

    def select_then_other_run(*args, **kwargs):
        chosen = select(*args, **kwargs)
        conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, opened_at, "
                     "marker) VALUES (?, 'review:2026-11', 'review', ?, ?, ?)",
                     (theirs, f"j{theirs}@example.fi", now(), outreach.task_marker("review:2026-11", theirs)))
        return chosen

    monkeypatch.setattr(outreach, "_select", select_then_other_run)
    _, ledger = _plan(conn, outreach_settings)
    assert ledger.counts["batch reserved by another run"] == 1 and "selected" not in ledger.counts
    assert [t["journalist_id"] for t in _threads(conn)] == [theirs]
    assert mine not in [t["journalist_id"] for t in _threads(conn)]
    assert fake_taskbuddy.count("tasks.create") == 0


def test_task_buddy_down_stops_the_run_and_the_next_run_resumes(conn, outreach_settings, fake_taskbuddy,
                                                               monkeypatch):
    today = outreach.helsinki_today()
    for i in range(3):
        o = _outlet(conn, f"d{i}")
        _article(conn, _journalist(conn, f"Down {i}", o), o, today)
    fake_taskbuddy.fail_next("tasks.list", TaskBuddy.attempts, 503)     # the first marker search gives up
    status = cli.job_outreach_plan(conn, outreach_settings, "pitch")
    assert status == "failed"
    run = conn.execute("SELECT status, errors FROM runs WHERE job = 'outreach_plan_pitches'").fetchone()
    assert run["status"] == "failed" and "Task Buddy" in run["errors"]
    assert len(_threads(conn)) == 3 and all(t["tb_task_key"] is None for t in _threads(conn))
    assert fake_taskbuddy.tasks == {} and fake_taskbuddy.count("tasks.create") == 0

    assert cli.job_outreach_plan(conn, outreach_settings, "pitch") == "ok"
    assert len(_threads(conn)) == 3 and all(t["tb_task_key"] for t in _threads(conn))
    assert len(fake_taskbuddy.tasks) == 3


def test_a_found_task_without_assignee_or_draft_is_assigned_to_the_agent(conn, outreach_settings, fake_taskbuddy):
    jid = _journalist(conn, "Half done", _outlet(conn, "h"))
    created = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "x", "labels": ["outreach"],
                                                  "body_md": "x\n" + marker_line(f"outreach:review:2026-11:{jid}")},
                                 "worker")["task"]
    _plan(conn, outreach_settings)
    assert fake_taskbuddy.count("tasks.create") == 0
    assert _threads(conn)[0]["tb_task_key"] == created["key"]
    assert fake_taskbuddy.task(created["key"])["assignee"]["handle"] == "press-outreach"


# -- dossier ---------------------------------------------------------------------------------
def test_dossier_evidence_and_ai_restricted_articles_show_only_title_date_and_url(conn, outreach_settings,
                                                                                 fake_taskbuddy):
    open_o, closed_o = _outlet(conn, "open"), _outlet(conn, "closed", restricted=True)
    jid = _journalist(conn, "Dossier", open_o, 9)
    _article(conn, jid, open_o, TODAY - timedelta(days=3), title="Avoin juttu", summary="Avoin tiivistelmä.",
             angles=("fixed_contracts",))
    _article(conn, jid, closed_o, TODAY - timedelta(days=2), title="Suljettu juttu", summary="Salainen tiivistelmä.",
             angles=("hidden_angle",))
    colleague = _journalist(conn, "Colleague", open_o, 1)
    _sent_first(conn, colleague, open_o, TODAY - timedelta(days=50), "review:2026-10", angle="Talven hinnat")
    _sent_first(conn, colleague, open_o, TODAY - timedelta(days=70), "review:2026-09", angle="Liian vanha")
    own = _sent_first(conn, jid, open_o, TODAY - timedelta(days=120), "pitch:2026-W30", kind="pitch", angle="Kesä")
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, draft_slot, angle, state, at) "
                 "VALUES (?, 'out', 'follow_up', 2, 'Syksy', 'sent', ?)", (own, _at(TODAY - timedelta(days=113))))
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, state, at) VALUES (?, 'out', 'manual', "
                 "'sent', ?)", (own, _at(TODAY - timedelta(days=110))))
    _plan(conn, outreach_settings)
    body = fake_taskbuddy.task(_threads(conn, "review:2026-11")[0]["tb_task_key"])["body_md"]
    assert "Outlet: Outlet open (regional)" in body and "Engagement: not engaged" in body
    assert "Last contact: " + (TODAY - timedelta(days=110)).isoformat() + ", sent manual (pitch)" in body
    # Review M23: the angle of the newest message we sent this journalist (any conversation); Seppo's
    # own Gmail message has none and is passed over.
    assert "Last outbound angle: Syksy" in body.splitlines()
    assert "Talven hinnat" in body and "Liian vanha" not in body
    closed = body.split('"Suljettu juttu"')[1].split("\n- ")[0]
    assert "article text: do not fetch (outlet restricts AI use)" in closed
    assert "Salainen" not in body and "hidden_angle" not in body
    assert '"Avoin juttu"' in body and "article text: may be read" in body
    assert "summary: Avoin tiivistelmä." in body and "angles: fixed_contracts" in body
    assert body.index("Suljettu juttu") < body.index("Avoin juttu")       # newest first


def test_batch_keys():
    assert outreach.batch_key("review", date(2026, 1, 4)) == "review:2025-12"
    assert outreach.batch_key("pitch", date(2026, 12, 28)) == "pitch:2026-W53"
    assert outreach.batch_key("pitch", date(2027, 1, 1)) == "pitch:2026-W53"


@pytest.mark.parametrize("kind", ["review", "pitch"])
def test_dossier_title_contract(conn, outreach_settings, fake_taskbuddy, kind):
    o = _outlet(conn, "t")
    jid = _journalist(conn, "Title Person", o)
    _article(conn, jid, o, TODAY)
    key, _ = _plan(conn, outreach_settings, kind=kind)
    task = fake_taskbuddy.task(_threads(conn, key)[0]["tb_task_key"])
    assert task["title"] == f"Outreach: Title Person (Outlet t) – {key}"


def test_a_found_task_with_only_nested_or_zero_padded_drafts_still_gets_the_agent(conn, outreach_settings,
                                                                                  fake_taskbuddy):
    """Review M6: archive/draft-2.md and draft-02.md are not drafts, so the task has none yet."""
    jid = _journalist(conn, "Half done", _outlet(conn, "h"))
    created = fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "x", "labels": ["outreach"],
                                                  "body_md": "x\n" + marker_line(f"outreach:review:2026-11:{jid}")},
                                 "worker")["task"]
    for path in ("archive/draft-2.md", "draft-02.md"):
        fake_taskbuddy.act("docs.write", {"task": created["key"], "path": path, "body_md": "Subject: x"}, "worker")
    _plan(conn, outreach_settings)
    assert fake_taskbuddy.task(created["key"])["assignee"]["handle"] == "press-outreach"


# -- stored markers and merges (review M8) -----------------------------------------------------
def _tb_down(fake_taskbuddy):
    """The next marker search fails every attempt: the run stops after its selection."""
    fake_taskbuddy.fail_next("tasks.list", TaskBuddy.attempts, 503)


def _lost_create(fake_taskbuddy, marker):
    """The task a create made before its answer was lost: in Task Buddy, unassigned, not in press.db."""
    return fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": "Outreach: lost", "labels": ["outreach"],
                                               "body_md": "Dossier\n\n" + marker_line(marker)}, "worker")["task"]["key"]


@pytest.mark.parametrize("clash", [False, True])
def test_a_merge_keeps_the_marker_so_a_lost_create_is_found_not_repeated(conn, outreach_settings, fake_taskbuddy,
                                                                        clash):
    from press_db import people

    if clash:     # both people in the batch: the moved row gets batch key review:2026-11#merged-t<its id>
        keep = _journalist(conn, "Keep", _outlet(conn, "k"), score=9)
        drop = _journalist(conn, "Drop", _outlet(conn, "d"), score=8)
    else:         # same outlet, lower score: only the dropped person is in the batch
        o = _outlet(conn, "same")
        drop = _journalist(conn, "Drop", o, score=9)
        keep = _journalist(conn, "Keep", o, score=1)
    _tb_down(fake_taskbuddy)
    _plan(conn, outreach_settings)
    moved = conn.execute("SELECT id, marker FROM outreach_threads WHERE journalist_id = ?", (drop,)).fetchone()
    assert moved["marker"] == f"outreach:review:2026-11:{drop}"
    lost = _lost_create(fake_taskbuddy, moved["marker"])

    people.merge(conn, keep, drop)
    row = conn.execute("SELECT * FROM outreach_threads WHERE id = ?", (moved["id"],)).fetchone()
    assert row["journalist_id"] == keep and row["marker"] == f"outreach:review:2026-11:{drop}"
    assert row["batch_key"] == (f"review:2026-11#merged-t{moved['id']}" if clash else "review:2026-11")

    _, ledger = _plan(conn, outreach_settings, today=TODAY + timedelta(days=1))
    assert conn.execute("SELECT tb_task_key FROM outreach_threads WHERE id = ?", (moved["id"],)).fetchone()[0] == lost
    # With a clash, Keep's own row (the older one) was closed `merged` by the merge: one open
    # conversation per journalist, so nothing is created in either case.
    assert fake_taskbuddy.count("tasks.create") == 0
    open_rows = conn.execute("SELECT id FROM outreach_threads WHERE journalist_id = ? AND closed_at IS NULL",
                             (keep,)).fetchall()
    assert [r["id"] for r in open_rows] == [moved["id"]]
    assert fake_taskbuddy.task(lost)["assignee"]["handle"] == "press-outreach"
    assert ledger.counts["tasks_found"] == 1


def test_a_merged_reservation_resumed_by_the_plan_links_the_original_edition(conn, outreach_settings,
                                                                               fake_taskbuddy):
    """V10: a taskless review reservation moved by a same-batch merge (batch key
    review:2026-11#merged-t<id>) is resumed with a task whose batch and edition links use the
    original batch key, never the merge suffix."""
    from press_db import people

    keep = _journalist(conn, "Keep", _outlet(conn, "k"), score=9)
    drop = _journalist(conn, "Drop", _outlet(conn, "d"), score=8)
    _tb_down(fake_taskbuddy)
    _plan(conn, outreach_settings)
    moved = conn.execute("SELECT id FROM outreach_threads WHERE journalist_id = ?", (drop,)).fetchone()[0]
    people.merge(conn, keep, drop)
    assert "#merged-t" in conn.execute("SELECT batch_key FROM outreach_threads WHERE id = ?", (moved,)).fetchone()[0]

    _, ledger = _plan(conn, outreach_settings, today=TODAY + timedelta(days=1))
    assert ledger.counts["tasks_created"] == 1
    key = conn.execute("SELECT tb_task_key FROM outreach_threads WHERE id = ?", (moved,)).fetchone()[0]
    body = fake_taskbuddy.task(key)["body_md"]
    assert "(batch review:2026-11)" in body and "/markkinakatsaus/2026-11\n" in body
    assert "/markkinakatsaus/2026-11.csv" in body
    assert "#" not in "".join(line for line in body.splitlines() if not line.startswith("#"))   # headings aside
    assert "#" not in fake_taskbuddy.task(key)["title"]


# -- stranded batches (review M11) -------------------------------------------------------------
def test_a_pitch_run_that_failed_after_selection_is_reconciled_by_next_weeks_run(conn, outreach_settings,
                                                                                fake_taskbuddy):
    monday, next_monday = date(2026, 11, 30), date(2026, 12, 7)           # ISO weeks 49 and 50
    o1, o2 = _outlet(conn, "w1"), _outlet(conn, "w2")
    found, gone = _journalist(conn, "Lost create", o1), _journalist(conn, "Never created", o2)
    for jid, o in ((found, o1), (gone, o2)):
        _article(conn, jid, o, monday - timedelta(days=1))
    _tb_down(fake_taskbuddy)
    status_key, _ = _plan(conn, outreach_settings, kind="pitch", today=monday)
    assert status_key == "pitch:2026-W49" and all(t["tb_task_key"] is None for t in _threads(conn))
    lost = _lost_create(fake_taskbuddy, f"outreach:pitch:2026-W49:{found}")
    for jid, o in ((found, o1), (gone, o2)):                               # both have a new hook next week
        _article(conn, jid, o, next_monday - timedelta(days=1), title="Uusi juttu")

    key, ledger = _plan(conn, outreach_settings, kind="pitch", today=next_monday)
    old = {t["journalist_id"]: t for t in _threads(conn, "pitch:2026-W49")}
    assert old[found]["tb_task_key"] == lost and old[found]["closed_at"] is None
    assert fake_taskbuddy.task(lost)["assignee"]["handle"] == "press-outreach"
    assert old[gone]["close_reason"] == "expired" and old[gone]["tb_task_key"] is None
    assert ledger.counts["reconciled: linked"] == 1 and ledger.counts["reconciled: expired"] == 1
    # The expired row no longer blocks: the journalist is in this week's batch; the linked one is
    # still an open conversation.
    assert [t["journalist_id"] for t in _threads(conn, key)] == [gone]
    assert ledger.counts["blocked: open conversation"] == 1


def test_a_review_outage_on_day_10_is_reconciled_by_next_months_run(conn, outreach_settings, fake_taskbuddy):
    jid = _journalist(conn, "Review person", _outlet(conn, "r"))
    _tb_down(fake_taskbuddy)
    _plan(conn, outreach_settings, today=date(2026, 12, 10))
    assert _threads(conn, "review:2026-11")[0]["tb_task_key"] is None

    # January 1: the December edition is not out yet, but the stranded November row is closed.
    _, ledger = _plan(conn, outreach_settings, today=date(2027, 1, 1), check=lambda s, m: (False, "HTTP 404"))
    [old] = _threads(conn, "review:2026-11")
    assert old["close_reason"] == "expired" and ledger.counts["reconciled: expired"] == 1
    assert _threads(conn, "review:2026-12") == [] and fake_taskbuddy.count("tasks.create") == 0
    assert outreach.first_message_block(conn, outreach_settings, jid, f"j{jid}@example.fi", "review",
                                        date(2027, 1, 2)) is None
    key, _ = _plan(conn, outreach_settings, today=date(2027, 1, 2))
    assert [t["journalist_id"] for t in _threads(conn, key)] == [jid] and _threads(conn, key)[0]["tb_task_key"]


def test_reconciliation_never_expires_a_row_on_a_cut_marker_search(conn, outreach_settings, fake_taskbuddy,
                                                                     monkeypatch):
    """V6: a marker search whose page is full without the exact marker raises instead of reading as
    "no task", so reconciliation stops and the stranded row stays open for a later run."""
    _journalist(conn, "Review person", _outlet(conn, "r"))
    _tb_down(fake_taskbuddy)
    _plan(conn, outreach_settings, today=date(2026, 12, 10))
    [row] = _threads(conn, "review:2026-11")
    for i in range(2):     # the marker in running text: the quoted search finds these, not the line
        fake_taskbuddy.act("tasks.create", {"space": "voltikka", "title": f"Muistio {i}",
                                            "body_md": f"Katso {row['marker']} myöhemmin."}, "worker")
    monkeypatch.setattr(TaskBuddy, "search_limit", 2)
    no_edition = lambda s, m: (False, "HTTP 404")                         # noqa: E731
    _, ledger = _plan(conn, outreach_settings, today=date(2027, 1, 1), check=no_edition)
    assert _threads(conn, "review:2026-11")[0]["closed_at"] is None
    assert "reconciled: expired" not in ledger.counts and ledger.outcomes["taskbuddy"][1] >= 1
    monkeypatch.setattr(TaskBuddy, "search_limit", 200)
    _, ledger = _plan(conn, outreach_settings, today=date(2027, 1, 1), check=no_edition)
    assert _threads(conn, "review:2026-11")[0]["close_reason"] == "expired"
    assert ledger.counts["reconciled: expired"] == 1


def test_reconciliation_leaves_the_other_kind_and_the_current_batch_alone(conn, outreach_settings, fake_taskbuddy):
    jid = _journalist(conn, "Pitch person", _outlet(conn, "p"))
    _article(conn, jid, conn.execute("SELECT primary_outlet_id FROM journalists WHERE id = ?", (jid,)).fetchone()[0],
             TODAY)
    _tb_down(fake_taskbuddy)
    _plan(conn, outreach_settings, kind="pitch")                         # pitch:2026-W49, no task
    _plan(conn, outreach_settings, kind="review", check=lambda s, m: (False, "HTTP 404"))
    [pitch] = _threads(conn, "pitch:2026-W49")
    assert pitch["closed_at"] is None                                     # a review run never touches pitches
    _, ledger = _plan(conn, outreach_settings, kind="pitch", today=TODAY + timedelta(days=1))
    assert "reconciled: expired" not in ledger.counts                     # its own batch resumes instead
    assert _threads(conn, "pitch:2026-W49")[0]["tb_task_key"]


# -- suppression right before each step (VOL-58 D21); erasure refuses during a run (D22) -----------
def test_an_address_suppressed_between_selection_and_reservation_reserves_nothing(conn, outreach_settings,
                                                                                 fake_taskbuddy, monkeypatch):
    """A `suppress` by hand commits after the selection read: the reservation checks it again."""
    suppressed = _journalist(conn, "Suppressed Meanwhile", _outlet(conn, "e1"), 9)
    kept = _journalist(conn, "Kept", _outlet(conn, "e2"), 8)
    select = outreach._select

    def select_then_suppress(*args, **kwargs):
        chosen = select(*args, **kwargs)
        conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES (?, 'pyyntö', ?)",
                     (f"j{suppressed}@example.fi", now()))
        return chosen

    monkeypatch.setattr(outreach, "_select", select_then_suppress)
    _, ledger = _plan(conn, outreach_settings)
    assert [t["journalist_id"] for t in _threads(conn)] == [kept] and ledger.counts["selected"] == 1
    assert len(fake_taskbuddy.tasks) == 1


def test_an_address_suppressed_before_the_create_gets_no_task(conn, outreach_settings, fake_taskbuddy, monkeypatch):
    jid = _journalist(conn, "Opted Out", _outlet(conn, "s1"))
    find = TaskBuddy.find_by_marker

    def find_then_suppress(self, marker):
        conn.execute("INSERT OR IGNORE INTO suppression_list (email, reason, added_at) VALUES (?, 'opt-out', ?)",
                     (f"j{jid}@example.fi", now()))
        return find(self, marker)

    monkeypatch.setattr(TaskBuddy, "find_by_marker", find_then_suppress)
    _, ledger = _plan(conn, outreach_settings)
    assert ledger.counts["tasks_blocked"] == 1 and fake_taskbuddy.count("tasks.create") == 0
    assert _threads(conn)[0]["close_reason"] == "blocked"


def test_an_erasure_during_a_plan_run_is_refused_and_changes_nothing(conn, outreach_settings, fake_taskbuddy,
                                                                     monkeypatch):
    """D22: the plan run's row is `running` while tasks.create is in flight, so an erasure started
    then refuses inside its transaction; the task is linked as usual, and the erasure run after
    the plan run ended deletes it."""
    from press_db import people
    from press_db.mail import Gmail

    jid = _journalist(conn, "Erased During Create", _outlet(conn, "c1"))
    create = TaskBuddy.create_task
    refused = []

    def create_then_erase(self, *args, **kwargs):
        made = create(self, *args, **kwargs)
        with pytest.raises(people.OutreachRunning, match="outreach_plan_reviews"):
            people.delete(conn, jid, "pyyntö")
        refused.append(True)
        return made

    monkeypatch.setattr(TaskBuddy, "create_task", create_then_erase)
    _, ledger = _plan(conn, outreach_settings)
    assert refused and ledger.counts["tasks_created"] == 1
    [row] = _threads(conn)
    assert row["journalist_id"] == jid and row["tb_task_key"] in fake_taskbuddy.tasks
    assert conn.execute("SELECT 1 FROM journalists WHERE id = ?", (jid,)).fetchone()
    assert not conn.execute("SELECT 1 FROM erasure_leftovers").fetchone()

    people.delete(conn, jid, "pyyntö")                   # the run has ended
    assert people.erasure_cleanup(conn, TaskBuddy(outreach_settings), Gmail(outreach_settings))["left"] == 0
    assert fake_taskbuddy.tasks == {}


def test_the_pitch_window_is_the_utc_span_of_the_helsinki_days(conn, outreach_settings, fake_taskbuddy):
    """CodeRabbit: published_at is stored in UTC. 00:30 Helsinki on the first day of the window is
    22:30 UTC the day before: it counts. An article dated after the plan day does not."""
    first = TODAY - timedelta(days=7)
    early, late, future = (_journalist(conn, n, _outlet(conn, n)) for n in ("early", "late", "future"))
    for jid, at in ((early, f"{first - timedelta(days=1)}T22:30:00Z"),          # 00:30 Helsinki on `first`
                    (late, f"{TODAY}T21:30:00Z"),                               # 23:30 Helsinki today
                    (future, f"{TODAY + timedelta(days=1)}T10:00:00Z")):
        aid = _article(conn, jid, _outlet(conn, f"o{jid}"), TODAY)
        conn.execute("UPDATE articles SET published_at = ? WHERE id = ?", (at, aid))
    key, _ = _plan(conn, outreach_settings, kind="pitch")
    assert sorted(t["journalist_id"] for t in _threads(conn, key)) == [early, late]
