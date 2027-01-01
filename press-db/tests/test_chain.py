"""VOL-125 U4: the daily and weekly commands as production runs them, through `cli.main` on a real file
database, with only the remote services stubbed."""

import json
import re
import subprocess
import threading
from datetime import UTC, datetime, timedelta

import pytest

from press_db import cli, discover, ledger, match, outreach, people, pipeline, scoring
from press_db.db import MIGRATIONS, connect, now
from press_db.net import Page
from press_db.outlets import sync

from test_outreach_plan import _article, _journalist, _sent_first

TODAY = outreach.helsinki_today()
LAST_MONTH = TODAY.replace(day=1) - timedelta(days=1)   # the month the tally posts
STORY_DAY = LAST_MONTH.replace(day=15)
FEED = "https://yle.fi/rss/uutiset/tuoreimmat"   # a configured feed of Yle

PRICE = {"is_relevant": True, "in_archive": True, "angles": ["spot_market"]}
BROAD = {"is_relevant": False, "in_archive": True, "angles": ["nuclear_power"]}
UNRELATED = {"is_relevant": False, "in_archive": False, "angles": []}
OLD = "https://yle.fi/a/74-100"
REACTOR = "https://yle.fi/a/74-101"
EFFECT = "https://yle.fi/a/74-102"
NO_BYLINE = "https://yle.fi/a/74-103"
SHARED, COPY = "https://yle.fi/a/74-104", "https://svenska.yle.fi/a/7-105"
CAR = "https://yle.fi/a/74-106"
SV_PRICE, SV_BROAD = "https://svenska.yle.fi/a/7-107", "https://svenska.yle.fi/a/7-108"
FOREIGN_EFFECT, FOREIGN = "https://yle.fi/a/74-109", "https://yle.fi/a/74-110"
# url: (title, byline, publication day, model answer)
STORIES = {
    REACTOR: ("Loviisan reaktorin vuosihuolto alkoi", "Matti Meikäläinen", TODAY, BROAD),
    EFFECT: ("Reaktorivika nosti sähkön hintaa rajusti", "Liisa Virtanen", TODAY, PRICE),
    NO_BYLINE: ("Sähkösopimukset halpenivat syksyllä", None, TODAY, PRICE),
    SHARED: ("Sähkön hinta vertailussa: Voltikka löysi halvimmat", "Maija Toimittaja", STORY_DAY, PRICE),
    COPY: ("Sähkön hinta vertailussa: Voltikka löysi halvimmat", "Maija Toimittaja", STORY_DAY, PRICE),
    CAR: ("Sähköauton akku petti pakkasessa", "Aatu Autoilija", TODAY, UNRELATED),
    SV_PRICE: ("Elpriset stiger kraftigt i vinter", "Anna Skribent", TODAY, PRICE),
    SV_BROAD: ("Vindkraften växer i Österbotten", "Nils Nyman", TODAY, BROAD),
    FOREIGN_EFFECT: ("Ruotsin reaktori seisoo, Suomen tuonti väheni", "Ulla Ulkomaa", TODAY, BROAD),
    FOREIGN: ("Ranska rakentaa kuusi ydinreaktoria", "Ulla Ulkomaa", TODAY, UNRELATED),
}
NAMES = ("Matti", "Meikäläinen", "Liisa", "Virtanen", "Maija", "Toimittaja", "Autoilija", "Anna", "Skribent", "Nils",
         "Nyman", "Ulla", "Ulkomaa")
ARCHIVE = {url for url, story in STORIES.items() if story[3]["in_archive"]}


class Web:
    """The remote services: Google News, feeds, article pages and the model. `calls` is every use."""

    def __init__(self):
        self.calls: list[str] = []
        self.stories = dict(STORIES)
        self.before_answer = lambda title: None
        self.by_query = [SHARED, REACTOR]       # also in the feed: one article, found twice

    def page(self, url):
        title, byline, day, _ = self.stories[url]
        author = f'<meta name="author" content="{byline}">' if byline else ""
        text = f"{title}. Juttu kertoo sähköstä ja sen vaikutuksista Suomessa. " * 6
        return (f'<html><head><title>{title}</title>{author}<meta property="article:published_time" '
                f'content="{day}T09:00:00Z"></head><body><article><h1>{title}</h1><p>{text}</p></article></body></html>')

    def feed(self, url):
        items = "".join(f"<item><title>{s[0]}</title><link>{u}?utm_source=rss</link></item>"
                        for u, s in self.stories.items()) if url == FEED else ""
        return f"<rss><channel>{items}</channel></rss>"


@pytest.fixture
def web(monkeypatch):
    web = Web()

    class Google:
        def __init__(self, settings, ledger): self.ledger = ledger

        def search(self, query, lang, depth, tbs):
            web.calls.append("google")
            self.ledger.record("dataforseo", "google/news/live", True, 0.003)
            return [{"url": f"https://google.com/goto?url={u}", "title": web.stories[u][0], "source": "Yle"}
                    for u in web.by_query if u in web.stories]

    class Net:
        def __init__(self, settings, ledger=None): pass

        def get_text(self, url):
            web.calls.append("feed")
            return web.feed(url)

        def resolve_google(self, url):
            return url.split("url=", 1)[1]

        def fetch_page(self, url):
            web.calls.append(f"fetch {url}")
            return Page(url=url, html=web.page(url), method="direct", status=200)

    class Model:
        def __init__(self, settings, ledger): self.ledger = ledger

        def json(self, system, user, max_tokens=0):
            self.ledger.record("openrouter", "m", True, 0.001)
            if '"relevant"' in system:          # the headline check
                web.calls.append("screen")
                return {"relevant": list(range(1, len(user.splitlines()) + 1))}
            title, _, _, answer = next(s for s in web.stories.values() if f"Title: {s[0]}\n" in user)
            web.calls.append(f"classify {title}")
            web.before_answer(title)
            return {**answer, "summary_fi": f"Tiivistelmä: {title}.", "quoted_sources": []}

    monkeypatch.setattr(discover, "GoogleNews", Google)
    for module in (cli, pipeline):
        monkeypatch.setattr(module, "Net", Net)
        monkeypatch.setattr(module, "LLM", Model)
    return web


@pytest.fixture
def each_run_in_its_own_second(monkeypatch):
    """The tally does not count a match in the second its fetch ended; here the steps take milliseconds."""
    times = iter(datetime.now(UTC) + timedelta(seconds=n) for n in range(10_000))
    monkeypatch.setattr(ledger, "now", lambda: next(times).strftime("%Y-%m-%dT%H:%M:%SZ"))


def _cli(settings, *args) -> int:
    return cli.main(["--settings", str(settings.path), *args])


def _news(settings, capsysbinary) -> list[dict]:
    capsysbinary.readouterr()
    assert _cli(settings, "news", "--since", "2020-01-01T00:00:00Z", "--until", "2100-01-01T00:00:00Z") == 0
    return [json.loads(line) for line in capsysbinary.readouterr().out.decode().splitlines()]


def _old_database(settings, tmp_path, monkeypatch):
    """A database of the release before the archive (schema 7), with a linked price story, an unrelated
    article and a conversation with the story's author."""
    old = tmp_path / "old-migrations"
    old.mkdir()
    for file in MIGRATIONS.glob("*.sql"):
        if int(file.name[:3]) < 8:
            (old / file.name).write_text(file.read_text())
    with monkeypatch.context() as m:
        m.setattr("press_db.db.MIGRATIONS", old)
        conn = connect(settings.database)
    sync(conn, settings)
    yle = conn.execute("SELECT id FROM outlets WHERE key = 'yle'").fetchone()[0]
    maija = _journalist(conn, "Maija Toimittaja", yle, email=None)
    for url, relevant in ((OLD, 1), ("https://yle.fi/a/74-99", 0)):
        aid = _article(conn, maija, yle, STORY_DAY, title=url, relevant=relevant)
        conn.execute("UPDATE articles SET canonical_url = ?, enriched_at = ?, byline_raw = 'Maija Toimittaja' "
                     "WHERE id = ?", (url, now(), aid))
        conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (url, aid))
    assert conn.execute("SELECT MAX(version) FROM schema_version").fetchone()[0] == 7
    conn.close()


@pytest.mark.parametrize("history", [True, False], ids=["schema-7-history", "empty"])
def test_daily_news_then_weekly_matching_then_the_tally(history, outreach_settings, tmp_path, monkeypatch, web,
                                                        fake_taskbuddy, capsysbinary, each_run_in_its_own_second):
    settings = outreach_settings
    archive = set(ARCHIVE)
    if history:
        _old_database(settings, tmp_path, monkeypatch)
        archive.add(OLD)
        web.stories[OLD] = (OLD, "Maija Toimittaja", STORY_DAY, PRICE)   # the feed still lists the known story
    monkeypatch.setattr(outreach, "helsinki_today", lambda: TODAY.replace(day=3))   # before the tally's deadline

    # Daily. Done when 1, 2, 6, 7: the news is there before any match, without a byline too, and the
    # output has no private data. Broad and price stories are told apart.
    assert _cli(settings, "discover") == 0 and _cli(settings, "enrich") == 0
    first = _news(settings, capsysbinary)
    assert {a["canonical_url"]: a["price_relevant"] for a in first} == \
        {u: web.stories[u][3]["is_relevant"] for u in archive}
    assert len(first) == len(archive)
    assert not any(name in json.dumps(first, ensure_ascii=False) for name in NAMES)
    conn = connect(settings.database)
    # Of the foreign stories, the one with an effect on Finland came through the headline check.
    screened = dict(conn.execute("SELECT title, screen FROM discoveries").fetchall())
    assert (screened[STORIES[FOREIGN_EFFECT][0]], screened[STORIES[FOREIGN][0]]) == ("llm_yes", "strong")

    def waiting():
        return {r[0] for r in conn.execute("SELECT a.canonical_url FROM pending_bylines p JOIN articles a "
                                           "ON a.id = p.article_id")}

    def links():
        return sorted(tuple(r) for r in conn.execute(
            "SELECT j.full_name, a.canonical_url FROM article_authors aa JOIN journalists j ON j.id = aa.journalist_id "
            "JOIN articles a ON a.id = aa.article_id WHERE a.canonical_url NOT IN (?, 'https://yle.fi/a/74-99')", (OLD,)))

    assert waiting() == {EFFECT, SHARED, COPY, SV_PRICE}
    assert conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == int(history)
    assert sum(c.startswith("classify") for c in web.calls) == len(STORIES)   # the known story is not read again

    # A repeat run finds the same stories and reads none of them again.
    web.calls.clear()
    assert _cli(settings, "discover") == 0 and _cli(settings, "enrich") == 0
    assert _news(settings, capsysbinary) == first
    assert web.calls and not [c for c in web.calls if c.startswith(("fetch", "classify"))]

    # Done when 5: mail and articles are read, but the authors are not linked, so the month waits.
    assert _cli(settings, "outreach", "sync") == 0
    if history:
        maija = conn.execute("SELECT id FROM journalists").fetchone()[0]
        _sent_first(conn, maija, _yle(conn), LAST_MONTH.replace(day=10), "pitch:x", kind="pitch")
        assert _cli(settings, "outreach", "tally") == 0
        assert b"no ok author matching after the article fetch" in capsysbinary.readouterr().out
        assert fake_taskbuddy.tasks == {}

    # Weekly. Done when 3, 4: a failed matching loses nothing and the next one resumes, without a fetch
    # or a model call.
    web.calls.clear()
    real = people.link_authors

    def broken(c, article_id, *rest):
        ids = real(c, article_id, *rest)
        if c.execute("SELECT canonical_url FROM articles WHERE id = ?", (article_id,)).fetchone()[0] == COPY:
            raise RuntimeError("disk error")
        return ids
    monkeypatch.setattr(match, "link_authors", broken)
    assert _cli(settings, "match") == 1
    others = [("Anna Skribent", SV_PRICE), ("Liisa Virtanen", EFFECT), ("Maija Toimittaja", SHARED)]
    assert waiting() == {COPY} and links() == others
    assert _news(settings, capsysbinary) == first
    monkeypatch.setattr(match, "link_authors", real)
    assert _cli(settings, "match") == 0 and _cli(settings, "match") == 0
    assert _cli(settings, "freshness") == 0
    assert web.calls == []
    assert _news(settings, capsysbinary) == first
    assert waiting() == set() and links() == sorted([*others, ("Maija Toimittaja", COPY)])
    # The syndicated pair is one story in the score; the older story keeps its own link.
    scores = dict(conn.execute("SELECT full_name, articles_90d FROM journalists").fetchall())
    assert scores == {"Anna Skribent": 1, "Liisa Virtanen": 1, "Maija Toimittaja": 2 if history else 1}

    # The tally counts the pair once, also after another daily run.
    if not history:
        maija = conn.execute("SELECT id FROM journalists WHERE full_name = 'Maija Toimittaja'").fetchone()[0]
        _sent_first(conn, maija, _yle(conn), LAST_MONTH.replace(day=10), "pitch:x", kind="pitch")
    assert _cli(settings, "discover") == 0 and _cli(settings, "enrich") == 0
    assert _cli(settings, "outreach", "tally") == 0
    [task] = fake_taskbuddy.tasks.values()
    [comment] = task["comments"]
    lines = comment["body_md"].splitlines()
    assert lines[0] == f"Outreach tally {LAST_MONTH:%Y-%m}" and "Incomplete" not in comment["body_md"]
    assert "- First messages: 1" in lines and "- Stories that mention or link Voltikka: 1" in lines

    # Outreach: only the authors of today's price stories get a pitch task, never those of the wider news.
    monkeypatch.setattr(outreach, "helsinki_today", lambda: TODAY)
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) SELECT id, 'email', "
                 "'j' || id || '@example.fi', 'verified', 'https://example.fi', ? FROM journalists", (now(),))
    assert _cli(settings, "outreach", "plan", "--pitches") == 0
    pitches = [t for t in fake_taskbuddy.tasks.values() if "outreach" in t["labels"]]
    assert len(pitches) == 2
    assert all(any(name in t["title"] for t in pitches) for name in ("Anna Skribent", "Liisa Virtanen"))


def _yle(conn) -> int:
    return conn.execute("SELECT id FROM outlets WHERE key = 'yle'").fetchone()[0]


def test_monday_matching_runs_beside_a_daily_fetch_that_is_still_at_work(settings, web):
    """Two connections: the weekly steps take what is stored and leave the rest for the next week."""
    release, reached = threading.Event(), threading.Event()

    def slow(title):
        if title == STORIES[EFFECT][0]:
            reached.set()
            assert release.wait(30)
    web.before_answer = slow
    assert _cli(settings, "discover") == 0
    conn = connect(settings.database)
    codes = []
    daily = threading.Thread(target=lambda: codes.append(_cli(settings, "enrich")))
    daily.start()
    try:
        assert reached.wait(30)
        while conn.execute("SELECT COUNT(*) FROM articles WHERE status = 'enriched'").fetchone()[0] < len(STORIES) - 1:
            assert daily.is_alive()
        assert _cli(settings, "match") == 0 and _cli(settings, "freshness") == 0
        assert daily.is_alive()
        assert {r[0] for r in conn.execute("SELECT full_name FROM journalists")} == {"Maija Toimittaja", "Anna Skribent"}
    finally:
        release.set()
        daily.join(30)
    assert codes == [0]
    assert conn.execute("SELECT a.canonical_url FROM pending_bylines p JOIN articles a ON a.id = p.article_id"
                        ).fetchall()[0][0] == EFFECT
    assert _cli(settings, "match") == 0
    assert conn.execute("SELECT COUNT(*) FROM journalists").fetchone()[0] == 3
    assert conn.execute("SELECT COUNT(*) FROM pending_bylines").fetchone()[0] == 0


def test_freshness_waits_for_a_daily_commit_instead_of_failing(conn, settings, monkeypatch):
    """A commit between the first read and the first write of a deferred transaction is an immediate
    'database is locked', without the busy timeout."""
    _article(conn, _journalist(conn, "Maija Toimittaja", _yle(conn)), _yle(conn), TODAY)
    real, writers = scoring._parse, []

    def parse(value):
        if not writers:
            writer = threading.Thread(target=lambda: connect(settings.database).execute(
                "UPDATE articles SET fetch_error = 'x'"))
            writers.append(writer)
            writer.start()
            writer.join(0.3)
        return real(value)

    monkeypatch.setattr(scoring, "_parse", parse)
    assert _cli(settings, "freshness") == 0
    writers[0].join(30)
    assert conn.execute("SELECT articles_90d, (SELECT fetch_error FROM articles) FROM journalists").fetchone()[:] == (1, "x")


def test_crontab_prints_the_production_times_and_the_weekly_order(settings, capsys):
    assert _cli(settings, "crontab") == 0
    zone, daily, weekly = capsys.readouterr().out.splitlines()
    assert zone == "CRON_TZ=Europe/Helsinki"
    assert daily.startswith("30 9 * * * ") and weekly.startswith("0 13 * * 1 ")
    # Every step runs, in this order, with its output and errors in the log, and any failed one gives the
    # line a non-zero exit code.
    for line, commands in ((daily, ["discover", "enrich"]), (weekly, ["match", "freshness", "contacts"])):
        script = line.split(" ", 5)[5]
        for failing in [None, *commands]:
            stub, steps = re.subn(r"cd [^;&]* && uv run press-db [^;]*? (\w+) >> data/cron\.log 2>&1;",
                                  lambda m: f"echo {m[1]}; (exit {int(m[1] == failing)});", script)
            assert steps == len(commands)
            done = subprocess.run(["sh", "-c", stub], capture_output=True, text=True, timeout=30)
            assert (done.stdout.split(), done.returncode != 0) == (commands, failing is not None)
