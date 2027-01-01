"""`outreach tally` (VOL-58 U8, DW7): monthly counts and stories, posted once per month."""

import json
from datetime import date

from fakes import parse_mentions
from test_match import _ingest
from test_outreach_plan import _article, _journalist, _outlet, _sent_first

from press_db import cli, ledger, match, outreach, outreach_tally, pipeline
from press_db.ledger import Ledger
from press_db.taskbuddy import TaskBuddy

TODAY = date(2026, 12, 3)


READY_JOBS = ("outreach_sync", "discover", "fetch_and_enrich", "match")


def _ready(conn, started_at="2026-12-02T08:00:00Z", jobs=READY_JOBS, status="ok", counts="{}"):
    """Runs of the mailbox sync, the article discovery, the article fetch and the author matching, in
    that order, started (and finished) at started_at (UTC), the matching one second later."""
    for job in jobs:
        at = started_at.replace(":00Z", ":01Z") if job == "match" else started_at
        conn.execute("INSERT INTO runs (job, started_at, finished_at, status, counts) VALUES (?, ?, ?, ?, ?)",
                     (job, at, at, status, counts))


def _tally(conn, settings, today=TODAY, ready=True):
    if ready:
        _ready(conn, f"{today:%Y-%m-%d}T06:00:00Z")
    ledger = Ledger(conn, outreach_tally.JOB, None)
    months = outreach_tally.tally(conn, settings, ledger, TaskBuddy(settings), today)
    status = "failed" if ledger.all_failed() else "ok"
    ledger.finish(status)
    return months, status


def _msg(conn, tid, direction, kind, at, state=None):
    conn.execute("INSERT INTO outreach_messages (thread_id, direction, kind, state, at) VALUES (?, ?, ?, ?, ?)",
                 (tid, direction, kind, state or ("sent" if direction == "out" else "received"), at))


def _tally_tasks(fake):
    return [t for t in fake.tasks.values() if "outreach-tally" in t["labels"]]


def _comments(fake):
    return [c["body_md"] for t in _tally_tasks(fake) for c in t["comments"]]


def _seed(conn):
    """A November with every kind of event. Times are UTC; months are Helsinki months."""
    a, b, c = _outlet(conn, "a"), _outlet(conn, "b"), _outlet(conn, "c")
    j1 = _journalist(conn, "Yksi Toimittaja", a)
    t1 = _sent_first(conn, j1, a, date(2026, 11, 2), "review:2026-10")
    _msg(conn, t1, "out", "follow_up", "2026-11-10T09:00:00Z")
    _msg(conn, t1, "in", "reply", "2026-11-12T09:00:00Z")
    _msg(conn, t1, "in", "auto", "2026-11-12T10:00:00Z")                      # not a reply
    _msg(conn, t1, "out", "answer", "2026-11-13T09:00:00Z")                   # not a first or follow-up
    j2 = _journalist(conn, "Kaksi Toimittaja", b)
    t2 = _sent_first(conn, j2, b, date(2026, 11, 5), "review:2026-10", state="uncertain")   # counts
    _msg(conn, t2, "in", "bounce", "2026-11-06T09:00:00Z")
    j3 = _journalist(conn, "Kolme Toimittaja", c)
    _sent_first(conn, j3, c, date(2026, 11, 20), "pitch:2026-W47", kind="pitch", state="sending")  # not counted
    j4 = _journalist(conn, "Neljä Toimittaja", a)
    t4 = _sent_first(conn, j4, a, date(2026, 10, 15), "pitch:2026-W42", kind="pitch")          # October
    _msg(conn, t4, "in", "opt_out", "2026-10-31T23:30:00Z")                   # 1 November in Helsinki
    j5 = _journalist(conn, "Viisi Toimittaja", b)
    t5 = _sent_first(conn, j5, b, date(2026, 10, 20), "pitch:2026-W43", kind="pitch")
    conn.execute("UPDATE outreach_threads SET close_reason = 'opt_out', closed_at = '2026-11-25T10:00:00Z' "
                 "WHERE id = ?", (t5,))                                        # agent label: no inbound row
    j6 = _journalist(conn, "Kuusi Toimittaja", c)
    _sent_first(conn, j6, c, date(2026, 7, 25), "pitch:2026-W30", kind="pitch")   # 99 days before 1 Nov

    # Stories.
    s1 = _article(conn, j1, a, date(2026, 11, 15), title="Voltikka: hinnat nousevat", mentions=1)
    copy = _article(conn, j1, b, date(2026, 11, 16), title="Voltikka: hinnat nousevat!", mentions=None, links=1)
    conn.execute("UPDATE articles SET syndication_of = ? WHERE id = ?", (s1, copy))
    _article(conn, j1, a, date(2026, 11, 16), title="Mallin mielestä mainitsee", mentions=1, alias=0)  # model only
    _article(conn, j4, a, date(2026, 11, 20), title="Linkki vertailuun", links=1)        # first 15 Oct: in window
    _article(conn, j6, c, date(2026, 11, 1), title="Liian myöhään", mentions=1)          # first 99 days earlier
    _article(conn, j2, b, date(2026, 11, 1), title="Ennen viestiä", mentions=1)          # before the first message
    _article(conn, j3, c, date(2026, 11, 25), title="Vain varaus", links=1)               # sending only: no first
    _article(conn, j1, a, date(2026, 12, 1), title="Joulukuussa", mentions=1)            # December: not yet due
    return {"j1": j1, "s1": s1}


def test_seeded_month_gives_correct_counts_and_is_posted_once(conn, outreach_settings, fake_taskbuddy):
    _seed(conn)
    months, status = _tally(conn, outreach_settings)
    assert status == "ok" and months == ["2026-07", "2026-08", "2026-09", "2026-10", "2026-11"]
    [task] = _tally_tasks(fake_taskbuddy)
    assert task["title"] == "Outreach tally" and task["status"] == "todo"
    assert task["assignee"]["handle"] == "seppo-puusa"
    assert "Marker: outreach:tally" in task["body_md"].splitlines()
    comments = _comments(fake_taskbuddy)
    assert [c.splitlines()[0] for c in comments] == [f"Outreach tally {m}" for m in months]

    november = comments[-1]
    for line in ("- First messages: 2", "- Follow-ups: 1", "- Replies: 1", "- Opt-outs: 2", "- Bounces: 1",
                 "- Stories that mention or link Voltikka: 2"):
        assert line in november.splitlines(), line
    # One line per story: the syndicated copy is the same story, listed at its first qualifying copy.
    assert '- 2026-11-15 Outlet a: "Voltikka: hinnat nousevat" https://example.fi/' in november
    assert "(mention)" in november and '"Linkki vertailuun"' in november and "(link)" in november
    for absent in ("hinnat nousevat!", "Mallin mielestä", "Liian myöhään", "Ennen viestiä", "Vain varaus",
                   "Joulukuussa"):
        assert absent not in november
    october = comments[-2]
    assert "- First messages: 2" in october.splitlines() and "- Opt-outs: 0" in october.splitlines()
    assert "- Stories that mention or link Voltikka: 0" in october.splitlines() and "- none" in october

    # Rerun: every month has its runs row, so nothing is read or posted.
    calls = len(fake_taskbuddy.calls)
    assert _tally(conn, outreach_settings) == ([], "ok")
    assert len(fake_taskbuddy.calls) == calls and len(_comments(fake_taskbuddy)) == 5
    # Without the runs rows (a run that posted and then failed): the heading check stops a repost.
    conn.execute("DELETE FROM runs WHERE job LIKE 'outreach_tally:%'")
    assert _tally(conn, outreach_settings)[1] == "ok"
    assert len(_comments(fake_taskbuddy)) == 5 and len(_tally_tasks(fake_taskbuddy)) == 1
    assert conn.execute("SELECT COUNT(*) FROM runs WHERE job = 'outreach_tally:2026-11' AND status = 'ok'"
                        ).fetchone()[0] == 1
    # Next month: only December is due, and it uses the same task.
    _tally(conn, outreach_settings, date(2027, 1, 1))
    assert [c.splitlines()[0] for c in _comments(fake_taskbuddy)][-1] == "Outreach tally 2026-12"
    assert "Joulukuussa" in _comments(fake_taskbuddy)[-1] and len(_tally_tasks(fake_taskbuddy)) == 1


def test_no_conversation_means_nothing_to_post(conn, outreach_settings, fake_taskbuddy):
    assert _tally(conn, outreach_settings) == ([], "ok")
    assert fake_taskbuddy.calls == []


def test_taskbuddy_down_posts_nothing_and_the_next_run_posts_the_missed_months(conn, outreach_settings,
                                                                               fake_taskbuddy):
    a = _outlet(conn, "a")
    j = _journalist(conn, "Yksi Toimittaja", a)
    _sent_first(conn, j, a, date(2026, 10, 6), "review:2026-09")
    _sent_first(conn, j, a, date(2026, 11, 9), "pitch:2026-W46", kind="pitch")
    # 1 November: October is due, but Task Buddy is down.
    fake_taskbuddy.fail_next("tasks.list", TaskBuddy.attempts)
    assert _tally(conn, outreach_settings, date(2026, 11, 1)) == ([], "failed")
    assert fake_taskbuddy.tasks == {}
    # The December run posts the missed October and November.
    assert _tally(conn, outreach_settings) == (["2026-10", "2026-11"], "ok")
    assert [c.splitlines()[0] for c in _comments(fake_taskbuddy)] == ["Outreach tally 2026-10",
                                                                      "Outreach tally 2026-11"]


def test_a_failure_after_some_months_fails_the_job_and_posts_only_the_rest_next_time(conn, outreach_settings,
                                                                                    fake_taskbuddy):
    a = _outlet(conn, "a")
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", a), a, date(2026, 10, 6), "review:2026-09")
    fake_taskbuddy.fail_after("tasks.comment", 1, status=403)
    assert _tally(conn, outreach_settings) == (["2026-10"], "failed")
    assert _tally(conn, outreach_settings) == (["2026-11"], "ok")
    assert [c.splitlines()[0] for c in _comments(fake_taskbuddy)] == ["Outreach tally 2026-10",
                                                                      "Outreach tally 2026-11"]


def test_a_lost_create_answer_finds_the_task_instead_of_creating_a_second(conn, outreach_settings, fake_taskbuddy):
    a = _outlet(conn, "a")
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", a), a, date(2026, 11, 6), "review:2026-10")
    fake_taskbuddy.lose_next_response("tasks.create")
    assert _tally(conn, outreach_settings) == (["2026-11"], "ok")
    assert len(_tally_tasks(fake_taskbuddy)) == 1 and len(_comments(fake_taskbuddy)) == 1


def test_cli_tally_runs_the_job_and_skips_when_not_configured(conn, settings, outreach_settings, fake_taskbuddy,
                                                             monkeypatch, capsys):
    a = _outlet(conn, "a")
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", a), a, date(2026, 11, 6), "review:2026-10")
    monkeypatch.setattr(outreach, "helsinki_today", lambda: TODAY)
    _ready(conn)
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "tally"]) == 0
    assert len(_comments(fake_taskbuddy)) == 1
    monkeypatch.setenv("TASKBUDDY_TOKEN", "")
    assert cli.main(["--settings", str(outreach_settings.path), "outreach", "tally"]) == 0
    assert "outreach tally: skipped (not configured: TASKBUDDY_TOKEN)" in capsys.readouterr().out


def test_a_month_waits_for_a_sync_and_an_article_fetch_that_started_after_it_ended(conn, outreach_settings,
                                                                                  fake_taskbuddy):
    """Review M9: November's tally needs the mail of 30 November and the articles published then."""
    a = _outlet(conn, "a")
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", a), a, date(2026, 11, 6), "review:2026-10")
    # Nothing ran yet; then only runs before the month ended (30 Nov 23:59 Helsinki = 21:59 UTC),
    # a failed sync after it, and an ok sync without an article fetch after it.
    assert _tally(conn, outreach_settings, ready=False) == ([], "ok")
    _ready(conn, "2026-11-30T21:59:00Z")
    _ready(conn, "2026-12-01T07:00:00Z", jobs=["outreach_sync"], status="failed")
    _ready(conn, "2026-12-01T07:00:00Z", jobs=["outreach_sync"])
    assert _tally(conn, outreach_settings, ready=False) == ([], "ok")
    assert _comments(fake_taskbuddy) == [] and fake_taskbuddy.calls == []
    waiting = conn.execute("SELECT counts FROM runs WHERE job = 'outreach_tally' ORDER BY id DESC").fetchone()[0]
    assert '"waiting": 1' in waiting
    # A daily discovery and article fetch, then the matching on Monday 7 December: November posts, once.
    _ready(conn, "2026-12-01T07:30:00Z", jobs=["discover", "fetch_and_enrich"])
    assert _tally(conn, outreach_settings, date(2026, 12, 7), ready=False) == ([], "ok")
    _ready(conn, "2026-12-07T11:00:00Z", jobs=["match"])
    assert _tally(conn, outreach_settings, date(2026, 12, 8), ready=False) == (["2026-11"], "ok")
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    assert [c.splitlines()[0] for c in _comments(fake_taskbuddy)] == ["Outreach tally 2026-11"]
    assert "Incomplete" not in _comments(fake_taskbuddy)[0]


def _november(conn):
    a = _outlet(conn, "a")
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", a), a, date(2026, 11, 6), "review:2026-10")
    _ready(conn, "2026-12-01T07:00:00Z", jobs=["outreach_sync"])


def test_a_failed_discovery_then_an_ok_article_fetch_waits_and_the_recovery_posts(conn, outreach_settings,
                                                                                fake_taskbuddy):
    """V5: the daily job runs `enrich` even when `discover` failed; that fetch (even of an empty
    batch) does not prove the month's late articles were found."""
    _november(conn)
    _ready(conn, "2026-12-07T11:00:00Z", jobs=["discover"], status="failed")
    _ready(conn, "2026-12-07T11:30:00Z", jobs=["fetch_and_enrich"])
    assert _tally(conn, outreach_settings, date(2026, 12, 8), ready=False) == ([], "ok")
    assert fake_taskbuddy.calls == []
    # A discovery that found articles, then a fetch in which one of them failed: still waiting.
    _ready(conn, "2026-12-08T08:00:00Z", jobs=["discover"])
    _ready(conn, "2026-12-08T09:00:00Z", jobs=["fetch_and_enrich"], counts='{"enriched": 3, "fetch_retry": 1}')
    _ready(conn, "2026-12-08T10:00:00Z", jobs=["fetch_and_enrich"], counts='{"enriched": 3, "errors": 1}')
    _ready(conn, "2026-12-08T10:30:00Z", jobs=["match"])
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    assert fake_taskbuddy.calls == []
    # The recovery: a fetch that read every article, matched afterwards, posts November, complete.
    _ready(conn, "2026-12-08T12:00:00Z", jobs=["fetch_and_enrich"], counts='{"enriched": 1}')
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    _ready(conn, "2026-12-08T13:00:00Z", jobs=["match"])
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == (["2026-11"], "ok")
    [november] = _comments(fake_taskbuddy)
    assert november.startswith(f"Outreach tally 2026-11\n\n{outreach_tally.SCOPE}\n\n- First messages: 1")


def test_on_day_10_an_incomplete_month_posts_with_an_incomplete_line(conn, outreach_settings, fake_taskbuddy):
    """V5: the schedule's last tick posts the month anyway, saying why it may be incomplete."""
    _november(conn)
    _ready(conn, "2026-12-07T11:00:00Z", jobs=["discover"], status="failed")
    _ready(conn, "2026-12-07T11:30:00Z", jobs=["fetch_and_enrich"])
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    assert _tally(conn, outreach_settings, date(2026, 12, 10), ready=False) == (["2026-11"], "ok")
    [november] = _comments(fake_taskbuddy)
    lines = november.splitlines()
    assert lines[0] == "Outreach tally 2026-11"
    assert lines[2] == outreach_tally.SCOPE
    assert lines[4] == "Incomplete: no ok article discovery since the month ended."
    assert "- First messages: 1" in lines
    run = conn.execute("SELECT counts FROM runs WHERE job = 'outreach_tally:2026-11'").fetchone()[0]
    assert '"incomplete": "no ok article discovery since the month ended"' in run
    assert _tally(conn, outreach_settings, date(2026, 12, 10), ready=False) == ([], "ok")   # posted once


NO_FETCH = "no complete article fetch without failed articles after the discovery"
NO_MATCH = "no ok author matching after the article fetch"


def _run(conn, job, started, finished=None, status="ok", counts="{}"):
    """One run on December days of 2026: "01 07:30" (UTC)."""
    at = [f"2026-12-{t.replace(' ', 'T')}:00Z" if t else None for t in (started, finished or started)]
    conn.execute("INSERT INTO runs (job, started_at, finished_at, status, counts) VALUES (?, ?, ?, ?, ?)",
                 (job, *at, status, counts))


def test_later_daily_runs_ask_for_no_newer_match(conn, outreach_settings):
    """VOL-125: the earliest discovery and clean fetch after the month count, so the match that
    followed them stays enough however many daily runs come after it."""
    _november(conn)
    _run(conn, "discover", "01 07:30", "01 07:50")
    _run(conn, "fetch_and_enrich", "01 07:50", "01 08:20")
    _run(conn, "match", "07 11:00")
    assert outreach_tally.incomplete(conn, "2026-11") is None
    for day in ("08", "09"):
        _run(conn, "discover", f"{day} 07:30", f"{day} 07:50")
        _run(conn, "fetch_and_enrich", f"{day} 07:50", f"{day} 08:20")
        assert outreach_tally.incomplete(conn, "2026-11") is None


def test_the_match_must_follow_the_first_clean_fetch_not_an_unclean_one(conn, outreach_settings):
    _november(conn)
    _run(conn, "discover", "01 07:30", "01 07:50")
    _run(conn, "fetch_and_enrich", "01 07:50", "01 08:20", counts='{"fetch_retry": 1}')
    _run(conn, "match", "01 11:00")
    assert outreach_tally.incomplete(conn, "2026-11") == NO_FETCH
    _run(conn, "discover", "02 07:30", "02 07:50")
    _run(conn, "fetch_and_enrich", "02 07:50", "02 08:20")
    assert outreach_tally.incomplete(conn, "2026-11") == NO_MATCH
    _run(conn, "match", "02 08:19")                       # started while the fetch was still at work
    _run(conn, "match", "07 11:00", status="failed")
    assert outreach_tally.incomplete(conn, "2026-11") == NO_MATCH
    _run(conn, "match", "08 11:00")
    assert outreach_tally.incomplete(conn, "2026-11") is None


def test_a_match_in_the_second_the_fetch_ended_waits_for_the_next_match(conn, outreach_settings, fake_taskbuddy,
                                                                        monkeypatch):
    """Run times have whole seconds. This match listed its articles before the fetch stored its last one."""
    yle = conn.execute("SELECT id FROM outlets WHERE key = 'yle'").fetchone()[0]
    _sent_first(conn, _journalist(conn, "Yksi Toimittaja", yle), yle, date(2026, 11, 6), "review:2026-10")
    _ready(conn, "2026-12-01T07:00:00Z", jobs=["outreach_sync", "discover"])
    clock = ["2026-12-07T11:00:00Z"]
    for module in (ledger, match, pipeline):
        monkeypatch.setattr(module, "now", lambda: clock[0])
    fetch = Ledger(conn, "fetch_and_enrich", None)
    assert cli.job_match(conn, outreach_settings) == "ok"
    _ingest(conn, "https://yle.fi/a/74-1", ["Yksi Toimittaja"], title="Voltikka vertaili", voltikka_alias_match=True,
            published="2026-11-20T08:00:00Z")
    fetch.finish()
    assert outreach_tally.incomplete(conn, "2026-11") == NO_MATCH
    assert _tally(conn, outreach_settings, date(2026, 12, 8), ready=False) == ([], "ok")
    assert _comments(fake_taskbuddy) == []
    clock[0] = "2026-12-07T11:00:01Z"
    assert cli.job_match(conn, outreach_settings) == "ok"
    assert _tally(conn, outreach_settings, date(2026, 12, 8), ready=False) == (["2026-11"], "ok")
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    [november] = _comments(fake_taskbuddy)
    assert "Incomplete" not in november and "- Stories that mention or link Voltikka: 1" in november.splitlines()


def test_an_outage_of_the_wider_searches_alone_does_not_hold_the_month_back(conn, outreach_settings):
    _november(conn)
    _run(conn, "discover", "01 07:30", "01 07:50", status="failed", counts='{"google_errors": 16}')   # price news too
    _run(conn, "discover", "01 08:30", "01 08:50", status="budget_stopped")
    for job, start in (("fetch_and_enrich", "01 09:00"), ("match", "01 09:10")):
        _run(conn, job, start)
    assert "no ok article discovery" in outreach_tally.incomplete(conn, "2026-11")
    _run(conn, "discover", "02 07:30", "02 07:50", status="failed", counts='{"price_news_complete": 1}')
    assert outreach_tally.incomplete(conn, "2026-11") == NO_FETCH
    _run(conn, "fetch_and_enrich", "02 07:50", "02 08:00")
    _run(conn, "match", "07 11:00")
    assert outreach_tally.incomplete(conn, "2026-11") is None


def test_partial_and_limited_fetches_do_not_count(conn, outreach_settings):
    _november(conn)
    _run(conn, "discover", "01 07:30", "01 07:50")
    _run(conn, "fetch_and_enrich", "01 08:00", counts='{"limited": 1}')
    _run(conn, "fetch_and_enrich", "01 09:00", status="budget_stopped")
    _run(conn, "fetch_and_enrich", "01 07:40", "01 08:10")       # started before the discovery finished
    _run(conn, "match", "07 11:00")
    assert outreach_tally.incomplete(conn, "2026-11") == NO_FETCH


def test_a_limited_enrich_run_is_marked_in_its_counts(conn, outreach_settings):
    outreach_settings.env["OPENROUTER_API_KEY"] = "never-called"   # there is no article to read
    for limit, expected in ((5, {"limited": 1}), (None, {})):
        assert cli.job_enrich(conn, outreach_settings, limit) == "ok"
        counts = conn.execute("SELECT counts FROM runs ORDER BY id DESC LIMIT 1").fetchone()[0]
        assert json.loads(counts) == expected
    outreach_settings.raw["max_articles_per_run"] = 5
    assert cli.job_enrich(conn, outreach_settings) == "ok"
    assert json.loads(conn.execute("SELECT counts FROM runs ORDER BY id DESC LIMIT 1").fetchone()[0]) == {"limited": 1}


def test_a_missed_monday_posts_on_day_10_as_incomplete(conn, outreach_settings, fake_taskbuddy):
    _november(conn)
    for day in range(1, 11):
        _run(conn, "discover", f"{day:02d} 07:30", f"{day:02d} 07:50")
        _run(conn, "fetch_and_enrich", f"{day:02d} 07:50", f"{day:02d} 07:55")
    assert _tally(conn, outreach_settings, date(2026, 12, 9), ready=False) == ([], "ok")
    assert fake_taskbuddy.calls == []
    assert _tally(conn, outreach_settings, date(2026, 12, 10), ready=False) == (["2026-11"], "ok")
    [line] = [x for x in _comments(fake_taskbuddy)[0].splitlines() if x.startswith("Incomplete:")]
    assert NO_MATCH in line


def test_an_article_title_mentions_nobody_in_task_buddy(conn, outreach_settings, fake_taskbuddy):
    a = _outlet(conn, "a")
    j = _journalist(conn, "Yksi Toimittaja", a)
    _sent_first(conn, j, a, date(2026, 11, 2), "review:2026-10")
    _article(conn, j, a, date(2026, 11, 10), title="Voltikka ja @press-outreach kommentoivat", mentions=1)
    _tally(conn, outreach_settings)
    [november] = _comments(fake_taskbuddy)
    assert "Voltikka ja @\u200dpress-outreach kommentoivat" in november
    assert parse_mentions(november) == []
    assert parse_mentions("@press-outreach") == ["press-outreach"]   # the port does find a mention


def test_a_mention_with_an_impossible_date_does_not_stop_the_month(conn, outreach_settings, fake_taskbuddy):
    """Earlier versions stored dates without a calendar check. Such an article needs no author and no
    first message to stop every month, so it is left out like an article without a date."""
    _november(conn)
    a = _outlet(conn, "x")
    j = _journalist(conn, "Kaksi Toimittaja", a)
    _sent_first(conn, j, a, date(2026, 11, 2), "pitch:2026-W45", kind="pitch")
    _article(conn, j, a, date(2026, 11, 15), title="Kelvollinen juttu", mentions=1)
    for n, published in enumerate(["2027-02-30", "2027-02-30T10:00:00Z", "0001-01-01T00:00:00Z", "0001-03-01", "9999-12-31T23:59:59Z"]):
        bad = _article(conn, j, a, date(2026, 11, 16), title=f"Rikki {n}", mentions=1)
        conn.execute("UPDATE articles SET published_at = ? WHERE id = ?", (published, bad))
        conn.execute("DELETE FROM article_authors WHERE article_id = ?", (bad,))
    assert _tally(conn, outreach_settings) == (["2026-11"], "ok")
    assert _tally(conn, outreach_settings, ready=False) == ([], "ok")
    [text] = _comments(fake_taskbuddy)
    assert "Kelvollinen juttu" in text and "Rikki" not in text
