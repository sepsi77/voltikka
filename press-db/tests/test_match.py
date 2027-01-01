"""VOL-125 U1: byline evidence waits with the article, and `press-db match` links it weekly."""

import csv
import json
import sqlite3
import threading

import pytest

from press_db import cli, evidence, match, people, pipeline, report
from press_db.bylines import NAME_EDGE, NAME_SEPARATORS
from press_db.db import MIGRATIONS, connect, migrate, now
from press_db.extract import Extracted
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


def _ingest(conn, url, names=(), outlet="yle", sections=None, **result):
    aid = _new(conn, url, outlet)
    apply(conn, Outlets(conn), _row(conn, aid), _result(aid, names, **result), Ledger(conn, "t", None), sections or {})
    return aid


def _waiting(conn):
    return {r[0] for r in conn.execute("SELECT article_id FROM pending_bylines")}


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
    monkeypatch.setattr(evidence, "store", lambda *a: 1 / 0)
    with pytest.raises(ZeroDivisionError):
        apply(conn, Outlets(conn), _row(conn, aid), _result(aid, ["Maija Toimittaja"]), Ledger(conn, "t", None), {})
    conn.execute("ROLLBACK")   # as fetch_and_enrich does
    assert _row(conn, aid)["status"] == "new"


def test_re_enrichment_replaces_or_drops_the_waiting_evidence(conn, settings):
    ledger, outlets = Ledger(conn, "t", None), Outlets(conn)
    # An alias URL's result, then the article's own result in the same run: both bylines get linked.
    survivor, alias = _new(conn, "https://yle.fi/a/74-1"), _new(conn, "https://yle.fi/a/74-1-alias")
    before = _row(conn, survivor)
    apply(conn, outlets, _row(conn, alias), _result(alias, ["Maija Toimittaja"], final_url="https://yle.fi/a/74-1"),
          ledger, {})
    assert _waiting(conn) == {survivor}
    apply(conn, outlets, before, _result(survivor), ledger, {})
    assert evidence.load(conn, survivor).names == ["Maija Toimittaja"]   # the second page gave no byline
    apply(conn, outlets, before, _result(survivor, ["Liisa Virtanen"]), ledger, {})
    assert evidence.load(conn, survivor).names == ["Maija Toimittaja", "Liisa Virtanen"]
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


@pytest.mark.parametrize("bad", ["2027-02-30", "2027-02-30T00:00:00Z", "2027-13-01", "2027-ab-cd"])
def test_an_impossible_stored_date_does_not_stop_the_grouping(settings, tmp_path, monkeypatch, bad):
    """A row of schema 7, when discover._date did not check the calendar."""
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
    assert _roots(conn) == {1: None, 2: None, 3: 2, 4: None}


def test_an_undated_article_was_seen_when_it_was_read(conn, settings):
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"], published=None)
    conn.execute("UPDATE articles SET enriched_at = '2026-11-02T10:00:00Z'")
    assert cli.job_match(conn, settings) == "ok"
    assert conn.execute("SELECT first_seen, last_seen FROM journalists").fetchone()[:] == ("2026-11-02T10:00:00Z",) * 2
    assert _row(conn, aid)["published_at"] is None


def test_the_first_article_read_decides_which_namesake_is_active(conn, settings):
    """Discovery (the article id) and reading were in opposite order, for example after a failed fetch."""
    found_first = _ingest(conn, "https://yle.fi/a/74-1", ["Maija Toimittaja"])
    read_first = _ingest(conn, "https://hs.fi/a/2", ["Maija Toimittaja"], outlet="hs")
    for aid, at in ((found_first, "2026-11-03T10:00:00Z"), (read_first, "2026-11-02T10:00:00Z")):
        conn.execute("UPDATE articles SET enriched_at = ? WHERE id = ?", (at, aid))
    assert cli.job_match(conn, settings) == "ok"
    assert dict(conn.execute("SELECT o.key, j.status FROM journalists j JOIN outlets o ON o.id = j.primary_outlet_id"
                             ).fetchall()) == {"hs": "active", "yle": "possible_move"}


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
    assert _row(conn, aid)["byline_raw"].startswith("Teksti: [poistettu]")
    assert _row(conn, aid)["anonymised"] == 0


def test_a_suppressed_name_that_only_the_raw_byline_has_is_redacted(conn):
    """A photographer is not parsed as an author, but the raw string names them."""
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Matti Meikäläinen"],
                  raw="Teksti: Matti Meikäläinen Kuvat: Liisa Virtanen")
    people.suppress_name(conn, "liisa virtanen", "x")
    assert evidence.load(conn, aid).byline_raw == "Teksti: Matti Meikäläinen Kuvat: [poistettu]"


@pytest.mark.parametrize("when", ["before", "waiting"])
def test_a_byline_of_suppressed_people_only_does_not_wait(conn, settings, when):
    if when == "before":
        people.suppress_name(conn, "Liisa Virtanen", "x")
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen"], raw="Liisa Virtanen, STT", agencies=["STT"])
    if when == "waiting":
        people.suppress_name(conn, "Liisa Virtanen", "x")
    assert _waiting(conn) == set() and _row(conn, aid)["byline_raw"] == "[poistettu], STT"
    rates, = report.authors(conn)
    assert (rates["with_person"], rates["agency_only"]) == (0, 1)


def test_a_raw_byline_that_still_has_a_removed_name_is_dropped(conn, settings):
    """A spelling that the word search does not know: no raw byline is better than the name."""
    aid = _ingest(conn, "https://yle.fi/a/74-1", ["Liisa Virtanen", "Matti Meikäläinen"],
                  raw="Liisa Virtanen (Liisa.Virtanen), Matti Meikäläinen")
    people.suppress_name(conn, "Liisa Virtanen", "x")
    assert evidence.load(conn, aid) == evidence.Evidence([evidence.Person("Matti Meikäläinen")], None)
    assert cli.job_match(conn, settings) == "ok" and _authors(conn, aid) == ["Matti Meikäläinen"]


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


# Each character that bylines.parse takes off the end of a name, or between two names, beside the name.
JOINED = [f"Liisa Virtanen{edge}, Matti Meikäläinen" for edge in NAME_EDGE] \
    + [f"{edge}Liisa Virtanen, Matti Meikäläinen" for edge in NAME_EDGE] \
    + [f"Matti Meikäläinen {sep}{edge} Liisa Virtanen {edge}" for sep in NAME_SEPARATORS for edge in NAME_EDGE] \
    + [f"Liisa Virtanen{sep}Matti Meikäläinen" for sep in NAME_SEPARATORS] \
    + ["Liisa Virtanen - Matti Meikäläinen", "·Liisa Virtanen· ja ·Matti Meikäläinen·", "Liisa Virtanen HS·, Matti Meikäläinen",
       "Teksti: Liisa\xa0 Virtanen·: | Matti Meikäläinen", "Liisa liisa@yle.fi Virtanen, Matti Meikäläinen",
       "Liisa Virtanen,liisa+uutiset@yle.fi, Matti Meikäläinen"]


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
            assert sorted(evidence.load(conn, aid).names) == ["Liisa Virtanen", "Matti Meikäläinen"], articles.get(aid)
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
        assert _row(conn, aid)["anonymised"] == (when == "deleted")
    assert all("Matti Meikäläinen" in (_row(conn, aid)["byline_raw"] or "") for aid in articles)   # not just dropped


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
    assert _waiting(conn) == {other} and evidence.load(conn, other).names == ["Sähkön Hinta"]
    assert _row(conn, group)["byline_raw"] == "[poistettu]" and _row(conn, group)["anonymised"] == 1
    assert cli.job_match(conn, settings) == "ok"
    assert [r[0] for r in conn.execute("SELECT primary_outlet_id FROM journalists")] == [_outlet(conn, "hs")]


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
    assert evidence.load(conn, 1).names == ["Matti Meikäläinen"] and "Liisa" not in _private(conn)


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
