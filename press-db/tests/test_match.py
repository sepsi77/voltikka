"""VOL-125 U1: byline evidence waits with the article, and `press-db match` links it weekly."""

import csv
import json
import random
import sqlite3
import threading
from datetime import date

import pytest

from press_db import cli, evidence, match, outreach, people, pipeline, report
from press_db.db import MIGRATIONS, connect, migrate, now
from press_db.extract import Extracted, extract
from press_db.ledger import Ledger
from press_db.net import Page
from press_db.outlets import Outlets, sync
from press_db.pipeline import Outcome, apply

TITLE = "Pörssisähkö kallistuu huomenna rajusti"


def _outlet(conn, key):
    return conn.execute("SELECT id FROM outlets WHERE key = ?", (key,)).fetchone()[0]


def _new(conn, url, outlet="yle"):
    aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, discovered_at, discovered_via) "
                       "VALUES ('electricity_prices', ?, ?, ?, 'rss')", (url, _outlet(conn, outlet), now())).lastrowid
    conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (url, aid))
    return aid


def _result(aid, names=(), agencies=(), raw=None, urls=None, title=TITLE, relevant=True, final_url=None,
            published="2026-11-01T08:00:00Z", **enriched):
    """A body-scope fetch and enrichment result, as the worker thread returns it."""
    raw = raw or ", ".join([*names, *agencies]) or None
    ext = Extracted(title=title, people=list(names), agencies=list(agencies), byline_raw=raw,
                    author_source="jsonld" if raw else "none", author_urls=urls or {})
    return Outcome(aid, fetch_method="direct", final_url=final_url, ext=ext, title=title, llm_scope="body",
                   published_at=published,
                   enriched={"is_relevant": relevant, "angles": [], "summary_fi": "x", "quoted_sources": [],
                             "competitors_mentioned": [], "mentions_voltikka": False, "byline_people": [],
                             "byline_agencies": [], **enriched})


def _row(conn, aid):
    return dict(conn.execute("SELECT * FROM articles WHERE id = ?", (aid,)).fetchone())


def _read(conn, row, names=(), sections=None, **result):
    """Store one reading of an article that the run selected as this row."""
    apply(conn, Outlets(conn), row, _result(row["id"], names, **result), Ledger(conn, "t", None), sections or {})


def _ingest(conn, url, names=(), outlet="yle", sections=None, **result):
    aid = _new(conn, url, outlet)
    apply(conn, Outlets(conn), _row(conn, aid), _result(aid, names, **result), Ledger(conn, "t", None), sections or {})
    return aid


def _waiting(conn):
    return {r[0] for r in conn.execute("SELECT article_id FROM pending_bylines")}


def _names(conn, aid):
    """The waiting names, one list per reading."""
    return [reading.names for reading in evidence.waiting(conn, aid)]


@pytest.fixture
def clock(monkeypatch):
    """Every stored time comes from clock[0], so several readings can share one second."""
    at = ["2026-11-02T10:00:00Z"]
    for module in (pipeline, people, match):
        monkeypatch.setattr(module, "now", lambda: at[0])
    return at


def _authors(conn, aid):
    return [r[0] for r in conn.execute("SELECT j.full_name FROM article_authors aa JOIN journalists j "
                                       "ON j.id = aa.journalist_id WHERE aa.article_id = ? ORDER BY j.full_name", (aid,))]


def _roots(conn):
    return dict(conn.execute("SELECT id, syndication_of FROM articles ORDER BY id").fetchall())


def _private(conn):
    """Everything stored about bylines, as one text."""
    return json.dumps([[tuple(r) for r in conn.execute(q)] for q in (
        "SELECT * FROM pending_bylines", "SELECT byline_raw FROM articles", "SELECT * FROM article_authors")],
        ensure_ascii=False)


# -- migration -------------------------------------------------------------------------------------
def test_migration_008_seeds_the_archive_from_price_relevance(tmp_path):
    old = sqlite3.connect(tmp_path / "old.db", isolation_level=None)
    old.execute("CREATE TABLE schema_version (version INTEGER PRIMARY KEY, applied_at TEXT)")
    for file in sorted(MIGRATIONS.glob("*.sql")):
        version = int(file.name.split("_", 1)[0])
        if version <= 7:
            for statement in file.read_text().split(";\n"):
                if statement.strip():
                    old.execute(statement)
            old.execute("INSERT INTO schema_version VALUES (?, 'x')", (version,))
    old.execute("INSERT INTO outlets (key, name) VALUES ('yle', 'Yle')")
    old.execute("INSERT INTO journalists (full_name, name_key, primary_outlet_id) VALUES ('A B', 'a b', 1)")
    for n, (status, relevant) in enumerate([("enriched", 1), ("enriched", 0), ("new", None)], 1):
        old.execute("INSERT INTO articles (topic, canonical_url, outlet_id, discovered_at, discovered_via, status, "
                    "is_relevant, byline_raw) VALUES ('t', ?, 1, 'x', 'rss', ?, ?, 'A B')", (f"u{n}", status, relevant))
    old.execute("INSERT INTO article_authors (article_id, journalist_id) VALUES (1, 1)")
    migrate(old)
    migrate(old)
    assert old.execute("SELECT in_archive, byline_raw FROM articles ORDER BY id").fetchall() == \
        [(1, "A B"), (0, "A B"), (0, "A B")]
    assert old.execute("SELECT COUNT(*) FROM pending_bylines").fetchone()[0] == 0   # history is not replayed
    assert old.execute("SELECT COUNT(*) FROM article_authors").fetchone()[0] == 1


def test_two_first_commands_after_a_deploy_apply_a_migration_once(tmp_path):
    """Both read schema 7 before either has the write lock, for example `match` and `outreach mail` at 13:00."""
    path = tmp_path / "press.db"
    first = connect(path)
    first.execute("DROP TABLE pending_bylines")
    first.execute("ALTER TABLE articles DROP COLUMN in_archive")
    first.execute("DELETE FROM schema_version WHERE version = 8")
    second_done = []

    def second():
        connect(path).close()
        second_done.append(True)

    first.execute("BEGIN IMMEDIATE")
    other = threading.Thread(target=second)
    other.start()
    other.join(0.3)
    assert other.is_alive()   # it has read version 7 and waits for the lock
    for statement in (MIGRATIONS / "008_news_archive.sql").read_text().split(";\n"):
        if statement.strip():
            first.execute(statement)
    first.execute("INSERT INTO schema_version VALUES (8, 'first')")
    first.execute("COMMIT")
    other.join(10)
    assert second_done == [True]
    assert first.execute("SELECT applied_at FROM schema_version WHERE version = 8").fetchall()[0][0] == "first"


def test_an_up_to_date_database_is_opened_without_the_write_lock(tmp_path):
    holder = connect(tmp_path / "press.db")
    holder.execute("BEGIN IMMEDIATE")
    reader = sqlite3.connect(tmp_path / "press.db", isolation_level=None, timeout=0)
    migrate(reader)
    holder.execute("ROLLBACK")


# -- ingestion -------------------------------------------------------------------------------------
def test_ingestion_keeps_the_byline_private_until_the_weekly_match(conn, settings):
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"], agencies=["STT"],
                  urls={"Maija Toimittaja": "https://yle.fi/p/1"})
    a = _row(conn, aid)
    assert (a["status"], a["in_archive"], a["byline_raw"]) == ("enriched", 1, None)
    assert (a["author_source"], a["agency_bylines"]) == ("jsonld", '["STT"]')
    assert conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == 0
    assert cli.main(["--settings", str(settings.path), "match"]) == 0
    assert _waiting(conn) == set() and _authors(conn, aid) == ["Maija Toimittaja"]
    assert _row(conn, aid)["byline_raw"] == "Maija Toimittaja, STT"
    assert conn.execute("SELECT byline_raw, author_url FROM article_authors").fetchone()[:] == \
        ("Maija Toimittaja, STT", "https://yle.fi/p/1")
    run = conn.execute("SELECT status, counts FROM runs WHERE job = 'match'").fetchone()
    assert run[0] == "ok" and json.loads(run[1]) == {"matched": 1, "authors_linked": 1, "syndicated_copies": 0}
    assert cli.job_match(conn, settings) == "ok"   # nothing left: links nothing twice
    assert conn.execute("SELECT COUNT(*) FROM article_authors").fetchone()[0] == 1


def test_only_price_journalism_with_a_named_person_waits(conn, settings):
    sections = settings.get("content_types")
    agency = _ingest(conn, "https://yle.fi/a/74-1", agencies=["STT"])
    guest = _ingest(conn, "https://yle.fi/a/74-2", ["Vieras Kirjoittaja"], title="Vieraskynä: Sähkön hinta",
                    sections=sections)
    none = _ingest(conn, "https://yle.fi/a/74-3")
    broad = _ingest(conn, "https://yle.fi/a/74-4", ["Maija Toimittaja"], relevant=False, in_archive=True)
    other = _ingest(conn, "https://yle.fi/a/74-5", ["Maija Toimittaja"], relevant=False)
    forced = _ingest(conn, "https://yle.fi/a/74-6", ["Liisa Virtanen"], in_archive=False)
    assert _waiting(conn) == {forced}
    assert [_row(conn, a)["in_archive"] for a in (agency, guest, none, broad, other, forced)] == [1, 1, 1, 1, 0, 1]
    # Agency and guest bylines never wait for a match, so they are stored on the article as before.
    assert [_row(conn, a)["byline_raw"] for a in (agency, guest, none, broad, other, forced)] == \
        ["STT", "Vieras Kirjoittaja", None, None, None, None]
    assert cli.job_match(conn, settings) == "ok"
    assert [r[0] for r in conn.execute("SELECT full_name FROM journalists")] == ["Liisa Virtanen"]


def test_article_and_evidence_are_stored_together_or_not_at_all(conn, monkeypatch):
    aid = _new(conn, "https://yle.fi/a/74-1")
    monkeypatch.setattr(evidence, "add", lambda *a: 1 / 0)
    with pytest.raises(ZeroDivisionError):
        apply(conn, Outlets(conn), _row(conn, aid), _result(aid, ["Maija Toimittaja"]), Ledger(conn, "t", None), {})
    conn.execute("ROLLBACK")   # as fetch_and_enrich does
    assert _row(conn, aid)["status"] == "new"


def test_each_reading_waits_and_a_lost_eligibility_drops_them_all(conn, settings):
    ledger, outlets = Ledger(conn, "t", None), Outlets(conn)
    # An alias URL's result, then the article's own result in the same run: both bylines get linked.
    survivor, alias = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://yle.fi/a/74-1-alias")
    before = _row(conn, survivor)
    apply(conn, outlets, _row(conn, alias), _result(alias, ["Maija Toimittaja"], final_url="https://yle.fi/a/74-1"),
          ledger, {})
    assert _waiting(conn) == {survivor}
    apply(conn, outlets, before, _result(survivor), ledger, {})
    assert _names(conn, survivor) == [["Maija Toimittaja"], []]   # the second page gave no byline
    apply(conn, outlets, before, _result(survivor, ["Liisa Virtanen"]), ledger, {})
    assert _names(conn, survivor) == [["Maija Toimittaja"], [], ["Liisa Virtanen"]]
    # No longer a price story, or a guest column: the evidence goes at once.
    guest, broad = (_ingest(conn, f"https://yle.fi/a/74-{n}", ["Maija Toimittaja"]) for n in (2, 3))
    apply(conn, outlets, _row(conn, broad), _result(broad, ["Maija Toimittaja"], relevant=False, in_archive=True), ledger, {})
    apply(conn, outlets, _row(conn, guest), _result(guest, ["Maija Toimittaja"], title="Vieraskynä: x"), ledger,
          settings.get("content_types"))
    assert _waiting(conn) == {survivor}


def test_each_author_keeps_the_byline_and_url_of_the_page_that_named_them(conn, settings):
    ledger, outlets = Ledger(conn, "t", None), Outlets(conn)
    survivor, alias = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://yle.fi/a/74-1-alias")
    before = _row(conn, survivor)
    apply(conn, outlets, _row(conn, alias),
          _result(alias, ["Maija Toimittaja"], raw="Teksti: Maija Toimittaja", final_url="https://yle.fi/a/74-1",
                  urls={"Maija Toimittaja": "https://yle.fi/p/maija"}), ledger, {})
    apply(conn, outlets, before,
          _result(survivor, ["Liisa Virtanen", "Maija Toimittaja"], raw="Liisa Virtanen ja Maija Toimittaja",
                  urls={"Liisa Virtanen": "https://yle.fi/p/liisa", "Maija Toimittaja": "https://yle.fi/p/2"}),
          ledger, {})
    assert cli.job_match(conn, settings) == "ok"
    assert {r[0]: (r[1], r[2]) for r in conn.execute(
        "SELECT j.full_name, aa.byline_raw, aa.author_url FROM article_authors aa JOIN journalists j "
        "ON j.id = aa.journalist_id WHERE aa.article_id = ?", (survivor,))} == {
        "Maija Toimittaja": ("Teksti: Maija Toimittaja", "https://yle.fi/p/maija"),
        "Liisa Virtanen": ("Liisa Virtanen ja Maija Toimittaja", "https://yle.fi/p/liisa")}
    assert _row(conn, survivor)["byline_raw"] == "Liisa Virtanen ja Maija Toimittaja"


def test_daily_run_then_match_with_only_the_remote_services_stubbed(conn, settings, monkeypatch):
    """Ingestion end to end, a byline found on a second reading, and a match that needs neither."""
    pages = {}
    calls = []

    class FakeNet:
        def __init__(self, *a): pass
        def fetch_page(self, url):
            calls.append(url)
            return Page(url=url, html=pages[url], method="direct", status=200)

    class FakeLLM:
        def __init__(self, *a): pass
        def json(self, system, user):
            calls.append("llm")
            return {"is_relevant": True, "in_archive": True, "angles": [], "summary_fi": "Tiivistelmä.",
                    "quoted_sources": []}

    monkeypatch.setattr(pipeline, "Net", FakeNet)
    monkeypatch.setattr(pipeline, "LLM", FakeLLM)
    url = "https://yle.fi/a/74-1"
    body = "<article><h1>Sähkön hinta</h1><p>" + "Sähkön hinta nousee taas. " * 12 + "</p></article>"
    pages[url] = f"<html><head><title>Sähkön hinta</title></head><body>{body}</body></html>"
    aid = _new(conn, url)
    assert cli.job_enrich(conn, settings) == "ok"
    assert _row(conn, aid)["author_source"] == "none" and _waiting(conn) == set()
    pages[url] = pages[url].replace("<title>", '<meta name="author" content="Maija Toimittaja"><title>')
    assert cli.job_enrich(conn, settings, retry_no_author=True) == "ok"
    assert _waiting(conn) == {aid}
    before, calls[:] = list(calls), []
    assert len(before) == 4
    assert cli.job_match(conn, settings) == "ok"
    assert calls == [] and _authors(conn, aid) == ["Maija Toimittaja"]
    assert cli.job_enrich(conn, settings) == "ok" and calls == []   # a repeat run skips the article


# -- failures and overlap ----------------------------------------------------------------------------
def test_one_failed_article_is_retried_and_the_others_and_the_grouping_still_run(conn, settings, monkeypatch):
    bad = _ingest(conn, "https://yle.fi/a/74-1", ["Huono Rivi"])
    first = _ingest(conn, "https://yle.fi/a/74-2", ["Maija Toimittaja"])
    copy = _ingest(conn, "https://svenska.yle.fi/a/7-3", ["Maija Toimittaja"])
    real = people.link_authors

    def flaky(c, article_id, outlet_id, published, names, *rest):
        ids = real(c, article_id, outlet_id, published, names, *rest)
        if names == ["Huono Rivi"]:
            raise RuntimeError("disk error")   # after the journalist and the link were written
        return ids

    monkeypatch.setattr(match, "link_authors", flaky)
    assert cli.main(["--settings", str(settings.path), "match"]) == 1
    assert _waiting(conn) == {bad} and _authors(conn, bad) == []
    assert conn.execute("SELECT COUNT(*) FROM journalists WHERE full_name = 'Huono Rivi'").fetchone()[0] == 0
    assert _row(conn, bad)["summary_fi"] == "x" and _row(conn, bad)["in_archive"] == 1   # the news stays
    assert _authors(conn, first) == ["Maija Toimittaja"] and _roots(conn)[copy] == first
    run = conn.execute("SELECT status, counts, errors FROM runs WHERE job = 'match'").fetchone()
    assert run[0] == "failed" and json.loads(run[1])["errors"] == 1 and f"article {bad} match" in run[2]
    assert "nothing succeeded" not in run[2] and "1 of 4 steps failed" in run[2]
    monkeypatch.setattr(match, "link_authors", real)
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, bad) == ["Huono Rivi"]
    assert conn.execute("SELECT COUNT(*) FROM article_authors").fetchone()[0] == 3


def test_grouping_is_recomputed_after_a_crash_before_it(conn, settings, monkeypatch):
    first = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    copy = _ingest(conn, "https://yle.fi/a/74-2", ["Maija Toimittaja"])
    real = match.link_syndication
    monkeypatch.setattr(match, "link_syndication", lambda *a: 1 / 0)
    assert cli.job_match(conn, settings) == "failed"
    assert _waiting(conn) == set() and _roots(conn)[copy] is None
    monkeypatch.setattr(match, "link_syndication", real)
    assert cli.job_match(conn, settings) == "ok"   # no evidence waits any more
    assert _roots(conn) == {first: None, copy: first}


def test_a_run_leaves_what_a_daily_run_stored_after_its_cutoff(conn, settings, monkeypatch):
    first = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    agency = _ingest(conn, "https://yle.fi/a/74-2", agencies=["STT"])
    conn.execute("UPDATE articles SET enriched_at = '2026-11-02T10:00:00Z'")
    late = _ingest(conn, "https://yle.fi/a/74-3", ["Maija Toimittaja"])
    late_agency = _ingest(conn, "https://yle.fi/a/74-4", agencies=["STT"])
    monkeypatch.setattr(match, "now", lambda: "2026-11-02T11:00:00Z")
    assert cli.job_match(conn, settings) == "ok"
    assert _waiting(conn) == {late} and set(_roots(conn).values()) == {None}
    monkeypatch.setattr(match, "now", now)
    assert cli.job_match(conn, settings) == "ok"
    assert _waiting(conn) == set()
    assert _roots(conn) == {first: None, agency: None, late: first, late_agency: agency}


def _alias_then_namesake(conn):
    """Article A waits with the reading of an alias; the same name at another owner's outlet was read later."""
    a = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"], raw="alias")
    b = _ingest(conn, "https://www.hs.fi/talous/art-1.html", ["Maija Toimittaja"], outlet="hs")
    return a, b


def _during_the_first_step(monkeypatch, work):
    """Run work after match has listed its queue and before it takes up the first reading."""
    real, done = match.match_reading, []

    def step(conn, *args):
        if not done:
            done.append(1)
            work()
        return real(conn, *args)

    monkeypatch.setattr(match, "match_reading", step)


@pytest.mark.parametrize("again", ["price story", "redacted", "not a price story"])
def test_a_listed_reading_keeps_its_place_when_its_article_is_read_again(conn, settings, monkeypatch, clock, again):
    a, b = _alias_then_namesake(conn)
    clock[0] = "2026-11-02T11:00:00Z"

    def daily():   # the lock of the step is not taken yet in this test: the daily run commits first
        conn.execute("COMMIT")
        clock[0] = "2026-11-02T11:00:05Z"
        _read(conn, _row(conn, a), ["Maija Toimittaja"], raw="second", relevant=again != "not a price story")
        if again == "redacted":
            people.suppress_name(conn, "Maija Toimittaja", "x")
        conn.execute("BEGIN IMMEDIATE")

    _during_the_first_step(monkeypatch, daily)
    assert cli.job_match(conn, settings) == "ok"
    status = dict(conn.execute("SELECT o.key, j.status FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id"))
    if again == "price story":
        assert status == {"yle": "active", "hs": "possible_move"}
        assert [r.byline_raw for r in evidence.waiting(conn, a)] == ["second"]   # the new reading waits
        assert _roots(conn) == {a: None, b: None}
        clock[0] = "2026-11-09T11:00:00Z"
        assert cli.job_match(conn, settings) == "ok"
        assert _waiting(conn) == set() and _row(conn, a)["byline_raw"] == "second"
        assert conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == 2
    else:
        assert status == ({} if again == "redacted" else {"hs": "active"}) and _authors(conn, a) == []


def test_a_new_reading_never_takes_the_place_of_a_listed_one(conn, settings, monkeypatch, clock):
    """SQLite gives the id of a deleted newest row to the next row, here for the same article."""
    a = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    clock[0] = "2026-11-02T11:00:00Z"

    def daily():
        conn.execute("COMMIT")
        clock[0] = "2026-11-02T11:00:05Z"
        _read(conn, _row(conn, a), relevant=False)
        _read(conn, _row(conn, a), ["Matti Uusi"])
        conn.execute("BEGIN IMMEDIATE")

    _during_the_first_step(monkeypatch, daily)
    assert cli.job_match(conn, settings) == "ok"
    assert _names(conn, a) == [["Matti Uusi"]] and _authors(conn, a) == []
    assert cli.job_match(conn, settings) == "ok"
    assert _waiting(conn) == set() and _authors(conn, a) == ["Matti Uusi"]


@pytest.mark.parametrize("colleague", [[], ["Matti Meikäläinen"]])
def test_a_waiting_article_goes_with_a_merged_journalist(conn, settings, colleague):
    """Before the weekly match an article was linked at once, so a merge moved it."""
    first = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    moved = _ingest(conn, "https://www.hs.fi/talous/art-1.html", ["Maija Toimittaja"], outlet="hs")
    assert cli.job_match(conn, settings) == "ok"
    keep, drop = (r[0] for r in conn.execute("SELECT id FROM journalists ORDER BY id"))
    url = "https://www.hs.fi/toimittaja/1"
    late = _ingest(conn, "https://www.hs.fi/talous/art-2.html", ["Maija Toimittaja", *colleague], outlet="hs",
                   urls={"Maija Toimittaja": url}, raw="late")
    own = _ingest(conn, "https://yle.fi/a/74-2", ["Maija Toimittaja"])
    people.merge(conn, keep, drop)
    assert _names(conn, late) == ([colleague] if colleague else []) and _names(conn, own) == [["Maija Toimittaja"]]
    assert cli.job_match(conn, settings) == "ok"
    assert {r[0] for r in conn.execute("SELECT article_id FROM article_authors WHERE journalist_id = ?", (keep,))} == \
        {first, moved, late, own}
    assert conn.execute("SELECT byline_raw, author_url FROM article_authors WHERE article_id = ? AND journalist_id = ?",
                        (late, keep)).fetchone()[:] == ("late", url)
    assert _row(conn, late)["byline_raw"] == "late" and _authors(conn, late) == sorted(["Maija Toimittaja", *colleague])
    assert conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == 1 + len(colleague)


def test_ingestion_during_the_grouping_waits_for_the_lock_and_for_the_next_run(conn, settings, monkeypatch):
    _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    started = []
    real = match.link_syndication

    def grouping(*args):
        daily = threading.Thread(target=lambda: _ingest(connect(settings.database), "https://yle.fi/a/74-2",
                                                        ["Maija Toimittaja"]))
        daily.start()
        daily.join(0.3)
        started.append((daily, daily.is_alive()))
        return real(*args)

    monkeypatch.setattr(match, "link_syndication", grouping)
    assert cli.job_match(conn, settings) == "ok"
    [(daily, blocked)] = started
    daily.join(10)
    assert blocked and not daily.is_alive()
    assert _waiting(conn) == {2} and _roots(conn) == {1: None, 2: None}
    monkeypatch.setattr(match, "link_syndication", real)
    assert cli.job_match(conn, settings) == "ok"
    assert _roots(conn) == {1: None, 2: 1}


def test_grouping_keeps_groups_flat_when_an_older_article_is_matched_late(conn, settings, monkeypatch):
    five, seven, eight = (_ingest(conn, f"https://yle.fi/a/74-{n}", ["Maija Toimittaja"]) for n in (5, 7, 8))
    real = people.link_authors

    def flaky(c, article_id, *rest):
        if article_id == five:
            raise RuntimeError("locked")
        return real(c, article_id, *rest)

    monkeypatch.setattr(match, "link_authors", flaky)
    assert cli.job_match(conn, settings) == "failed"
    assert _roots(conn) == {five: None, seven: None, eight: seven}   # five still waits: in no group
    monkeypatch.setattr(match, "link_authors", real)
    assert cli.job_match(conn, settings) == "ok"
    assert _roots(conn) == {five: None, seven: five, eight: five}    # not eight -> seven -> five
    jid = conn.execute("SELECT id FROM journalists").fetchone()[0]
    assert conn.execute("SELECT COUNT(DISTINCT COALESCE(a.syndication_of, a.id)) FROM article_authors aa JOIN articles a "
                        "ON a.id = aa.article_id WHERE aa.journalist_id = ?", (jid,)).fetchone()[0] == 1


@pytest.mark.parametrize("bad", ["2027-02-30", "2027-02-30T00:00:00Z", "2027-13-01", "2027-ab-cd",
                                 "0001-01-01", "9999-12-31", "0001-01-01T00:00:00Z", "9999-12-31T23:59:59Z"])
def test_no_stored_date_stops_the_grouping(settings, tmp_path, monkeypatch, bad):
    """Rows of schema 7, when discover._date did not check the calendar, and the two ends of the calendar."""
    old = tmp_path / "old-migrations"
    old.mkdir()
    for file in MIGRATIONS.glob("*.sql"):
        if int(file.name[:3]) < 8:
            (old / file.name).write_text(file.read_text())
    with monkeypatch.context() as m:
        m.setattr("press_db.db.MIGRATIONS", old)
        conn = connect(settings.database)
        sync(conn, settings)
    for n, published in enumerate([bad, "2027-02-28T08:00:00Z", "2027-03-01T08:00:00Z", bad], 1):
        conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, "
                     "discovered_via, status, is_relevant, agency_bylines, enriched_at) VALUES ('electricity_prices', "
                     "?, ?, ?, ?, 'x', 'rss', 'enriched', 1, '[\"STT\"]', '2027-03-01T10:00:00Z')",
                     (f"https://yle.fi/a/{n}", _outlet(conn, "yle"), TITLE, published))
    migrate(conn)
    monkeypatch.setattr(match, "now", lambda: "2027-03-02T10:00:00Z")
    assert cli.main(["--settings", str(settings.path), "match"]) == 0
    copies = {4: 1} if bad[:4] in ("0001", "9999") else {4: None}   # a real date, so the two are one story
    assert _roots(conn) == {1: None, 2: None, 3: 2, **copies}


def test_an_undated_article_was_seen_when_it_was_read(conn, settings, clock):
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"], published=None)
    clock[0] = "2026-11-09T11:00:00Z"
    assert cli.job_match(conn, settings) == "ok"
    assert conn.execute("SELECT first_seen, last_seen FROM journalists").fetchone()[:] == ("2026-11-02T10:00:00Z",) * 2
    assert _row(conn, aid)["published_at"] is None


def _seen(conn):
    return {r[0]: r[1:] for r in conn.execute("SELECT full_name, first_seen, last_seen FROM journalists")}


def test_an_author_was_seen_on_the_page_that_named_them(conn, settings, clock):
    """TST-009: the undated alias names one author, the dated article itself another."""
    survivor, alias = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://yle.fi/a/74-1-alias")
    before = _row(conn, survivor)
    _read(conn, _row(conn, alias), ["Maija Toimittaja"], published=None, final_url="https://yle.fi/a/74-1")
    _read(conn, before, ["Liisa Virtanen"], published="2026-10-30T09:00:00Z")
    assert cli.job_match(conn, settings) == "ok"
    assert _seen(conn) == {"Maija Toimittaja": ("2026-11-02T10:00:00Z",) * 2,
                           "Liisa Virtanen": ("2026-10-30T09:00:00Z",) * 2}


def test_a_later_reading_without_an_author_moves_no_observation_and_empties_the_byline(conn, settings, clock):
    aid = _new(conn, "https://yle.fi/a/74-1")
    before = _row(conn, aid)
    _read(conn, before, ["Maija Toimittaja"], published="2026-11-01T08:00:00Z")
    _read(conn, before, published="2026-10-20T08:00:00Z")
    assert cli.job_match(conn, settings) == "ok"
    assert _seen(conn) == {"Maija Toimittaja": ("2026-11-01T08:00:00Z",) * 2}
    assert (_row(conn, aid)["byline_raw"], _row(conn, aid)["author_source"]) == (None, "none")
    assert conn.execute("SELECT byline_raw FROM article_authors").fetchone()[0] == "Maija Toimittaja"


def _statuses(conn):
    return dict(conn.execute("SELECT o.key, j.status FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id"
                             ).fetchall())


@pytest.mark.parametrize("read_again", [False, True])
def test_the_first_reading_of_a_name_decides_which_namesake_is_active(conn, settings, clock, read_again):
    """Not the article id, which is the order of discovery, nor the time of the article's last reading
    (TST-008: an alias names the author first, and the article itself is read again after the other outlet)."""
    yle, hs = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://hs.fi/a/2", "hs")
    hs_before = _row(conn, hs)
    if read_again:
        alias = _new(conn, "https://hs.fi/a/2-alias", "hs")
        _read(conn, _row(conn, alias), ["Maija Toimittaja"], final_url="https://hs.fi/a/2")
        clock[0] = "2026-11-02T10:00:01Z"
    else:   # all in one second, as parallel fetches end
        _read(conn, hs_before, ["Maija Toimittaja"])
    _read(conn, _row(conn, yle), ["Maija Toimittaja"])
    if read_again:
        clock[0] = "2026-11-02T10:00:02Z"
        _read(conn, hs_before, ["Maija Toimittaja"])
    assert cli.job_match(conn, settings) == "ok"
    assert _statuses(conn) == {"hs": "active", "yle": "possible_move"}
    assert [r[1] for r in outreach._candidates(conn, settings, "pitch", date(2026, 11, 2))] == [_outlet(conn, "hs")]


def test_a_failed_reading_keeps_the_later_readings_of_its_article_behind_it(conn, settings, monkeypatch):
    aid = _new(conn, "https://yle.fi/a/74-1")
    before = _row(conn, aid)
    _read(conn, before, ["Maija Toimittaja"], raw="Maija Toimittaja, ensin")
    _read(conn, before, ["Maija Toimittaja"], raw="Maija Toimittaja, sitten")
    other = _ingest(conn, "https://yle.fi/a/74-2", ["Liisa Virtanen"])
    real = people.link_authors

    def flaky(c, article_id, *rest):
        if article_id == aid and rest[-1].endswith("ensin"):
            raise RuntimeError("disk error")
        return real(c, article_id, *rest)

    monkeypatch.setattr(match, "link_authors", flaky)
    assert cli.job_match(conn, settings) == "failed"
    assert _names(conn, aid) == [["Maija Toimittaja"]] * 2 and _waiting(conn) == {aid}
    assert _authors(conn, other) == ["Liisa Virtanen"]
    monkeypatch.setattr(match, "link_authors", real)
    assert cli.job_match(conn, settings) == "ok"
    assert conn.execute("SELECT byline_raw FROM article_authors WHERE article_id = ?", (aid,)).fetchall()[0][0] \
        == "Maija Toimittaja, ensin"
    assert _row(conn, aid)["byline_raw"] == "Maija Toimittaja, sitten"


def _people_state(conn):
    """Everything that linking writes; ids are in creation order, so they are compared too."""
    return {name: [tuple(r) for r in conn.execute(query)] for name, query in {
        "journalists": "SELECT id, full_name, primary_outlet_id, status, first_seen, last_seen FROM journalists ORDER BY id",
        "reviews": "SELECT journalist_id, other_journalist_id, reason FROM journalist_reviews ORDER BY 1, 2",
        "links": "SELECT article_id, journalist_id, byline_raw, author_url FROM article_authors ORDER BY 1, 2",
        "articles": "SELECT id, outlet_id, byline_raw FROM articles ORDER BY id"}.items()}


@pytest.mark.parametrize("seed", range(40))
def test_the_weekly_match_links_exactly_what_immediate_linking_did(conn, settings, tmp_path, clock, seed):
    """The same random readings through the rule before VOL-125 (each reading linked as it was stored) and
    through ingestion and `match`, which also runs between some readings and at the end."""
    rng = random.Random(seed)
    old = connect(tmp_path / "old.db")
    sync(old, settings)
    articles = [("yle", "yle.fi"), ("hs", "hs.fi"), ("is", "is.fi"), ("kaleva", "kaleva.fi"), ("yle", "yle.fi")]
    rows = []
    for n, (outlet, domain) in enumerate(articles):
        for db in (old, conn):
            aid = _new(db, f"https://{domain}/a/{n}", outlet)
        rows.append(_row(conn, aid))
    for step in range(14):
        row = rng.choice(rows)
        names = rng.sample(["Maija Toimittaja", "Liisa Virtanen", "Matti Meikäläinen"], rng.choice([0, 1, 1, 2]))
        outcome = _result(
            row["id"], names, agencies=rng.choice([[], ["STT"]]), raw=rng.choice([None, f"Teksti {step}"]),
            urls={name: f"https://example.fi/p/{rng.randrange(3)}" for name in names if rng.random() < 0.6},
            published=rng.choice([None, "2026-10-30T09:00:00Z", "2026-11-01T08:00:00Z", "2026-11-04T08:00:00Z"]))
        people.link_authors(old, row["id"], row["outlet_id"], outcome.published_at, outcome.ext.people,
                            outcome.ext.author_urls, outcome.ext.byline_raw)
        old.execute("UPDATE articles SET byline_raw = ? WHERE id = ?", (outcome.ext.byline_raw, row["id"]))
        apply(conn, Outlets(conn), row, outcome, Ledger(conn, "t", None), {})
        if rng.random() < 0.15:
            assert cli.job_match(conn, settings) == "ok"
            assert _people_state(conn) == _people_state(old)
        if rng.random() < 0.5:
            clock[0] = f"2026-11-02T10:00:{step + 1:02}Z"
    assert cli.job_match(conn, settings) == "ok"
    assert _people_state(conn) == _people_state(old) and _waiting(conn) == set()


def test_grouping_leaves_out_archive_only_articles_and_keeps_existing_links(conn, settings):
    first = _ingest(conn, "https://yle.fi/a/74-1", agencies=["STT"])
    broad = _ingest(conn, "https://yle.fi/a/74-2", agencies=["STT"], relevant=False, in_archive=True)
    unrelated = _ingest(conn, "https://yle.fi/a/74-3", agencies=["STT"], relevant=False)
    linked = _ingest(conn, "https://yle.fi/a/74-4", agencies=["STT"], relevant=False, in_archive=True)
    conn.execute("UPDATE articles SET syndication_of = ? WHERE id = ?", (first, linked))
    assert cli.job_match(conn, settings) == "ok"
    assert _roots(conn) == {first: None, broad: None, unrelated: first, linked: first}


# -- suppression and deletion --------------------------------------------------------------------------
MIXED = {"raw": "Teksti: LIISA  VIRTANEN liisa.virtanen@yle.fi, Matti Meikäläinen",
         "urls": {"Liisa Virtanen": "https://yle.fi/p/liisa", "Matti Meikäläinen": "https://yle.fi/p/liisa-virtanen"}}


@pytest.mark.parametrize("when", ["before", "waiting", "restored"])
def test_a_suppressed_name_leaves_no_trace_in_a_mixed_byline(conn, settings, when):
    suppress = ["--settings", str(settings.path), "suppress", "--name", "Liisa Virtanen", "--reason", "x"]
    if when == "before":
        assert cli.main(suppress) == 0
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen", "Matti Meikäläinen"], **MIXED)
    if when == "waiting":
        assert cli.main(suppress) == 0
    elif when == "restored":   # a suppression written without the redaction: the match checks again
        conn.execute("INSERT INTO suppressed_names VALUES (?, 'x', 'x')", (people.name_hash("Liisa Virtanen"),))
    if when != "restored":
        assert "liisa" not in _private(conn).lower()
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, aid) == ["Matti Meikäläinen"]
    assert "liisa" not in _private(conn).lower()
    assert _row(conn, aid)["byline_raw"] is None
    assert conn.execute("SELECT byline_raw, author_url FROM article_authors").fetchone()[:] == (None, None)
    assert _row(conn, aid)["anonymised"] == 0


@pytest.mark.parametrize("known", [True, False])
@pytest.mark.parametrize("raw, name", [
    ("Teksti: Matti Meikäläinen Kuvat: Liisa Virtanen", "liisa virtanen"),
    ("Teksti: Matti Meikäläinen Kuvat: ©Liisa Virtanen", "Liisa Virtanen"),
    ("Matti Meikäläinen, kuva:Liisa Virtanen/Lehtikuva", "Liisa Virtanen"),
    ("Matti Meikäläinen (kuvat _LIISA\xa0 VIRTANEN_)", "Liisa Virtanen"),
    ("Matti Meikäläinen, liisa.virtanen@yle.fi", "Liisa Virtanen"),
    ("Matti Meikäläinen, anna-liisa.virtanen@yle.fi", "Anna-Liisa Virtanen"),
    ("Matti Meikäläinen (liisa.mäki-aho@yle.fi)", "Liisa Mäki-Aho"),
    ("Matti Meikäläinen Kuvat: Liisa (lv@yle.fi) Virtanen,x@yle.fi", "Liisa Virtanen"),
    ("Matti Meikäläinen Kuvat: J.-P. Mäki-Aho.", "J.-P. Mäki-Aho"),
    ("Matti Meikäläinen Kuvat: Liisa V.", "Liisa V."),
    ("Matti Meikäläinen Kuvat: Liisa Virtanen'", "Liisa Virtanen'"),
    ("Matti Meikäläinen Kuvat: Salme\u0301 Ma\u0308kela\u0308", "Salmé Mäkelä"),
    ("Matti Meikäläinen Kuvat: Anna-Liisa von der Mäki-Aho-O’Brien", "Anna-Liisa von der Mäki-Aho-O’Brien")])
def test_a_name_that_only_the_raw_byline_has_takes_it_away(raw, name, known):
    """A photographer is not parsed as an author, but the raw string names them."""
    matti = {"name": "Matti Meikäläinen", "url": "https://yle.fi/p/matti"}
    found = evidence.Reading("x", [matti], raw)
    assert found.without({people.name_hash(name)}, name if known else None) == \
        evidence.Reading("x", [{"name": "Matti Meikäläinen", "url": None}], None)
    assert found.without({people.name_hash("Liisa Virta")}, "Liisa Virta" if known else None) is found


@pytest.mark.parametrize("authors, raw", [
    ([], "STT Kuvat: anna-liisa.virtanen@yle.fi"),
    (["Matti Meikäläinen"], "Matti Meikäläinen, anna-liisa.virtanen@yle.fi")])
def test_a_hyphenated_name_in_an_address_is_known_by_its_hash(conn, settings, authors, raw):
    """CODE-019: at ingestion and at the match only the hash of a suppressed name is there."""
    people.suppress_name(conn, "Anna-Liisa Virtanen", "x")
    aid = _ingest(conn, "https://yle.fi/a/74-1", authors, raw=raw, urls=dict.fromkeys(authors, "https://yle.fi/p/1"))
    assert "virtanen" not in _private(conn).lower()
    assert cli.job_match(conn, settings) == "ok"
    assert _row(conn, aid)["byline_raw"] is None and _authors(conn, aid) == authors
    assert [r[:] for r in conn.execute("SELECT byline_raw, author_url FROM article_authors")] == [(None, None)] * len(authors)


def test_an_address_of_someone_else_keeps_the_reading():
    """The address spells Anna-Liisa Virtanen. Other names with the same parts are not in it."""
    found = evidence.Reading("x", [{"name": "Matti Meikäläinen", "url": "u"}], "Matti Meikäläinen, anna-liisa.virtanen@yle.fi")
    for name in ("Anna Virtanen", "Anna-Liisa Virta", "Liisa-Virtanen"):
        assert found.without({people.name_hash(name)}) is found


INVERTED = "Virtanen, Anna / Maija Toimittaja"


@pytest.mark.parametrize("known", [True, False])
@pytest.mark.parametrize("raw", [INVERTED, "Maija Toimittaja ja Virtanen, Anna", "Teksti: VIRTANEN,  Anna; Maija Toimittaja",
                                 "Maija Toimittaja Kuvat: Virtanen, Anna"])
def test_a_surname_first_entry_names_the_person(raw, known):
    maija = {"name": "Maija Toimittaja", "url": "u"}
    found = evidence.Reading("x", [maija], raw)
    assert found.without({people.name_hash("Anna Virtanen")}, "Anna Virtanen" if known else None) == \
        evidence.Reading("x", [{**maija, "url": None}], None)


@pytest.mark.parametrize("raw", ["Matti Virtanen, Anna Korhonen", "Virtanen, Anna-Liisa / Maija Toimittaja", "Virtanen / Anna",
                                 "Virtanen, Maija, Anna", "Anna Korhonen / Virtanen, Maija"])
def test_a_comma_between_other_names_is_no_surname_first_entry(raw):
    found = evidence.Reading("x", [{"name": "Maija Toimittaja", "url": "u"}], raw)
    for name in (None, "Anna Virtanen"):
        assert found.without({people.name_hash("Anna Virtanen")}, name) is found


@pytest.mark.parametrize("when", ["before", "waiting", "deleted", "restored"])
def test_a_surname_first_name_is_removed_and_the_colleague_stays(conn, settings, when):
    """CodeRabbit 5115504075: the parser finds only Maija in this byline."""
    _ingest(conn, "https://yle.fi/a/73-1", ["Anna Virtanen"])
    assert cli.job_match(conn, settings) == "ok"
    if when == "before":
        _suppress(conn, "Anna Virtanen")
    page = extract(f"<html><head><meta name='author' content='{INVERTED}'></head><body></body></html>", "https://yle.fi/", [])
    assert (page.people, page.byline_raw) == (["Maija Toimittaja"], INVERTED)
    aid = _ingest(conn, "https://yle.fi/a/74-1", page.people, raw=page.byline_raw, urls={"Maija Toimittaja": "https://yle.fi/p/1"})
    if when == "waiting":
        _suppress(conn, "Anna Virtanen")
    elif when == "deleted":
        _delete(conn, "Anna Virtanen")
    elif when == "restored":   # only the match can still see the name
        conn.execute("INSERT INTO suppressed_names VALUES (?, 'x', 'x')", (people.name_hash("Anna Virtanen"),))
    if when != "restored":
        assert [(r.names, r.urls, r.byline_raw) for r in evidence.waiting(conn, aid)] == \
            [(["Maija Toimittaja"], {"Maija Toimittaja": None}, None)]
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, aid) == ["Maija Toimittaja"] and _row(conn, aid)["byline_raw"] is None
    assert conn.execute("SELECT byline_raw, author_url FROM article_authors WHERE article_id = ?",
                        (aid,)).fetchone()[:] == (None, None)


@pytest.mark.parametrize("when", ["before", "waiting"])
def test_a_byline_of_suppressed_people_only_does_not_wait(conn, settings, when):
    if when == "before":
        people.suppress_name(conn, "Liisa Virtanen", "x")
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen"], raw="Liisa Virtanen, STT", agencies=["STT"])
    if when == "waiting":
        people.suppress_name(conn, "Liisa Virtanen", "x")
    assert _waiting(conn) == set() and _row(conn, aid)["byline_raw"] is None
    rates, = report.authors(conn)
    assert (rates["with_person"], rates["agency_only"]) == (0, 1)


def _suppress(conn, name):
    people.suppress_name(conn, name, "x")


def _delete(conn, name):
    """Delete the journalist, whom an article linked before the evidence was stored made."""
    people.delete(conn, conn.execute("SELECT id FROM journalists WHERE full_name = ?", (name,)).fetchone()[0], "x")


@pytest.mark.parametrize("when", ["before", "waiting", "deleted"])
def test_a_reading_that_loses_a_person_loses_every_author_link(conn, settings, when):
    """CODE-012 and CODE-013: a second link on the same page, and a name that the URL encodes."""
    linked = _ingest(conn, "https://yle.fi/a/73-1", ["Liisa Mäkelä", "Matti Meikäläinen"],
                     urls={"Matti Meikäläinen": "https://yle.fi/p/matti"})
    assert cli.job_match(conn, settings) == "ok"
    if when == "before":
        _suppress(conn, "Liisa Mäkelä")
    page = extract("<html><body><a rel='author' href='/p/456'>Liisa Mäkelä</a>"
                   "<a rel='author' href='/p/123'>Liisa Mäkelä, Matti Meikäläinen</a></body></html>", "https://yle.fi/", [])
    assert page.author_urls["Matti Meikäläinen"] == "https://yle.fi/p/123"
    shared = _ingest(conn, "https://yle.fi/a/74-1", page.people, urls=page.author_urls, raw=page.byline_raw)
    encoded = _ingest(conn, "https://yle.fi/a/74-2", ["Liisa Mäkelä", "Matti Meikäläinen"],
                      urls={"Matti Meikäläinen": "https://yle.fi/p/matti-ja-liisa-m%C3%A4kel%C3%A4"})
    other = _ingest(conn, "https://yle.fi/a/74-3", ["Matti Meikäläinen"], urls={"Matti Meikäläinen": "https://yle.fi/p/matti"})
    if when != "before":
        (_suppress if when == "waiting" else _delete)(conn, "Liisa Mäkelä")
    assert cli.job_match(conn, settings) == "ok"
    links = dict(conn.execute("SELECT aa.article_id, aa.author_url FROM article_authors aa JOIN journalists j "
                              "ON j.id = aa.journalist_id WHERE j.full_name = 'Matti Meikäläinen'").fetchall())
    # The co-author stays on every article; other readings and the link made earlier keep their URL.
    assert links == {linked: "https://yle.fi/p/matti", shared: None, encoded: None, other: "https://yle.fi/p/matti"}


def test_removing_one_person_hides_no_other_name_from_a_later_removal(conn, settings):
    """CODE-013: the raw byline that named the photographer goes with Maija, and so must the link."""
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Aho", "Matti Meikäläinen"],
                  raw="Maija Aho, Matti Meikäläinen Kuvat: Liisa Virtanen",
                  urls={"Matti Meikäläinen": "https://yle.fi/p/liisa-virtanen"})
    _suppress(conn, "Maija Aho")
    _suppress(conn, "Liisa Virtanen")
    assert "liisa" not in _private(conn).lower()
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, aid) == ["Matti Meikäläinen"] and "liisa" not in _private(conn).lower()


@pytest.mark.parametrize("waits", [False, True])
@pytest.mark.parametrize("raw, left", [("STT Kuvat: Liisa Virtanen", None), ("STT Kuvat: Aino Kuvaaja", "STT Kuvat: Aino Kuvaaja")])
def test_a_suppressed_name_is_not_stored_from_a_byline_without_authors(conn, settings, waits, raw, left):
    _suppress(conn, "Liisa Virtanen")
    aid = _new(conn, "https://yle.fi/a/74-1")
    before = _row(conn, aid)
    if waits:
        _read(conn, before, ["Matti Meikäläinen"])
    _read(conn, before, agencies=["STT"], raw=raw)
    assert "Liisa" not in _private(conn)
    assert cli.job_match(conn, settings) == "ok"
    assert _row(conn, aid)["byline_raw"] == left and "Liisa" not in _private(conn)


@pytest.mark.parametrize("remove", [_suppress, _delete])
def test_a_shared_author_page_goes_with_its_removed_owner(conn, settings, remove):
    """The first page names Liisa without a link, the second has both names inside one link."""
    _ingest(conn, "https://yle.fi/a/73-1", ["Liisa Virtanen"])
    assert cli.job_match(conn, settings) == "ok"
    aid = _new(conn, "https://yle.fi/a/74-1")
    before = _row(conn, aid)
    _read(conn, before, ["Liisa Virtanen"])
    page = extract("<html><body><a rel='author' href='/p/123'>Liisa Virtanen, Matti Meikäläinen</a></body></html>",
                   "https://yle.fi/a/74-1", [])
    assert page.author_urls == dict.fromkeys(["Liisa Virtanen", "Matti Meikäläinen"], "https://yle.fi/p/123")
    _read(conn, before, page.people, urls=page.author_urls, raw=page.byline_raw)
    remove(conn, "Liisa Virtanen")
    for _ in range(2):
        stored = json.dumps([[tuple(r) for r in conn.execute(q)] for q in (
            "SELECT * FROM pending_bylines", "SELECT * FROM article_authors WHERE article_id = 2",
            "SELECT byline_raw FROM articles WHERE id = 2")], ensure_ascii=False)
        assert "Liisa" not in stored and "/p/123" not in stored
        assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, aid) == ["Matti Meikäläinen"]


@pytest.mark.parametrize("when", ["before", "waiting"])
def test_a_name_inside_another_name_is_not_that_name(conn, settings, when):
    if when == "before":
        people.suppress_name(conn, "Anna Aho", "x")
    alone = _ingest(conn, "https://yle.fi/a/74-1", ["Hanna Ahonen"], urls={"Hanna Ahonen": "https://yle.fi/p/hanna-ahonen"})
    both = _ingest(conn, "https://yle.fi/a/74-2", ["Anna Aho", "Hanna Ahonen"],
                   urls={"Hanna Ahonen": "https://yle.fi/p/hanna-ahonen"})
    if when == "waiting":
        people.suppress_name(conn, "Anna Aho", "x")
    assert cli.job_match(conn, settings) == "ok"
    assert [tuple(r) for r in conn.execute("SELECT article_id, byline_raw, author_url FROM article_authors")] == [
        (alone, "Hanna Ahonen", "https://yle.fi/p/hanna-ahonen"), (both, None, None)]
    assert _authors(conn, both) == ["Hanna Ahonen"] and _row(conn, alone)["byline_raw"] == "Hanna Ahonen"


@pytest.mark.parametrize("newest, left", [("STT", "STT"), ("STT Kuvat: Liisa Virtanen", None)])
def test_the_newest_byline_stays_when_no_reading_names_anyone_any_more(conn, newest, left):
    aid = _new(conn, "https://yle.fi/a/74-1")
    before = _row(conn, aid)
    _read(conn, before, ["Liisa Virtanen"])
    _read(conn, before, agencies=["STT"], raw=newest)
    assert _names(conn, aid) == [["Liisa Virtanen"], []] and _row(conn, aid)["byline_raw"] is None
    people.suppress_name(conn, "Liisa Virtanen", "x")
    assert _waiting(conn) == set() and _row(conn, aid)["byline_raw"] == left


def test_an_alias_page_is_redacted_in_every_part(conn, settings):
    ledger, outlets = Ledger(conn, "t", None), Outlets(conn)
    survivor, alias = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://yle.fi/a/74-1-alias")
    before = _row(conn, survivor)
    apply(conn, outlets, _row(conn, alias), _result(alias, ["Liisa Virtanen", "Matti Meikäläinen"],
                                                    final_url="https://yle.fi/a/74-1", **MIXED), ledger, {})
    apply(conn, outlets, before, _result(survivor, ["Maija Toimittaja"],
                                         raw="Maija Toimittaja Kuvat: Liisa Virtanen"), ledger, {})
    people.suppress_name(conn, "Liisa Virtanen", "x")
    assert "liisa" not in _private(conn).lower()
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, survivor) == ["Maija Toimittaja", "Matti Meikäläinen"]
    assert "liisa" not in _private(conn).lower()


NAME_SEPARATORS, NAME_EDGE = ",;&+/|", "-–—:·|"
# Each character that bylines.parse takes off the end of a name, or between two names, beside the name.
JOINED = [f"Liisa Virtanen{edge}, Matti Meikäläinen" for edge in NAME_EDGE] \
    + [f"{edge}Liisa Virtanen, Matti Meikäläinen" for edge in NAME_EDGE] \
    + [f"Matti Meikäläinen {sep}{edge} Liisa Virtanen {edge}" for sep in NAME_SEPARATORS for edge in NAME_EDGE] \
    + [f"Liisa Virtanen{sep}Matti Meikäläinen" for sep in NAME_SEPARATORS] \
    + ["Liisa Virtanen - Matti Meikäläinen", "·Liisa Virtanen· ja ·Matti Meikäläinen·", "Liisa Virtanen HS·, Matti Meikäläinen",
       "Teksti: Liisa\xa0 Virtanen·: | Matti Meikäläinen", "Liisa liisa@yle.fi Virtanen, Matti Meikäläinen",
       "Liisa Virtanen,liisa+uutiset@yle.fi, Matti Meikäläinen",
       "Liisa (lvirtanen@yle.fi) Virtanen, Matti Meikäläinen", "Matti Meikäläinen Kuvat: ©Liisa Virtanen"]


@pytest.fixture
def newsroom(conn, settings, monkeypatch):
    """read(url, byline) runs the real `enrich` on a page with this byline."""
    pages = {}

    class FakeNet:
        def __init__(self, *a): pass
        def fetch_page(self, url): return Page(url=url, html=pages[url], method="direct", status=200)

    class FakeLLM:
        def __init__(self, *a): pass
        def json(self, system, user):
            return {"is_relevant": True, "in_archive": True, "angles": [], "summary_fi": "x", "quoted_sources": []}

    monkeypatch.setattr(pipeline, "Net", FakeNet)
    monkeypatch.setattr(pipeline, "LLM", FakeLLM)

    def read(url, byline, element=False):
        links = f'<a rel="author" href="/p/liisa-virtanen">{byline}</a>' if element else ""
        meta = "" if element else f'<meta name="author" content="{byline}">'
        pages[url] = (f"<html><head><title>{TITLE}</title>{meta}</head><body>{links}<article><p>"
                      + "Sähkön hinta nousee taas. " * 12 + "</p></article></body></html>")
        aid = _new(conn, url)
        assert cli.main(["--settings", str(settings.path), "enrich"]) == 0
        assert _row(conn, aid)["status"] == "enriched"
        return aid
    return read


@pytest.mark.parametrize("when", ["before", "waiting", "deleted"])
def test_no_edge_of_a_parsed_name_hides_it_from_suppression_or_deletion(conn, settings, newsroom, when):
    command = ["--settings", str(settings.path)]
    suppress = [*command, "suppress", "--name", "Liisa Virtanen", "--reason", "x"]
    if when == "before":
        assert cli.main(suppress) == 0
    if when == "deleted":
        newsroom("https://yle.fi/a/74-1", "Liisa Virtanen")
        assert cli.main([*command, "match"]) == 0
    articles = {newsroom(f"https://yle.fi/a/75-{n}", byline): byline for n, byline in enumerate(JOINED)}
    linked = newsroom("https://yle.fi/a/76-1", "Liisa Virtanen·, Matti Meikäläinen", element=True)
    if when != "before":   # the parser found both, so the cases below prove something
        for aid in [*articles, linked]:
            expected = ["Matti Meikäläinen"] if "©" in articles.get(aid, "") else ["Liisa Virtanen", "Matti Meikäläinen"]
            assert [sorted(names) for names in _names(conn, aid)] == [expected], articles.get(aid)
    if when == "waiting":
        assert cli.main(suppress) == 0
    elif when == "deleted":
        jid = conn.execute("SELECT id FROM journalists").fetchone()[0]
        people.delete(conn, jid, "pyyntö")
    for _ in range(2):
        for query in ("SELECT article_id, people || COALESCE(byline_raw, '') FROM pending_bylines",
                      "SELECT id, COALESCE(byline_raw, '') FROM articles",
                      "SELECT article_id, COALESCE(byline_raw, '') || COALESCE(author_url, '') FROM article_authors"):
            for aid, stored in conn.execute(query):
                assert "liisa" not in stored.lower() and "virtanen" not in stored.lower(), articles.get(aid)
        assert cli.main([*command, "match"]) == 0
    for aid in [*articles, linked]:
        assert _authors(conn, aid) == ["Matti Meikäläinen"], articles.get(aid)
        assert _row(conn, aid)["byline_raw"] is None, articles.get(aid)
        # Anonymised when the person was an author, not when only the raw byline named them.
        assert _row(conn, aid)["anonymised"] == (when == "deleted" and "©" not in articles.get(aid, ""))


def test_deletion_between_the_runs_redacts_the_waiting_articles(conn, settings):
    _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen"])
    assert cli.job_match(conn, settings) == "ok"
    jid = conn.execute("SELECT id FROM journalists").fetchone()[0]
    mixed = _ingest(conn, "https://yle.fi/a/74-2", ["Liisa Virtanen", "Matti Meikäläinen"], **MIXED)
    elsewhere = _ingest(conn, "https://hs.fi/a/3", ["Liisa Virtanen"], outlet="hs")
    assert people.delete(conn, jid, "pyyntö")["articles_anonymised"] == 2
    assert "liisa" not in _private(conn).lower()
    # Anonymised like the linked one; a namesake's outlet only loses the (now blocked) name.
    assert _row(conn, mixed)["anonymised"] == 1 and _row(conn, elsewhere)["anonymised"] == 0
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, mixed) == ["Matti Meikäläinen"] and _authors(conn, elsewhere) == []


def test_deletion_without_suppression_removes_only_that_journalists_evidence(conn, settings):
    _ingest(conn, "https://kaleva.fi/a/1", ["Sähkön Hinta"], outlet="kaleva")
    assert cli.job_match(conn, settings) == "ok"
    jid = conn.execute("SELECT id FROM journalists").fetchone()[0]
    group = _ingest(conn, "https://ilkkapohjalainen.fi/a/2", ["Sähkön Hinta"], outlet="ilkkapohjalainen")
    other = _ingest(conn, "https://hs.fi/a/3", ["Sähkön Hinta"], outlet="hs")
    people.delete(conn, jid, "virheellinen nimi", suppress=False)
    assert _waiting(conn) == {other} and _names(conn, other) == [["Sähkön Hinta"]]
    assert _row(conn, group)["byline_raw"] is None and _row(conn, group)["anonymised"] == 1
    assert cli.job_match(conn, settings) == "ok"
    assert [r[0] for r in conn.execute("SELECT primary_outlet_id FROM journalists")] == [_outlet(conn, "hs")]


def test_deletion_without_suppression_also_cleans_a_newer_reading_of_a_linked_article(conn, settings):
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen"])
    assert cli.job_match(conn, settings) == "ok"
    _read(conn, _row(conn, aid), ["Matti Meikäläinen"], raw="Matti Meikäläinen Kuvat: Liisa Virtanen")
    people.delete(conn, 1, "x", suppress=False)
    assert cli.job_match(conn, settings) == "ok"
    assert _authors(conn, aid) == ["Matti Meikäläinen"] and "Liisa" not in _private(conn)


def test_a_name_suppressed_while_an_enrich_run_is_in_flight_never_waits(conn, settings):
    """The check runs under the write lock: a suppression that holds it first is waited for."""
    other = connect(settings.database)
    other.execute("BEGIN IMMEDIATE")
    other.execute("INSERT INTO suppressed_names VALUES (?, 'x', 'x')", (people.name_hash("Liisa Virtanen"),))
    enrich = threading.Thread(target=lambda: _ingest(connect(settings.database), "https://yle.fi/a/74-1",
                                                     ["Liisa Virtanen", "Matti Meikäläinen"]))
    enrich.start()
    enrich.join(0.3)
    assert enrich.is_alive()
    other.execute("COMMIT")
    enrich.join(10)
    assert not enrich.is_alive()
    assert _names(conn, 1) == [["Matti Meikäläinen"]] and "Liisa" not in _private(conn)


# -- outlets, reclassify, reports -----------------------------------------------------------------------
def test_waiting_evidence_links_at_the_outlet_a_fold_moved_it_to(conn, settings):
    aid = _ingest(conn, "https://example-news.fi/a/1", ["Maija Toimittaja"])
    assert conn.execute("SELECT o.key FROM articles a JOIN outlets o ON o.id = a.outlet_id").fetchone()[0] == "example-news.fi"
    settings.outlets.append({"key": "examplenews", "name": "Example News", "domains": ["example-news.fi"]})
    sync(conn, settings)
    assert _waiting(conn) == {aid}
    assert cli.job_match(conn, settings) == "ok"
    assert conn.execute("SELECT o.key FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id").fetchone()[0] == "examplenews"


def test_evidence_of_an_article_that_lost_eligibility_is_purged(conn, settings):
    guest = _ingest(conn, "https://yle.fi/mielipide/74-1", ["Vieras Kirjoittaja"])   # before a content_types edit
    kept = _ingest(conn, "https://yle.fi/a/74-2", ["Maija Toimittaja"])
    pipeline.reclassify(conn, settings)
    assert _row(conn, guest)["content_type"] == "reader" and _waiting(conn) == {kept}
    conn.execute("UPDATE articles SET is_relevant = 0 WHERE id = ?", (kept,))   # the match checks again
    assert cli.job_match(conn, settings) == "ok"
    assert _waiting(conn) == set() and conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == 0


def test_reports_count_a_waiting_author_as_an_author(conn, settings, tmp_path):
    _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"], agencies=["STT"])
    _ingest(conn, "https://yle.fi/a/74-2", agencies=["STT"])
    rates = lambda: {k: report.authors(conn)[0][k] for k in ("with_person", "with_byline", "agency_only", "person_rate")}

    def sample():
        report.spot_check_sample(conn, str(tmp_path / "s.csv"), seed=1)
        text = (tmp_path / "s.csv").read_text()
        return text, sorted(row["authors"] for row in csv.DictReader(text.splitlines()))

    before = rates()
    assert before == {"with_person": 1, "with_byline": 2, "agency_only": 1, "person_rate": 0.5}
    text, names = sample()
    assert names == ["", "(waits for match)"] and "Maija" not in text   # the name is private until the match
    assert cli.job_match(conn, settings) == "ok"
    assert rates() == before and sample()[1] == ["", "Maija Toimittaja"]
