"""VOL-125 U3: `press-db news`, the read-only output of the news archive."""

import hashlib
import json
import os
import sqlite3
import subprocess
import sys

import pytest

from press_db import cli, ledger
from press_db.db import MIGRATIONS, connect, migrate

from conftest import SECRETS
from test_match import _ingest

KEYS = ["canonical_url", "title", "outlet", "published_at", "enriched_at", "summary_fi", "angles", "llm_scope",
        "price_relevant"]
SINCE, UNTIL = "2027-01-01T07:00:00Z", "2027-01-02T07:00:00Z"
INSIDE = "2027-01-01T12:00:00Z"


def _article(conn, slug, enriched_at=INSIDE, **columns):
    row = {"topic": "electricity_prices", "canonical_url": f"https://yle.fi/a/{slug}", "title": slug,
           "outlet_id": conn.execute("SELECT id FROM outlets WHERE key = 'yle'").fetchone()[0],
           "discovered_at": "2027-01-01T06:00:00Z", "discovered_via": "rss", "status": "enriched", "in_archive": 1,
           "is_relevant": 0, "llm_scope": "body", "enriched_at": enriched_at, **columns}
    return conn.execute(f"INSERT INTO articles ({', '.join(row)}) VALUES ({', '.join('?' * len(row))})",
                        tuple(row.values())).lastrowid


def _news(settings, capsysbinary, since=SINCE, until=UNTIL):
    """The command's exit code 0 and its parsed lines."""
    capsysbinary.readouterr()
    assert cli.main(["--settings", str(settings.path), "news", "--since", since, "--until", until]) == 0
    out, err = capsysbinary.readouterr()
    assert err == b"" and (out == b"" or out.endswith(b"\n"))
    return [json.loads(line) for line in out.decode("utf-8").split("\n")[:-1]]


def _slugs(found):
    return [a["canonical_url"].rsplit("/", 1)[1] for a in found]


def test_the_output_has_exactly_the_approved_fields(conn, settings, capsysbinary):
    _article(conn, "1", title="Ydinvoimala huoltoon – \"Älä\nhätäile\"", published_at="2027-01-01T05:00:00Z",
             summary_fi="Olkiluodon vuosihuolto pitenee.", angles='["ydinvoima", "sähköverkko"]', is_relevant=1,
             byline_raw="Maija Meikäläinen", description="kuvaus", fetch_error="virhe")
    _article(conn, "2", title=None, outlet_id=None, llm_scope="head")
    first, second = _news(settings, capsysbinary)
    assert set(first) == set(second) == set(KEYS)
    assert first == {"canonical_url": "https://yle.fi/a/1", "title": "Ydinvoimala huoltoon – \"Älä\nhätäile\"",
                     "outlet": conn.execute("SELECT name FROM outlets WHERE key = 'yle'").fetchone()[0],
                     "published_at": "2027-01-01T05:00:00Z", "enriched_at": INSIDE,
                     "summary_fi": "Olkiluodon vuosihuolto pitenee.", "angles": ["ydinvoima", "sähköverkko"],
                     "llm_scope": "body", "price_relevant": True}
    assert second == {"canonical_url": "https://yle.fi/a/2", "title": None, "outlet": None, "published_at": None,
                      "enriched_at": INSIDE, "summary_fi": None, "angles": [], "llm_scope": "head",
                      "price_relevant": False}


def test_a_story_is_available_before_its_author_is_matched_and_without_the_name(conn, settings, capsysbinary):
    named = _ingest(conn, "https://yle.fi/a/named", ["Maija Meikäläinen"],
                    urls={"Maija Meikäläinen": "https://yle.fi/p/maija-meikalainen"})
    _ingest(conn, "https://yle.fi/a/no-byline")
    conn.execute("UPDATE articles SET enriched_at = ?", (INSIDE,))
    assert conn.execute("SELECT article_id FROM pending_bylines").fetchall()[0][0] == named
    found = _news(settings, capsysbinary)
    assert _slugs(found) == ["named", "no-byline"]
    assert "maija" not in json.dumps(found, ensure_ascii=False).lower()


def test_the_range_is_half_open_and_ordered_by_time_then_id(conn, settings, capsysbinary):
    _article(conn, "late", "2027-01-02T06:59:59Z")
    _article(conn, "tie-1")
    _article(conn, "tie-2")
    _article(conn, "at-since", SINCE)
    _article(conn, "at-until", UNTIL)
    _article(conn, "before", "2027-01-01T06:59:59Z")
    assert _slugs(_news(settings, capsysbinary)) == ["at-since", "tie-1", "tie-2", "late"]
    assert _slugs(_news(settings, capsysbinary, UNTIL, "2027-01-03T07:00:00Z")) == ["at-until"]


def test_a_late_publication_is_found_by_its_ingestion_time(conn, settings, capsysbinary):
    _article(conn, "old-story", published_at="2026-11-01T08:00:00Z")
    _article(conn, "ingested-earlier", "2026-12-01T12:00:00Z", published_at="2027-01-01T12:00:00Z")
    assert _slugs(_news(settings, capsysbinary)) == ["old-story"]


def test_only_enriched_archive_articles_that_are_not_anonymised_enter(conn, settings, capsysbinary):
    _article(conn, "in")
    _article(conn, "failed", status="failed")
    _article(conn, "new", status="new")
    _article(conn, "not-archive", in_archive=0)
    _article(conn, "anonymised", anonymised=1)
    _article(conn, "sponsored", content_type="sponsored")   # no content-type rule in the plan
    assert _slugs(_news(settings, capsysbinary)) == ["in", "sponsored"]


def test_an_empty_result_succeeds(conn, settings, capsysbinary):
    _article(conn, "1", SINCE)
    assert _news(settings, capsysbinary, SINCE, SINCE) == []
    assert _news(settings, capsysbinary, "2026-01-01T00:00:00Z", "2026-02-01T00:00:00Z") == []


@pytest.mark.parametrize("bad", ["2027-01-01", "2027-01-01T07:00:00", "2027-01-01T07:00:00+00:00", "2027-01-01T07:00Z",
                                 "2027-01-01 07:00:00Z", "2027-01-01T07:00:00z", "2027-01-01T07:00:00.000Z",
                                 "2027-02-29T07:00:00Z", "2027-01-01T24:00:00Z", "2026-12-31T23:59:60Z",
                                 "2027-01-01T07:00:00Z\n", "٢٠٢٧-01-01T07:00:00Z", "yesterday", ""])
@pytest.mark.parametrize("option", ["--since", "--until"])
def test_a_malformed_bound_is_an_argument_error(settings, capsysbinary, option, bad):
    bounds = {"--since": "2020-01-01T00:00:00Z", "--until": "2030-01-01T00:00:00Z", option: bad}
    with pytest.raises(SystemExit) as exc:
        cli.main(["--settings", str(settings.path), "news", *(x for pair in bounds.items() for x in pair)])
    out, err = capsysbinary.readouterr()
    assert exc.value.code == 2 and out == b"" and option.encode() in err


@pytest.mark.parametrize("args", [["--since", UNTIL, "--until", SINCE], ["--since", SINCE], ["--until", UNTIL]])
def test_reversed_or_missing_bounds_are_argument_errors(settings, capsysbinary, args):
    with pytest.raises(SystemExit) as exc:
        cli.main(["--settings", str(settings.path), "news", *args])
    out, err = capsysbinary.readouterr()
    assert exc.value.code == 2 and out == b"" and err
    assert not settings.database.exists()


def test_a_missing_database_is_an_error_and_is_not_created(settings, tmp_path, monkeypatch, capsysbinary):
    missing = tmp_path / "no-dir" / "press.db"
    monkeypatch.setenv("PRESS_DB_DATABASE", str(missing))
    assert cli.main(["--settings", str(settings.path), "news", "--since", SINCE, "--until", UNTIL]) == 1
    out, err = capsysbinary.readouterr()
    assert out == b"" and str(missing).encode() in err and not missing.parent.exists()
    missing.parent.mkdir()
    assert cli.main(["--settings", str(settings.path), "news", "--since", SINCE, "--until", UNTIL]) == 1
    assert list(missing.parent.iterdir()) == []


def test_an_old_database_is_an_error_until_it_is_migrated(settings, tmp_path, monkeypatch, capsysbinary):
    old = tmp_path / "old-migrations"
    old.mkdir()
    for file in MIGRATIONS.glob("*.sql"):
        if int(file.name[:3]) < 8:
            (old / file.name).write_text(file.read_text())
    with monkeypatch.context() as m:
        m.setattr("press_db.db.MIGRATIONS", old)
        conn = connect(settings.database)
    for slug, relevant in (("price", 1), ("other", 0)):
        conn.execute("INSERT INTO articles (topic, canonical_url, discovered_at, discovered_via, status, is_relevant, "
                     "enriched_at) VALUES ('electricity_prices', ?, ?, 'rss', 'enriched', ?, ?)",
                     (f"https://yle.fi/a/{slug}", INSIDE, relevant, INSIDE))
    assert cli.main(["--settings", str(settings.path), "news", "--since", SINCE, "--until", UNTIL]) == 1
    out, err = capsysbinary.readouterr()
    assert out == b"" and b"in_archive" in err and b"migration 008" in err
    assert conn.execute("SELECT MAX(version) FROM schema_version").fetchone()[0] == 7
    migrate(conn)
    assert _slugs(_news(settings, capsysbinary)) == ["price"]
    # After a rollback the earlier image writes on schema 8 and does not know in_archive.
    for slug, relevant in (("rollback-price", 1), ("rollback-other", 0)):
        conn.execute("INSERT INTO articles (topic, canonical_url, discovered_at, discovered_via, status, is_relevant, "
                     "enriched_at) VALUES ('electricity_prices', ?, ?, 'rss', 'enriched', ?, ?)",
                     (f"https://yle.fi/a/{slug}", INSIDE, relevant, INSIDE))
    found = _news(settings, capsysbinary)
    assert _slugs(found) == ["price", "rollback-price"] and found[1]["price_relevant"] is True


def test_committed_rows_are_read_while_another_process_writes(conn, settings, capsysbinary):
    assert conn.execute("PRAGMA journal_mode").fetchone()[0] == "wal"
    _article(conn, "committed")
    conn.execute("BEGIN IMMEDIATE")
    _article(conn, "uncommitted")
    assert _slugs(_news(settings, capsysbinary)) == ["committed"]
    conn.execute("COMMIT")
    assert _slugs(_news(settings, capsysbinary)) == ["committed", "uncommitted"]


def test_a_read_only_file_is_read_and_stays_identical(conn, settings, capsysbinary):
    _article(conn, "1")
    conn.close()   # the last connection folds the WAL into the file
    settings.database.chmod(0o444)
    before = hashlib.sha256(settings.database.read_bytes()).hexdigest()
    assert _slugs(_news(settings, capsysbinary)) == ["1"]
    assert hashlib.sha256(settings.database.read_bytes()).hexdigest() == before
    wal = settings.database.with_name("test.db-wal")
    assert not wal.exists() or wal.stat().st_size == 0


def test_it_uses_no_migration_sync_ledger_or_network(conn, settings, monkeypatch, capsysbinary):
    _article(conn, "1")
    runs = conn.execute("SELECT COUNT(*) FROM runs").fetchone()[0]

    def forbidden(*args, **kwargs):
        raise AssertionError("not allowed in `news`")
    for target in ("connect", "sync", "_job", "Ledger", "Net", "LLM", "Gmail", "TaskBuddy"):
        monkeypatch.setattr(cli, target, forbidden)
    monkeypatch.setattr(ledger.Ledger, "__init__", forbidden)
    monkeypatch.setattr("socket.socket", forbidden)
    assert _slugs(_news(settings, capsysbinary)) == ["1"]
    assert conn.execute("SELECT COUNT(*) FROM runs").fetchone()[0] == runs


def test_a_process_with_an_ascii_locale_and_no_credentials_writes_utf8(conn, settings):
    _article(conn, "1", title="Sähkön hinta nousee – Yö")
    env = {k: v for k, v in os.environ.items() if k not in SECRETS and k not in ("LANG", "PYTHONUTF8")}
    env |= {key: "" for key in SECRETS}   # an empty variable wins over a local .env
    env |= {"LC_ALL": "C", "PYTHONIOENCODING": "ascii"}
    done = subprocess.run([sys.executable, "-m", "press_db.cli", "--settings", str(settings.path), "news",
                           "--since", SINCE, "--until", UNTIL], capture_output=True, env=env, timeout=60)
    assert (done.returncode, done.stderr) == (0, b"")
    assert "Sähkön hinta nousee – Yö".encode() in done.stdout
    assert json.loads(done.stdout)["canonical_url"] == "https://yle.fi/a/1"


def test_overlapping_reads_repeat_a_url_only_across_reads(conn, settings, capsysbinary):
    """A consumer that overlaps its reads finds a late commit and deduplicates by canonical_url."""
    _article(conn, "1")
    first = _news(settings, capsysbinary)
    _article(conn, "late-commit", "2027-01-01T11:59:00Z")   # stamped before, committed after the first read
    second = _news(settings, capsysbinary)
    assert _slugs(first) == ["1"] and _slugs(second) == ["late-commit", "1"]
    assert len({a["canonical_url"] for a in second}) == len(second)
    with pytest.raises(sqlite3.IntegrityError):
        _article(conn, "1")
