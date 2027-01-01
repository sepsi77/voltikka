"""VOL-125 U2: wider discovery for the news archive, and two classifications in one article call."""

import json
import re
import threading

import pytest
import yaml

from press_db import cli, discover, pipeline, report
from press_db.apis import ApiError
from press_db.config import _topic, load_settings
from press_db.db import now
from press_db.enrich import build_prompt, clean
from press_db.ledger import Ledger
from press_db.net import FetchError, Page
from press_db.text import screen

from conftest import ROOT, write_settings

TOPIC_FILE = ROOT / "config" / "topics" / "electricity_prices.yaml"


# -- topic file --------------------------------------------------------------------------------------
def test_topic_keeps_its_key_and_adds_a_wider_description_and_queries(settings):
    t = settings.topic
    assert t.key == "electricity_prices"
    assert "prices, contracts or bills are a main subject" in t.description
    assert t.archive_description and t.archive_description != t.description
    assert "foreign development counts only when it has a substantive impact" in t.archive_description
    assert set(t.broad_queries) == {"fi", "sv"}
    assert not {q for qs in t.broad_queries.values() for q in qs} & {q for qs in t.queries.values() for q in qs}


def test_max_queries_limits_the_broad_queries_too(tmp_path, settings):
    small = load_settings(write_settings(tmp_path, "small.yaml", "max_queries: 1\n")).topic
    assert [len(qs) for qs in (*small.queries.values(), *small.broad_queries.values())] == [1, 1, 1, 1]


def _old_topic():
    """A topic file without the keys of VOL-125."""
    raw = yaml.safe_load(TOPIC_FILE.read_text())
    del raw["archive_description"], raw["broad_queries"]
    return _topic(raw, {})


def test_a_topic_without_the_archive_keys_works_as_before(settings):
    settings.topic = _old_topic()
    assert settings.topic.broad_queries == {} and settings.topic.archive_description == ""
    system, _ = _prompt(settings)
    assert "in_archive" not in system and "Archive topic" not in system
    for price in (True, False):
        out = clean(settings, {"is_relevant": price, "angles": ["spot_market"]}, shown_text="", byline_text="",
                    agency_names=[])
        assert (out["is_relevant"], out["in_archive"], out["angles"]) == (price, price, ["spot_market"] * price)


# -- keyword screening ------------------------------------------------------------------------------
@pytest.mark.parametrize("headline", [
    "Ydinvoimala palaa verkkoon huollon jälkeen", "OL3 pysähtyi vian takia", "Olkiluoto 3 tuottaa taas täydellä teholla",
    "Loviisan voimalaitoksen vuosihuolto alkoi", "Turbiinivika pysäytti reaktorin Olkiluodossa",
    "Merituulivoiman rakentaminen takkuaa", "Aurinkopaneelien myynti romahti", "Kantaverkkoon iso investointi",
    "Sähköverkon korjaus kestää", "Laaja sähkökatko Pohjanmaalla", "Sähkönkulutus teki ennätyksen",
    "Kärnkraften får stöd av regeringen", "Lovisa kärnkraftverk stoppades", "Reaktorn i Olkiluoto står stilla",
    "Vindkraften växer i Österbotten", "Ny solpanel på taket", "Elnätet byggs ut", "Elavbrott i Vasa",
    "Elförbrukningen ökade i fjol",
])
def test_specific_electricity_headlines_are_strong(settings, headline):
    assert screen(headline, settings.topic.strong, settings.topic.weak) == "strong"


@pytest.mark.parametrize("headline, expected", [
    ("Loviisan kaupunki avaa uuden uimahallin", "weak"), ("Loviisan ydinkeskusta uudistuu", "weak"),
    ("Lovisas kärna förnyas", "weak"), ("Olkiluodon saaressa juostiin", "weak"),
    ("Sähköauton akku kestää pakkasta", "weak"), ("Näin tunnistat huijauksen sähköpostissa", "weak"),
    ("Auton sähköjärjestelmän vika yllätti", "weak"), ("Hallituksen uusi energia loppui kesken", "weak"),
    ("Puolueen voimalinjat puhuttavat", "weak"), ("Auton akku tyhjeni pihalle", None),
    ("Solen skiner i Helsingfors", None), ("Tuuli kaatoi puita", None), ("Jääkiekko: Kärpät voitti", None),
])
def test_unrelated_headlines_never_become_strong(settings, headline, expected):
    assert screen(headline, settings.topic.strong, settings.topic.weak) == expected


def test_headline_check_asks_about_the_archive_topic(conn, settings):
    titles = ["Loviisan reaktori huoltoon", "Datakeskus vie Kajaanissa valtavasti virtaa", "Loviisan uimahalli aukeaa",
              "Ruotsin uusi reaktori vaikuttaa Suomeen"]
    for n, title in enumerate(titles):
        discover.record(conn, settings.topic.key, "rss", "feed", f"https://yle.fi/a/{n}", title, None, None)
    asked = []

    class FakeLLM:
        def json(self, system, user, max_tokens):
            asked.append((system, user))
            return {"relevant": [1, 3]}

    discover.screen_pending(conn, settings, Ledger(conn, "discover", None), FakeLLM())
    assert [r[0] for r in conn.execute("SELECT screen FROM discoveries ORDER BY id")] == \
        ["strong", "llm_yes", "llm_no", "llm_yes"]
    (system, user), = asked
    assert settings.topic.archive_description in system and titles[0] not in user


# -- Google queries -----------------------------------------------------------------------------------
class FakeGoogle:
    """Every search costs $0.003 ($0.005 for a broad one) and finds one story of its own."""
    calls: list = []

    def __init__(self, settings, ledger):
        self.ledger = ledger
        self.broad = {q for qs in settings.topic.broad_queries.values() for q in qs}

    def search(self, query, lang, depth, tbs):
        FakeGoogle.calls.append(query)
        self.ledger.record("dataforseo", "google/news/live", True, 0.005 if query in self.broad else 0.003)
        return [{"url": f"https://google.com/goto?url={query}", "title": query}]


@pytest.fixture
def google(monkeypatch):
    FakeGoogle.calls = []
    monkeypatch.setattr(discover, "GoogleNews", FakeGoogle)
    return FakeGoogle


def _by_class(conn) -> dict:
    """The newest run's `by_class` cell: {class: (number, USD)}."""
    cell = report.costs(conn)[0]["by_class"]
    return {label: (int(n), float(usd)) for label, n, usd in re.findall(r"([a-z][a-z ]*)=(\d+) \(\$([\d.]+)\)", cell)}


def _queries(by_language):
    return [q for qs in by_language.values() for q in qs]


def test_daily_run_adds_the_broad_queries_and_counts_them_apart(conn, settings, google):
    ledger = Ledger(conn, "discover", None)
    discover.google_news(conn, settings, ledger, discover.daily_window(settings), 30)
    narrow, broad = _queries(settings.topic.queries), _queries(settings.topic.broad_queries)
    assert sorted(google.calls) == sorted(narrow + broad)
    c = ledger.counts
    assert (c["google_calls"], c["google_narrow_calls"], c["google_broad_calls"]) == \
        (len(narrow + broad), len(narrow), len(broad))
    assert (c["google_items_new"], c["google_narrow_items_new"], c["google_broad_items_new"]) == \
        (len(narrow + broad), len(narrow), len(broad))
    assert c["google_narrow_cost"] == pytest.approx(0.003 * len(narrow))
    assert c["google_broad_cost"] == pytest.approx(0.005 * len(broad))
    ledger.finish()
    assert _by_class(conn)["broad"] == (len(broad), pytest.approx(0.005 * len(broad)))
    again = Ledger(conn, "discover", None)
    discover.google_news(conn, settings, again, discover.daily_window(settings), 30)
    assert "google_items_new" not in again.counts   # a repeat run records nothing twice


@pytest.mark.parametrize("fails, code", [
    (lambda narrow, broad: narrow, 1), (lambda narrow, broad: narrow[1:] + broad[1:], 0),
    (lambda narrow, broad: broad, 1),
], ids=["every price search", "all but one of each", "every broad search"])
def test_a_working_broad_search_does_not_hide_that_every_price_search_failed(conn, settings, google, monkeypatch,
                                                                             fails, code):
    narrow, broad = _queries(settings.topic.queries), _queries(settings.topic.broad_queries)
    failing = fails(narrow, broad)
    real = google.search

    def search(self, query, *args):
        if query in failing:
            raise ApiError("down")
        return real(self, query, *args)

    class FakeNet:
        def __init__(self, *args): pass
        def get_text(self, url): return "<rss><channel></channel></rss>"
        def resolve_google(self, url): return f"https://yle.fi/a/{abs(hash(url))}"

    class FakeLLM:
        def __init__(self, *args): pass
        def json(self, system, user, max_tokens): return {"relevant": []}

    monkeypatch.setattr(google, "search", search)
    monkeypatch.setattr(cli, "Net", FakeNet)
    monkeypatch.setattr(cli, "LLM", FakeLLM)
    assert cli.main(["--settings", str(settings.path), "discover"]) == code
    found = {r[0].removesuffix(" [daily]") for r in conn.execute("SELECT detail FROM discoveries")}
    assert found == set(narrow + broad) - set(failing)   # what worked stays
    status, counts = conn.execute("SELECT status, counts FROM runs").fetchone()
    assert status == ("failed" if code else "ok")
    # Only a run that has its price news counts for the outreach tally although it failed.
    assert bool(json.loads(counts).get("price_news_complete")) == (set(failing) == set(broad))


def test_backfill_leaves_the_broad_queries_out(conn, settings, google):
    discover.google_news(conn, settings, Ledger(conn, "backfill", None), discover.month_windows(1), 100)
    assert sorted(google.calls) == sorted(_queries(settings.topic.queries))


# -- the article call --------------------------------------------------------------------------------
def _prompt(settings, body="Teksti"):
    return build_prompt(settings, outlet="Yle", title="T", description=None, published=None, url="https://yle.fi/a",
                        tags=[], body=body, want_byline=True)


def test_prompt_carries_both_definitions(settings):
    system, _ = _prompt(settings)
    assert settings.topic.description in system and settings.topic.archive_description in system
    assert '"is_relevant"' in system and '"in_archive"' in system
    for angle in ("spot_market", "nuclear_power", "renewables", "electricity_production",
                  "electricity_consumption", "electricity_grid"):
        assert angle in system


ANSWER = {"is_relevant": False, "in_archive": False, "angles": [], "summary_fi": "Tiivistelmä.", "quoted_sources": [
    {"organisation": "Fortum", "person_name": "Jukka Lähde", "person_title": "johtaja"}]}
PRICE = {"is_relevant": True, "in_archive": True, "angles": ["spot_market"]}
BROAD = {"is_relevant": False, "in_archive": True, "angles": ["nuclear_power"]}


@pytest.fixture
def newsroom(conn, settings, monkeypatch):
    """add(url, title, answer) stores a new article whose page and model answer are stubbed;
    the prompts the model got are in `asked`."""
    class Newsroom:
        pages: dict = {}
        answers: dict = {}
        asked: list = []
        fetched: list = []
        on_call = staticmethod(lambda title: None)

        def add(self, url, title, answer, byline='<meta name="author" content="Maija Toimittaja">'):
            text = f"{title}. Fortumin johtaja Jukka Lähde kertoo asiasta. " * 6
            self.pages[url] = (f"<html><head><title>{title}</title>{byline}</head><body><article><h1>{title}</h1>"
                               f"<p>{text}</p></article></body></html>")
            self.answers[title] = answer
            outlets = pipeline.Outlets(conn)
            aid = conn.execute("INSERT INTO articles (topic, canonical_url, outlet_id, title, discovered_at, "
                               "discovered_via) VALUES ('electricity_prices', ?, ?, ?, ?, 'rss')",
                               (url, outlets.for_url(url), title, now())).lastrowid
            conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (url, aid))
            return aid

    room = Newsroom()
    room.pages, room.answers, room.asked, room.fetched = {}, {}, [], []

    class FakeNet:
        def __init__(self, settings, ledger): self.ledger = ledger

        def fetch_page(self, url):
            room.fetched.append(url)
            if room.pages[url] is None:
                raise FetchError("down")
            self.ledger.record("firecrawl", "scrape", True, 0.001)
            return Page(url=url, html=room.pages[url], method="firecrawl", status=200)

    class FakeLLM:
        def __init__(self, settings, ledger): self.ledger = ledger

        def json(self, system, user):
            room.asked.append((system, user))
            title = next(t for t in room.answers if f"Title: {t}\n" in user)
            room.on_call(title)
            self.ledger.record("openrouter", "m", True, 0.002)
            return {**ANSWER, **room.answers[title]}

    monkeypatch.setattr(pipeline, "Net", FakeNet)
    monkeypatch.setattr(pipeline, "LLM", FakeLLM)
    return room


def _row(conn, aid):
    return dict(conn.execute("SELECT * FROM articles WHERE id = ?", (aid,)).fetchone())


def _counts(conn):
    return json.loads(conn.execute("SELECT counts FROM runs ORDER BY id DESC LIMIT 1").fetchone()[0])


def _flags(conn, aid):
    a = _row(conn, aid)
    return a["status"], a["in_archive"], a["is_relevant"], json.loads(a["angles"])


def test_articles_are_classified_for_the_archive_and_for_prices(conn, settings, newsroom):
    add = newsroom.add
    fi = add("https://yle.fi/a/74-1", "Loviisan reaktorin vuosihuolto alkoi", BROAD)
    sv = add("https://svenska.yle.fi/a/7-2", "Vindkraften växer i Österbotten", {**BROAD, "angles": ["renewables", "x"]})
    price = add("https://yle.fi/a/74-3", "Reaktorivika nosti sähkön hintaa", PRICE)
    forced = add("https://yle.fi/a/74-4", "Sähkösopimukset halpenivat", {**PRICE, "in_archive": False})
    unrelated = add("https://yle.fi/a/74-5", "Sähköauton akku petti", {"angles": ["nuclear_power"]})
    foreign = add("https://yle.fi/a/74-6", "Ranska rakentaa reaktoreita", {})
    impact = add("https://yle.fi/a/74-7", "Ruotsin reaktori seis, Suomen tuonti väheni", {**BROAD, "angles": []})
    assert cli.job_enrich(conn, settings) == "ok"
    assert _flags(conn, fi) == ("enriched", 1, 0, ["nuclear_power"])
    assert _flags(conn, sv) == ("enriched", 1, 0, ["renewables"])
    assert _flags(conn, price) == ("enriched", 1, 1, ["spot_market"])
    assert _flags(conn, forced) == ("enriched", 1, 1, ["spot_market"])
    assert _flags(conn, unrelated) == _flags(conn, foreign) == ("enriched", 0, 0, [])
    assert _flags(conn, impact) == ("enriched", 1, 0, ["other"])
    assert len(newsroom.asked) == 7   # one call per article
    c = _counts(conn)
    assert (c["relevant"], c["archive_only"], c["unrelated"], c["not_relevant"]) == (2, 3, 2, 5)
    assert cli.job_enrich(conn, settings) == "ok" and len(newsroom.asked) == 7


def test_a_broad_only_article_stores_no_byline_or_quoted_sources(conn, settings, newsroom):
    broad = newsroom.add("https://yle.fi/a/74-1", "Loviisan reaktorin vuosihuolto alkoi", BROAD)
    price = newsroom.add("https://yle.fi/a/74-2", "Sähkön hinta nousi", PRICE)
    assert cli.job_enrich(conn, settings) == "ok"
    a = _row(conn, broad)
    assert (a["byline_raw"], a["competitors_mentioned"], a["summary_fi"]) == (None, '["Fortum"]', "Tiivistelmä.")
    assert _row(conn, price)["competitors_mentioned"] == '["Fortum"]'
    assert [r[0] for r in conn.execute("SELECT article_id FROM pending_bylines")] == [price]
    assert [tuple(r) for r in conn.execute("SELECT article_id, person_name FROM quoted_sources")] == [(price, "Jukka Lähde")]
    rates, = report.authors(conn)
    assert (rates["relevant"], rates["with_byline"], rates["with_person"]) == (1, 1, 1)


def test_an_article_without_a_byline_is_archived(conn, settings, newsroom):
    aid = newsroom.add("https://yle.fi/a/74-1", "Tuulivoima ohitti ydinvoiman", BROAD, byline="")
    assert cli.job_enrich(conn, settings) == "ok"
    assert _flags(conn, aid)[:3] == ("enriched", 1, 0) and _row(conn, aid)["author_source"] == "none"


def test_head_only_outlets_are_classified_from_the_page_head(conn, settings, newsroom):
    outlet = next(o for o in settings.outlets if o.get("ai_restricted") and not o.get("path_prefixes"))
    aid = newsroom.add(f"https://{outlet['domains'][0]}/uutiset/1", "Loviisan reaktorin vuosihuolto alkoi", BROAD)
    assert cli.job_enrich(conn, settings) == "ok"
    (_, user), = newsroom.asked
    assert "Jukka Lähde" not in user and "kertoo asiasta" not in user   # no body text
    assert _flags(conn, aid)[:3] == ("enriched", 1, 0) and _row(conn, aid)["llm_scope"] == "head"


@pytest.mark.parametrize("key", ["is_relevant", "in_archive"])
@pytest.mark.parametrize("value", ["false", "true", 1, 0, None, [], "missing"])
def test_a_classification_that_is_not_a_boolean_is_rejected(settings, key, value):
    answer = {**ANSWER, **PRICE, key: value}
    if value == "missing":
        del answer[key]
    with pytest.raises(ValueError, match=key):
        clean(settings, answer, shown_text="", byline_text="", agency_names=[])


@pytest.mark.parametrize("value, kind", [("Liisa Virtanen liisa@yle.fi", "string"), (["Liisa Virtanen"], "array"),
                                         ({"byline": "Liisa Virtanen"}, "object"), (None, "null"), (1, "number")])
def test_the_stored_error_of_an_invalid_classification_has_no_model_text(conn, settings, newsroom, value, kind):
    aid = newsroom.add("https://yle.fi/a/74-1", "Loviisan reaktorin vuosihuolto alkoi", {**BROAD, "in_archive": value})
    assert cli.job_enrich(conn, settings) == "failed"
    errors = conn.execute("SELECT errors FROM runs ORDER BY id DESC LIMIT 1").fetchone()[0]
    for stored in (_row(conn, aid)["fetch_error"], errors):
        assert "in_archive" in stored and kind in stored
        assert "liisa" not in stored.lower()


def test_an_invalid_classification_is_tried_again_on_the_next_runs(conn, settings, newsroom):
    title = "Loviisan reaktorin vuosihuolto alkoi"
    bad = newsroom.add("https://yle.fi/a/74-1", title, {**BROAD, "in_archive": "true"})
    never = newsroom.add("https://yle.fi/a/74-2", "Tuulivoima kasvoi", {**BROAD, "is_relevant": None})
    newsroom.add("https://yle.fi/a/74-3", "Sähkön hinta nousi", PRICE)
    assert cli.job_enrich(conn, settings) == "ok"
    a = _row(conn, bad)
    assert (a["status"], a["attempts"], a["in_archive"], a["is_relevant"]) == ("failed", 1, 0, None)
    assert "in_archive" in a["fetch_error"]
    assert _counts(conn)["errors"] == 2 and _counts(conn)["cost_failed"] == pytest.approx(0.006)
    newsroom.answers[title] = BROAD
    assert cli.job_enrich(conn, settings) == "ok"
    assert _flags(conn, bad)[:3] == ("enriched", 1, 0)
    for _ in range(3):
        cli.job_enrich(conn, settings)
    assert _row(conn, never)["attempts"] == 3 and newsroom.fetched.count("https://yle.fi/a/74-2") == 3


def test_cost_per_class_is_exact_with_parallel_workers(conn, settings, newsroom):
    together = threading.Barrier(3, timeout=10)   # all three calls are in flight at the same time
    newsroom.on_call = lambda title: together.wait()
    newsroom.add("https://yle.fi/a/74-1", "Sähkön hinta nousi", PRICE)
    newsroom.add("https://yle.fi/a/74-2", "Tuulivoima kasvoi", BROAD)
    newsroom.add("https://yle.fi/a/74-3", "Auton akku petti", {})
    assert cli.job_enrich(conn, settings) == "ok"
    c = _counts(conn)
    assert [c[f"cost_{k}"] for k in ("relevant", "archive_only", "unrelated")] == [pytest.approx(0.003)] * 3
    assert _by_class(conn) == dict.fromkeys(("price", "archive only", "unrelated"), (1, pytest.approx(0.003)))


def test_a_fetch_that_will_be_retried_costs_no_class(conn, settings, newsroom):
    aid = newsroom.add("https://yle.fi/a/74-1", "Tuulivoima kasvoi", BROAD)
    newsroom.pages["https://yle.fi/a/74-1"] = None
    cli.job_enrich(conn, settings)
    assert _row(conn, aid)["status"] == "failed" and newsroom.asked == []
    assert _counts(conn) == {"cost_failed": 0.0, "fetch_retry": 1}
