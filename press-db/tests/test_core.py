import json
from pathlib import Path

import pytest

from press_db import people
from press_db.bylines import is_person_name, parse
from press_db.config import load_settings
from press_db.contacts import pattern_email
from press_db.db import connect, now
from press_db.discover import month_windows, parse_feed, record
from press_db.enrich import clean
from press_db.export import journalists_csv
from press_db.extract import extract
from press_db.outlets import Outlets, sync
from press_db.pipeline import link_syndication
from press_db.text import fold, screen
from press_db.urls import normalize_url

ROOT = Path(__file__).resolve().parents[1]
AGENCIES = ["STT", "Lännen Media", "Helsingin Sanomat", "Kaleva"]


@pytest.fixture
def settings(tmp_path):
    cfg = tmp_path / "settings.yaml"
    cfg.write_text(
        f"extends: {ROOT / 'config' / 'settings.yaml'}\n"
        f"database: {tmp_path / 'test.db'}\n"
        f"topic: {ROOT / 'config' / 'topics' / 'electricity_prices.yaml'}\n"
        f"outlets: {ROOT / 'config' / 'outlets.yaml'}\n")
    return load_settings(cfg)


@pytest.fixture
def conn(settings):
    c = connect(settings.database)
    sync(c, settings)
    return c


# -- URLs and text ------------------------------------------------------------------------
def test_normalize_url_strips_tracking_amp_and_www():
    assert normalize_url("http://www.Kaleva.fi/sahkon-hinta/123/amp/?utm_source=x#top") == "https://kaleva.fi/sahkon-hinta/123"
    assert normalize_url("https://m.iltalehti.fi/a/abc/") == "https://iltalehti.fi/a/abc"


def test_outlet_lookup_uses_path_prefixes(conn):
    outlets = Outlets(conn)
    key = lambda url: outlets.get(outlets.for_url(url))["key"]
    assert key("https://yle.fi/a/74-20260762") == "yle"
    assert key("https://yle.fi/a/7-10109104") == "svenska-yle"
    assert key("https://www.iltalehti.fi/uusisuomi/a/x") == "uusisuomi"
    assert key("https://www.iltalehti.fi/kotimaa/a/x") == "iltalehti"
    assert key("https://pohjalainen.fi/x/1") == "ilkkapohjalainen"
    assert key("https://example.org/news/1") == "example.org"   # unknown host becomes a non-core outlet


def test_keyword_screen_matches_titles_and_slugs(settings):
    t = settings.topic
    assert screen("Pörssisähkön hinta nousee huomenna", t.strong, t.weak) == "strong"
    assert screen("/porssisahkon-hinta-nousee-maanantaina/13735678", t.strong, t.weak) == "strong"
    assert screen("Sähköauton lataus talvella", t.strong, t.weak) == "weak"
    assert screen("Jääkiekko: Kärpät voitti", t.strong, t.weak) is None
    assert fold("Sähkön hinta – äö") == "sahkon hinta ao"


def test_month_windows_cover_twelve_months():
    from datetime import date

    w = month_windows(12, date(2026, 12, 5))
    assert w[0] == ("2026-12", "cdr:1,cd_min:12/1/2026,cd_max:12/5/2026")
    assert w[-1] == ("2026-01", "cdr:1,cd_min:1/1/2026,cd_max:1/31/2026")


# -- bylines -------------------------------------------------------------------------------
def test_byline_splits_people_and_agencies():
    b = parse("Matti Meikäläinen ja Liisa Virtanen, STT", AGENCIES)
    assert b.people == ["Matti Meikäläinen", "Liisa Virtanen"]
    assert b.agencies == ["STT"]
    b = parse("Teksti: Anna-Liisa Ström Kuvat: Pekka Kuvaaja", AGENCIES)
    assert b.people == ["Anna-Liisa Ström"]
    assert parse("Lännen Media", AGENCIES).agencies == ["Lännen Media"]
    assert parse(" ESS", AGENCIES).agencies == ["ESS"]
    b = parse("Anni Lassila HS", AGENCIES)
    assert b.people == ["Anni Lassila"] and b.agencies == ["HS"]
    assert parse("MTV UUTISET – STT", AGENCIES + ["MTV Uutiset"]).agencies == ["MTV Uutiset", "STT"]
    assert parse("Anna-Liisa Ström", AGENCIES).people == ["Anna-Liisa Ström"]


def test_person_name_validation():
    assert is_person_name("Henna Lääveri")
    assert is_person_name("Johan von Essen")
    assert not is_person_name("Helsinki")
    assert not is_person_name("SÄHKÖN HINTA")
    assert not is_person_name("päivitetty 12.3.2026")
    assert not is_person_name("Cedar News Editorial Team")


# -- extraction ----------------------------------------------------------------------------
def _page(head="", body=""):
    return f"<html><head>{head}</head><body>{body}</body></html>"


def test_extract_jsonld_person_list_and_author_url():
    ld = {"@context": "https://schema.org", "@graph": [{"@type": "NewsArticle", "headline": "Sähkön hinta",
          "datePublished": "2026-03-05T08:00:00+02:00",
          "author": [{"@type": "Person", "name": "Maija Toimittaja", "url": "https://yle.fi/p/56-1"},
                     {"@type": "Organization", "name": "STT"}]}]}
    html = _page(f'<script type="application/ld+json">{json.dumps(ld)}</script><link rel="canonical" href="https://yle.fi/a/74-1">')
    e = extract(html, "https://yle.fi/a/74-1?x=1", AGENCIES)
    assert e.people == ["Maija Toimittaja"] and e.agencies == ["STT"]
    assert e.author_source == "jsonld"
    assert e.author_urls == {"Maija Toimittaja": "https://yle.fi/p/56-1"}
    assert e.canonical == "https://yle.fi/a/74-1"


def test_extract_given_family_name_and_meta_fallback():
    ld = {"@type": "NewsArticle", "author": [{"@type": "Person", "givenName": "Henna", "familyName": "Lääveri"}]}
    e = extract(_page(f'<script type="application/ld+json">{json.dumps(ld)}</script>'), "https://mt.fi/x", AGENCIES)
    assert e.people == ["Henna Lääveri"]
    e = extract(_page('<meta property="article:author" content="Sanna Voltti">'), "https://ksml.fi/x", AGENCIES)
    assert e.people == ["Sanna Voltti"] and e.author_source == "meta"


def test_extract_byline_selector_and_publisher_as_author():
    ld = {"@type": "NewsArticle", "author": {"@type": "Organization", "name": "Helsingin Sanomat"}}
    html = _page(f'<script type="application/ld+json">{json.dumps(ld)}</script>',
                 '<div class="article-byline">Sami Noponen</div><p>Teksti</p>')
    e = extract(html, "https://aamulehti.fi/x", AGENCIES, byline_selector=".article-byline")
    assert e.people == ["Sami Noponen"]
    assert e.author_source == "html"


def test_extract_no_author_is_none():
    e = extract(_page("", "<p>Ei tekijää.</p>"), "https://x.fi/a", AGENCIES)
    assert e.people == [] and e.author_source == "none"


# -- feeds ---------------------------------------------------------------------------------
def test_parse_rss_and_news_sitemap():
    rss = """<rss><channel><item><title>Sähkön hinta nousee</title><link>https://a.fi/1</link>
             <description>Pörssisähkö</description><pubDate>Fri, 05 Dec 2026 08:00:00 +0200</pubDate></item></channel></rss>"""
    items = parse_feed(rss)
    assert items[0]["url"] == "https://a.fi/1" and items[0]["published"] == "2026-12-05T06:00:00Z"
    sm = """<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">
            <url><loc>https://mt.fi/uutiset/1</loc><news:news><news:title>Pörssisähkö on kallista</news:title>
            <news:publication_date>2026-03-01</news:publication_date></news:news></url></urlset>"""
    items = parse_feed(sm)
    assert items[0]["title"] == "Pörssisähkö on kallista" and items[0]["published"] == "2026-03-01T00:00:00Z"


# -- enrichment validation ---------------------------------------------------------------------
def test_clean_drops_names_not_in_text(settings):
    result = {"is_relevant": True, "angles": ["spot_market", "made_up"], "summary_fi": "Tiivistelmä.",
              "quoted_sources": [{"organisation": "Fingrid", "person_name": "Keksitty Henkilö", "person_title": "x"},
                                 {"organisation": None, "person_name": "Jukka Ruusunen", "person_title": "toimitusjohtaja"}],
              "competitors_mentioned": ["Fortum", "Unknown Co"], "mentions_voltikka": False,
              "byline_names": ["Maija Toimittaja", "Ei Ole"]}
    text = "MAIJA TOIMITTAJA\nFingridin toimitusjohtaja Jukka Ruusunen kertoo... Helenin hinnat."
    out = clean(settings, result, shown_text=text, byline_text=text, agency_names=AGENCIES)
    assert out["angles"] == ["spot_market"]
    assert out["quoted_sources"] == [{"organisation": "Fingrid", "person_name": None, "person_title": None},
                                     {"organisation": None, "person_name": "Jukka Ruusunen", "person_title": "toimitusjohtaja"}]
    assert out["competitors_mentioned"] == ["Helen"]   # Fortum is not in the text
    assert out["byline_people"] == ["Maija Toimittaja"]   # "Ei Ole" is not in the byline text


# -- journalists, GDPR, export -------------------------------------------------------------------
def _article(conn, url, outlet_key, title="Sähkön hinta", published="2026-11-01T08:00:00Z", relevant=1):
    outlet_id = conn.execute("SELECT id FROM outlets WHERE key = ?", (outlet_key,)).fetchone()[0]
    aid = conn.execute(
        "INSERT INTO articles (topic, canonical_url, outlet_id, title, published_at, discovered_at, discovered_via, "
        "status, is_relevant, angles) VALUES ('electricity_prices', ?, ?, ?, ?, ?, 'query', 'enriched', ?, '[\"spot_market\"]')",
        (url, outlet_id, title, published, now(), relevant)).lastrowid
    return aid, outlet_id


def test_same_name_other_outlet_is_flagged_not_merged(conn):
    a1, yle = _article(conn, "https://yle.fi/a/1", "yle")
    a2, hs = _article(conn, "https://hs.fi/a/2", "hs")
    a3, kaleva = _article(conn, "https://kaleva.fi/x/3", "kaleva")
    a4, ilkka = _article(conn, "https://ilkkapohjalainen.fi/x/3", "ilkkapohjalainen")
    [j1] = people.link_authors(conn, a1, yle, None, ["Matti Meikäläinen"], {}, None)
    [j2] = people.link_authors(conn, a2, hs, None, ["Matti Meikäläinen"], {}, None)
    assert j1 != j2
    assert conn.execute("SELECT status FROM journalists WHERE id = ?", (j2,)).fetchone()[0] == "possible_move"
    assert conn.execute("SELECT COUNT(*) FROM journalist_reviews").fetchone()[0] == 1
    # Same owner group (Kaleva Media): treated as the same person, no review flag.
    [j3] = people.link_authors(conn, a3, kaleva, None, ["Rainer Kinisjärvi"], {}, None)
    [j4] = people.link_authors(conn, a4, ilkka, None, ["Rainer Kinisjärvi"], {}, None)
    assert j3 == j4


def test_delete_anonymises_and_suppresses(conn):
    aid, yle = _article(conn, "https://yle.fi/a/9", "yle")
    conn.execute("UPDATE articles SET byline_raw = 'Liisa Virtanen, Matti Meikäläinen' WHERE id = ?", (aid,))
    [jid, other] = people.link_authors(conn, aid, yle, None, ["Liisa Virtanen", "Matti Meikäläinen"], {},
                                       "Liisa Virtanen, Matti Meikäläinen")
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', 'liisa.virtanen@yle.fi', 'pattern_generated', 'https://yle.fi', ?)", (jid, now()))
    people.delete(conn, jid, "objection")
    assert conn.execute("SELECT COUNT(*) FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == 0
    assert conn.execute("SELECT COUNT(*) FROM contacts WHERE journalist_id = ?", (jid,)).fetchone()[0] == 0
    a = conn.execute("SELECT byline_raw, anonymised FROM articles WHERE id = ?", (aid,)).fetchone()
    assert a["anonymised"] == 1 and "Liisa" not in a["byline_raw"] and "Matti Meikäläinen" in a["byline_raw"]
    assert "Liisa" not in conn.execute("SELECT byline_raw FROM article_authors WHERE journalist_id = ?", (other,)).fetchone()[0]
    assert conn.execute("SELECT COUNT(*) FROM suppression_list").fetchone()[0] == 1
    # A later byline does not recreate the deleted person.
    aid2, _ = _article(conn, "https://yle.fi/a/10", "yle")
    assert people.link_authors(conn, aid2, yle, None, ["Liisa Virtanen"], {}, None) == []


def test_export_three_articles_and_suppression(conn, tmp_path):
    jids = set()
    for n in range(3):
        aid, yle = _article(conn, f"https://yle.fi/a/{n}", "yle", title=f"Sähkö {n}",
                            published=f"2026-11-0{n + 1}T08:00:00Z")
        jids |= set(people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {}, None))
    [jid] = jids
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'email', 'maija.toimittaja@yle.fi', 'pattern_generated', 'https://yle.fi/uutiset/yhteystiedot', ?)",
                 (jid, now()))
    out = tmp_path / "x.csv"
    assert journalists_csv(conn, str(out)) == 1
    text = out.read_text()
    assert "maija.toimittaja@yle.fi" in text and "https://yle.fi/a/2" in text
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES ('maija.toimittaja@yle.fi', 'x', ?)", (now(),))
    assert journalists_csv(conn, str(out)) == 0


def test_pattern_email_folds_finnish_letters():
    assert pattern_email("{first}.{last}@yle.fi", "Jääskeläinen Åsa") == "jaaskelainen.asa@yle.fi"
    assert pattern_email("{first}.{last}@hs.fi", "Anna-Liisa Mäki Öhman") == "anna-liisa.ohman@hs.fi"
    assert pattern_email("{first}.{last}@hs.fi", "J. Virtanen") is None


def test_syndicated_copies_link_to_one_story(conn):
    a1, ksml = _article(conn, "https://ksml.fi/u/1", "keskisuomalainen", title="Pörssisähkö kallistuu huomenna rajusti")
    a2, ess = _article(conn, "https://ess.fi/u/1", "ess", title="Pörssisähkö kallistuu huomenna rajusti!")
    for aid in (a1, a2):
        conn.execute("UPDATE articles SET agency_bylines = '[\"STT\"]' WHERE id = ?", (aid,))
    assert link_syndication(conn, "electricity_prices") == 1
    assert conn.execute("SELECT syndication_of FROM articles WHERE id = ?", (a2,)).fetchone()[0] == a1


def test_record_is_idempotent(conn):
    assert record(conn, "t", "rss", "feed", "https://a.fi/1", "x", None, None)
    assert not record(conn, "t", "rss", "feed", "https://a.fi/1", "x", None, None)


def test_content_types(settings):
    from press_db.pipeline import classify

    types = settings.get("content_types")
    assert classify(types, "Lukijalta: Sähköön on oikeus", "https://mt.fi/uutiset/1") == "reader"
    assert classify(types, "Otsikko", "https://hs.fi/mielipide/art-1.html") == "reader"
    assert classify(types, "Otsikko", "https://puheenvuoro.iltalehti.fi/x/y") == "reader"
    assert classify(types, "Kaupallinen yhteistyö Sähkövertailu: x", "https://iltalehti.fi/rahavinkit/a/1") == "sponsored"
    assert classify(types, "Päivän lehti 12.1.2026", "https://hs.fi/paivanlehti/12012026") == "epaper"
    assert classify(types, "x", "https://areena.yle.fi/1-77139355") == "broadcast_clip"
    assert classify(types, "Pörssisähkö kallistuu", "https://yle.fi/a/74-1") == "article"


def test_google_goto_follows_redirect_and_interstitial(settings):
    import httpx

    from press_db.net import Net

    def handler(request):
        if request.url.path == "/goto" and "first" in str(request.url):
            html = "<script>var delayMillis=10;var redirectUrl='/goto?url\\x3dsecond';</script>"
            return httpx.Response(200, text=html)
        if request.url.path == "/goto":
            return httpx.Response(302, headers={"location": "https://www.kaleva.fi/x/1"})
        return httpx.Response(404)

    net = Net(settings)
    net.host_intervals = {"www.google.com": 0}
    client = httpx.Client(transport=httpx.MockTransport(handler))
    assert net._follow_google("https://www.google.com/goto?url=first", client) == "https://www.kaleva.fi/x/1"


def test_apply_stores_enrichment_and_links_authors(conn):
    from press_db.extract import Extracted
    from press_db.outlets import Outlets
    from press_db.pipeline import Outcome, apply

    class L:
        def count(self, *a): pass

    aid, yle = _article(conn, "https://yle.fi/a/74-77", "yle")
    conn.execute("UPDATE articles SET status = 'new' WHERE id = ?", (aid,))
    row = dict(conn.execute("SELECT * FROM articles WHERE id = ?", (aid,)).fetchone())
    ext = Extracted(canonical="https://yle.fi/a/74-77", title="Pörssisähkö", people=["Maija Toimittaja"],
                    author_source="jsonld", byline_raw="Maija Toimittaja")
    enriched = {"is_relevant": True, "angles": ["spot_market"], "summary_fi": "x", "quoted_sources": [],
                "competitors_mentioned": [], "mentions_voltikka": False, "byline_people": [], "byline_agencies": []}
    o = Outcome(aid, fetch_method="direct", final_url="https://yle.fi/a/74-77", ext=ext, title="Pörssisähkö",
                published_at="2026-11-01T08:00:00Z", llm_scope="body", enriched=enriched)
    apply(conn, Outlets(conn), row, o, L(), {})
    a = conn.execute("SELECT status, content_type, author_source FROM articles WHERE id = ?", (aid,)).fetchone()
    assert tuple(a) == ("enriched", "article", "jsonld")
    assert conn.execute("SELECT COUNT(*) FROM article_authors WHERE article_id = ?", (aid,)).fetchone()[0] == 1


def test_social_handle_must_match_the_name():
    from press_db.contacts import handle_matches_name

    assert handle_matches_name("bsky.app/profile/niklasf.eurosky.social", "Niklas Forsström")
    assert handle_matches_name("x.com/HennaLaaveri", "Henna Lääveri")
    assert not handle_matches_name("x.com/cedar_news", "Matti Meikäläinen")


def test_google_goto_gives_up_on_long_delay(settings):
    import httpx

    from press_db.net import FetchError, Net

    html = "<script>var delayMillis=600000;var redirectUrl='/goto?url\\x3dsecond';</script>"
    net = Net(settings)
    net.host_intervals = {"www.google.com": 0}
    client = httpx.Client(transport=httpx.MockTransport(lambda r: httpx.Response(200, text=html)))
    with pytest.raises(FetchError):
        net._follow_google("https://www.google.com/goto?url=first", client)


def test_guest_column_detected_from_og_title(settings):
    e = extract(_page('<meta property="og:title" content="Vieraskynä | Sähkön hinta">'
                      '<script type="application/ld+json">{"@type":"NewsArticle","headline":"Sähkön hinta"}</script>'),
                "https://hs.fi/nakemys/art-1.html", AGENCIES)
    assert e.title == "Sähkön hinta" and "Vieraskynä | Sähkön hinta" in e.alt_titles
    from press_db.pipeline import classify

    types = settings.get("content_types")
    assert any(classify(types, t, "https://hs.fi/nakemys/art-1.html") == "reader" for t in e.alt_titles)


def test_robots_exempt_outlets_are_fetched_others_still_obey(settings):
    import httpx

    from press_db.net import Net

    net = Net(settings)
    net.host_intervals = {}
    net.interval = 0
    net.client = httpx.Client(transport=httpx.MockTransport(
        lambda request: httpx.Response(200, text="User-agent: *\nDisallow: /\n")))
    assert net.allowed("https://www.kauppalehti.fi/uutiset/a/1")       # obey_robots: false in outlets.yaml
    assert not net.allowed("https://www.hs.fi/talous/art-1.html")      # still obeys robots.txt


def test_sync_folds_a_host_outlet_into_a_new_seed(conn, settings):
    conn.execute("INSERT INTO outlets (key, name, domains, type, core) VALUES ('example-news.fi', 'example-news.fi', '[\"example-news.fi\"]', 'other', 0)")
    old = conn.execute("SELECT id FROM outlets WHERE key = 'example-news.fi'").fetchone()[0]
    conn.execute("INSERT INTO articles (topic, canonical_url, title, outlet_id, status, discovered_at, discovered_via) VALUES ('t', 'https://example-news.fi/a/1', 'x', ?, 'enriched', '2026-12-01', 'query')", (old,))
    settings.outlets.append({"key": "examplenews", "name": "Example News", "domains": ["example-news.fi"]})
    sync(conn, settings)
    seed = conn.execute("SELECT id FROM outlets WHERE key = 'examplenews'").fetchone()[0]
    assert conn.execute("SELECT outlet_id FROM articles WHERE canonical_url = 'https://example-news.fi/a/1'").fetchone()[0] == seed
    assert conn.execute("SELECT COUNT(*) FROM outlets WHERE key = 'example-news.fi'").fetchone()[0] == 0
