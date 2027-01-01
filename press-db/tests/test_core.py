import json
from pathlib import Path

import pytest

from press_db import cli, discover, people
from press_db.bylines import is_person_name, parse
from press_db.config import load_settings
from press_db.contacts import pattern_email
from press_db.db import connect, now
from press_db.discover import month_windows, parse_feed, record
from press_db.enrich import clean
from press_db.export import journalists_csv
from press_db.extract import extract
from press_db.match import link_syndication
from press_db.outlets import Outlets, sync
from press_db.text import fold, screen
from press_db.urls import normalize_url

ROOT = Path(__file__).resolve().parents[1]
AGENCIES = ["STT", "Lännen Media", "Helsingin Sanomat", "Kaleva"]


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


@pytest.mark.parametrize("value, stored", [
    ("2026-03-01", "2026-03-01T00:00:00Z"), ("2028-02-29", "2028-02-29T00:00:00Z"),
    ("2026-03-06 00:00:00 +00:00", "2026-03-06T00:00:00Z"), ("2026-03-06T02:00:00+02:00", "2026-03-06T00:00:00Z"),
    ("Fri, 06 Mar 2026 08:00:00 +0200", "2026-03-06T06:00:00Z"), ("2026-03-06 klo 8", "2026-03-06"),
    ("2027-02-30", None), ("2027-02-29", None), ("2027-13-01", None), ("2027-02-30T10:00:00+02:00", None),
    ("2027-02-30 klo 8", None), ("eilen", None), ("", None), (None, None),
])
def test_a_publication_date_that_does_not_exist_is_unknown(value, stored):
    assert discover._date(value) == stored


# -- enrichment validation ---------------------------------------------------------------------
def test_clean_drops_names_not_in_text(settings):
    result = {"is_relevant": True, "in_archive": True, "angles": ["spot_market", "made_up"],
              "summary_fi": "Tiivistelmä.",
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


def _days_ago(days: float) -> str:
    from datetime import UTC, datetime, timedelta

    return (datetime.now(UTC) - timedelta(days=days)).strftime("%Y-%m-%dT%H:%M:%SZ")


def test_export_three_articles_and_suppression(conn, tmp_path):
    jids = set()
    for n in range(3):
        aid, yle = _article(conn, f"https://yle.fi/a/{n}", "yle", title=f"Sähkö {n}",
                            published=_days_ago(10 - n))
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
    assert link_syndication(conn, "electricity_prices", now()) == 1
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


def test_apply_stores_enrichment_and_match_links_authors(conn, settings):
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
    assert cli.job_match(conn, settings) == "ok"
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


# -- review fixes (PR #60) ----------------------------------------------------------------------
def _net(settings, handler):
    import httpx

    from press_db.net import Net, _refuse_internal

    net = Net(settings)
    net.host_intervals, net.interval = {}, 0
    net.order = ["direct"]
    net.client = httpx.Client(transport=httpx.MockTransport(handler), follow_redirects=True,
                              event_hooks={"request": [_refuse_internal]})
    return net


@pytest.fixture
def fake_dns(monkeypatch):
    """Resolve test hosts without the network: *.internal to private addresses, others public."""
    import socket

    table = {"db.internal": "172.18.0.5", "v6.internal": "::1", "mapped.internal": "::ffff:127.0.0.1",
             "meta.internal": "169.254.169.254"}

    def getaddrinfo(host, port, *a, **k):
        ip = table.get(host, "93.184.216.34")
        family = socket.AF_INET6 if ":" in ip else socket.AF_INET
        return [(family, socket.SOCK_STREAM, 6, "", (ip, port))]

    monkeypatch.setattr(socket, "getaddrinfo", getaddrinfo)


@pytest.mark.parametrize("answer, allowed", [
    (lambda request: __import__("httpx").Response(503), False),    # server error: disallow all
    (lambda request: __import__("httpx").Response(404), True),     # no robots.txt: allow all
])
def test_robots_status_codes(settings, fake_dns, answer, allowed):
    net = _net(settings, answer)
    assert net.allowed("https://news.example/a/1") is allowed


def test_robots_unreachable_disallows(settings, fake_dns):
    import httpx

    def handler(request):
        raise httpx.ConnectError("down")

    assert not _net(settings, handler).allowed("https://news.example/a/1")


@pytest.mark.parametrize("host", ["db.internal", "v6.internal", "mapped.internal", "meta.internal"])
def test_redirect_to_internal_address_is_refused(settings, fake_dns, host):
    import httpx

    from press_db.net import RobotsUnavailable, UnsafeDestination

    seen = []

    def handler(request):
        seen.append(request.url.host)
        if request.url.path == "/robots.txt":
            return httpx.Response(404)
        if request.url.host == "news.example":
            return httpx.Response(302, headers={"location": f"http://{host}/admin"})
        return httpx.Response(200, text="secret")

    net = _net(settings, handler)
    # Obeying robots.txt, the internal host's robots.txt is refused first: robots unavailable.
    with pytest.raises(RobotsUnavailable):
        net.get_text("https://news.example/feed.xml")
    with pytest.raises(RobotsUnavailable):
        net.fetch_page("https://news.example/a/1")
    net.obey_robots = False   # without robots.txt the address check itself refuses the hop
    with pytest.raises(UnsafeDestination):
        net.get_text("https://news.example/feed.xml")
    with pytest.raises(UnsafeDestination):
        net.fetch_page("https://news.example/a/1")
    assert host not in seen   # no request ever reached the internal host


def test_redirect_cannot_bypass_robots(settings, fake_dns):
    import httpx

    from press_db.net import RobotsDisallowed

    requested = []

    def handler(request):
        requested.append(request.url.path)
        if request.url.path == "/robots.txt":
            return httpx.Response(200, text="User-agent: *\nDisallow: /private/\n")
        if request.url.path.startswith("/public"):
            return httpx.Response(301, headers={"location": "/private" + request.url.path[len("/public"):]})
        if request.url.path.startswith("/moved"):
            return httpx.Response(302, headers={"location": "/other.xml"})
        return httpx.Response(200, text="<html></html>")

    net = _net(settings, handler)
    with pytest.raises(RobotsDisallowed):
        net.get_text("https://news.example/public/feed.xml")
    with pytest.raises(RobotsDisallowed):
        net.fetch_page("https://news.example/public/a/1")
    assert not [p for p in requested if p.startswith("/private/")]   # never requested by either method
    # Control: an allowed redirect target is fetched.
    assert net.get_text("https://news.example/moved.xml") == "<html></html>"
    assert net.fetch_page("https://news.example/moved/a/2").url == "https://news.example/other.xml"
    assert "/other.xml" in requested


def test_extends_resolves_paths_against_the_declaring_file(tmp_path, monkeypatch):
    import shutil

    monkeypatch.delenv("PRESS_DB_DATABASE", raising=False)
    base, over = tmp_path / "base", tmp_path / "over"
    (base / "topics").mkdir(parents=True)
    over.mkdir()
    shutil.copy(ROOT / "config" / "topics" / "electricity_prices.yaml", base / "topics" / "t.yaml")
    shutil.copy(ROOT / "config" / "outlets.yaml", base / "outlets.yaml")
    shutil.copy(ROOT / "config" / "outlets.yaml", over / "mine.yaml")
    (base / "settings.yaml").write_text((ROOT / "config" / "settings.yaml").read_text()
                                        .replace("database: ../data/press.db", "database: data/base.db")
                                        .replace("topic: topics/electricity_prices.yaml", "topic: topics/t.yaml"))
    (over / "settings.yaml").write_text("extends: ../base/settings.yaml\noutlets: mine.yaml\n")
    s = load_settings(over / "settings.yaml")
    assert s.database == (base / "data" / "base.db").resolve()        # declared in the base file
    assert s.raw["outlets"] == str((over / "mine.yaml").resolve())     # declared in the override
    assert s.topic.key == "electricity_prices"


def test_fold_respects_path_prefixes_and_moves_journalists(conn, settings):
    conn.execute("INSERT INTO outlets (key, name, domains, type, core) VALUES ('yle.fi', 'yle.fi', '[\"yle.fi\"]', 'other', 0)")
    old = conn.execute("SELECT id FROM outlets WHERE key = 'yle.fi'").fetchone()[0]
    a1, _ = _article(conn, "https://yle.fi/a/74-1", "yle")
    a2, _ = _article(conn, "https://yle.fi/a/7-2", "yle")
    a3, _ = _article(conn, "https://yle.fi/a/7-3", "yle")
    conn.execute("UPDATE articles SET outlet_id = ? WHERE id IN (?, ?, ?)", (old, a1, a2, a3))
    [maija] = people.link_authors(conn, a1, old, None, ["Maija Toimittaja"], {}, None)
    [anna] = people.link_authors(conn, a2, old, None, ["Anna Svensson"], {}, None)
    people.link_authors(conn, a3, old, None, ["Anna Svensson"], {}, None)
    people.link_authors(conn, a1, old, None, ["Anna Svensson"], {}, None)
    sync(conn, settings)
    ids = {k: conn.execute("SELECT id FROM outlets WHERE key = ?", (k,)).fetchone()[0] for k in ("yle", "svenska-yle")}
    outlet_of = lambda aid: conn.execute("SELECT outlet_id FROM articles WHERE id = ?", (aid,)).fetchone()[0]
    assert (outlet_of(a1), outlet_of(a2), outlet_of(a3)) == (ids["yle"], ids["svenska-yle"], ids["svenska-yle"])
    primary = lambda jid: conn.execute("SELECT primary_outlet_id FROM journalists WHERE id = ?", (jid,)).fetchone()[0]
    assert primary(maija) == ids["yle"]
    assert primary(anna) == ids["svenska-yle"]   # two of her three articles are Svenska Yle
    assert conn.execute("SELECT COUNT(*) FROM outlets WHERE key = 'yle.fi'").fetchone()[0] == 0


def test_fold_moves_outreach_conversations_with_their_journalist(conn, settings):
    """Greptile #7: a conversation's outlet_id follows its journalist (the weekly one-per-outlet
    rule reads it); a conversation without a journalist (erased) goes to the host's default."""
    conn.execute("INSERT INTO outlets (key, name, domains, type, core) VALUES ('yle.fi', 'yle.fi', '[\"yle.fi\"]', 'other', 0)")
    old = conn.execute("SELECT id FROM outlets WHERE key = 'yle.fi'").fetchone()[0]
    a1, _ = _article(conn, "https://yle.fi/a/7-1", "yle")
    conn.execute("UPDATE articles SET outlet_id = ? WHERE id = ?", (old, a1))
    [anna] = people.link_authors(conn, a1, old, None, ["Anna Svensson"], {}, None)
    for jid, batch in ((anna, "pitch:2026-W49"), (None, "pitch:2026-W48")):
        conn.execute("INSERT INTO outreach_threads (journalist_id, batch_key, kind, recipient_email, outlet_id, opened_at) "
                     "VALUES (?, ?, 'pitch', ?, ?, '2026-12-01T10:00:00Z')", (jid, batch, "a@example.fi" if jid else None, old))
    sync(conn, settings)
    ids = {k: conn.execute("SELECT id FROM outlets WHERE key = ?", (k,)).fetchone()[0] for k in ("yle", "svenska-yle")}
    rows = dict(conn.execute("SELECT batch_key, outlet_id FROM outreach_threads").fetchall())
    assert rows == {"pitch:2026-W49": ids["svenska-yle"], "pitch:2026-W48": ids["yle"]}


def test_promote_retries_failed_links_for_a_weekly_run(conn, settings):
    from press_db.discover import promote
    from press_db.ledger import Ledger

    for n, age in ((1, 5), (2, 12)):
        conn.execute(
            "INSERT INTO discoveries (topic, source, detail, raw_url, title, published_at, found_at, screen, resolve_error) "
            "VALUES ('electricity_prices', 'query', 'q', ?, ?, '2026-11-01T00:00:00Z', ?, 'strong', 'HTTP 429')",
            (f"https://google.com/goto?url={n}", f"Otsikko {n}", _days_ago(age)))

    class FakeNet:
        def resolve_google(self, url):
            return f"https://yle.fi/a/74-{url[-1]}"

    promote(conn, settings, Ledger(conn, "discover", None), FakeNet(), Outlets(conn))
    linked = {r[0]: r[1] for r in conn.execute("SELECT raw_url, article_id FROM discoveries")}
    assert linked["https://google.com/goto?url=1"] is not None     # 5 days old: retried
    assert linked["https://google.com/goto?url=2"] is None         # 12 days old: given up


def test_promote_keeps_identical_wire_copies_of_two_outlets_apart(conn, settings):
    from press_db.discover import promote, record
    from press_db.ledger import Ledger

    for n, outlet in ((1, "Kaleva"), (2, "Ilkka-Pohjalainen"), (3, "Kaleva")):
        record(conn, "electricity_prices", "query", f"q{n}", f"https://google.com/goto?url={n}",
               "Sähkön hinta nousee", "STT:n juttu", "2026-11-01T08:00:00Z", outlet)
    conn.execute("UPDATE discoveries SET screen = 'strong'")
    resolved = []

    class FakeNet:
        def resolve_google(self, url):
            resolved.append(url)
            return {"1": "https://kaleva.fi/a/1", "2": "https://ilkkapohjalainen.fi/a/2"}[url[-1]]

    promote(conn, settings, Ledger(conn, "discover", None), FakeNet(), Outlets(conn))
    ids = {r[0]: r[1] for r in conn.execute("SELECT raw_url, article_id FROM discoveries")}
    assert ids["https://google.com/goto?url=1"] != ids["https://google.com/goto?url=2"]   # two outlets
    assert ids["https://google.com/goto?url=3"] == ids["https://google.com/goto?url=1"]   # same outlet
    assert "https://google.com/goto?url=3" not in resolved


def test_job_with_no_success_fails_and_main_exits_non_zero(conn, settings, monkeypatch):
    from press_db import cli

    def all_failed(conn, settings, ledger):
        ledger.outcome("article", False)
        ledger.outcome("article", False)

    def partly(conn, settings, ledger):
        ledger.outcome("article", False)
        ledger.outcome("article", True)

    monkeypatch.setattr(cli.scoring, "run", partly)
    assert cli.job_freshness(conn, settings) == "ok"
    assert cli.main(["--settings", str(settings.path), "freshness"]) == 0
    monkeypatch.setattr(cli.scoring, "run", all_failed)
    assert cli.job_freshness(conn, settings) == "failed"
    assert conn.execute("SELECT status FROM runs ORDER BY id DESC LIMIT 1").fetchone()[0] == "failed"
    assert cli.main(["--settings", str(settings.path), "freshness"]) == 1


def test_run_all_runs_every_job_then_fails(settings, monkeypatch):
    from press_db import cli

    ran = []

    def boom(conn, settings):
        ran.append("discover")
        raise RuntimeError("discover broke")

    monkeypatch.setattr(cli, "job_discover", boom)
    monkeypatch.setattr(cli, "job_enrich", lambda conn, s, limit=None: ran.append("enrich") or "budget_stopped")
    monkeypatch.setattr(cli, "job_contacts", lambda conn, s: ran.append("contacts") or "ok")
    monkeypatch.setattr(cli, "job_freshness", lambda conn, s: ran.append("freshness") or "ok")
    monkeypatch.setattr(cli, "job_match", lambda conn, s: ran.append("match") or "ok")
    with pytest.raises(RuntimeError):
        cli.main(["--settings", str(settings.path), "run-all"])
    assert ran == ["discover", "enrich", "match", "freshness", "contacts"]
    monkeypatch.setattr(cli, "job_discover", lambda conn, s: "ok")
    assert cli.main(["--settings", str(settings.path), "run-all"]) == 1   # enrich was budget_stopped


def test_fold_into_unenriched_article_keeps_the_enrichment(conn, settings):
    from press_db.extract import Extracted
    from press_db.pipeline import Outcome, apply

    class L:
        def count(self, *a): pass

    survivor, yle = _article(conn, "https://yle.fi/a/74-1", "yle")
    dup, _ = _article(conn, "https://yle.fi/a/74-1-copy", "yle")
    conn.execute("UPDATE articles SET status = 'new' WHERE id IN (?, ?)", (survivor, dup))
    conn.execute("INSERT INTO article_urls (url, article_id) VALUES ('https://yle.fi/a/74-1', ?)", (survivor,))
    conn.execute("INSERT INTO article_urls (url, article_id) VALUES ('https://yle.fi/a/74-1-copy', ?)", (dup,))
    row = dict(conn.execute("SELECT * FROM articles WHERE id = ?", (dup,)).fetchone())
    ext = Extracted(title="Pörssisähkö", people=["Maija Toimittaja"], author_source="jsonld",
                    byline_raw="Maija Toimittaja")
    enriched = {"is_relevant": True, "angles": ["spot_market"], "summary_fi": "x", "quoted_sources": [],
                "competitors_mentioned": [], "mentions_voltikka": False, "byline_people": [], "byline_agencies": []}
    o = Outcome(dup, fetch_method="direct", final_url="https://yle.fi/a/74-1", ext=ext, title="Pörssisähkö",
                published_at="2026-11-01T08:00:00Z", llm_scope="body", enriched=enriched)
    apply(conn, Outlets(conn), row, o, L(), {})
    assert conn.execute("SELECT COUNT(*) FROM articles WHERE id = ?", (dup,)).fetchone()[0] == 0
    a = conn.execute("SELECT status, canonical_url, summary_fi FROM articles WHERE id = ?", (survivor,)).fetchone()
    assert tuple(a) == ("enriched", "https://yle.fi/a/74-1", "x")
    assert cli.job_match(conn, settings) == "ok"
    assert conn.execute("SELECT COUNT(*) FROM article_authors WHERE article_id = ?", (survivor,)).fetchone()[0] == 1
    assert conn.execute("SELECT article_id FROM article_urls WHERE url = 'https://yle.fi/a/74-1-copy'").fetchone()[0] == survivor


def test_export_guards(conn, tmp_path):
    import csv

    # A syndicated copy (lower id) with the same date as the newest story's original: the lower id
    # represents the story, as on the Laravel admin page.
    same = _days_ago(8)
    copy, yle = _article(conn, "https://yle.fi/a/copy", "yle", title="-2 % kopio", published=same)
    aids = []
    for n in range(3):
        aid, yle = _article(conn, f"https://yle.fi/a/{n}", "yle", title=f"-{n} % sähkö",
                            published=same if n == 2 else _days_ago(10 - n))
        aids.append(aid)
        [jid] = people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {}, None)
    conn.execute("UPDATE articles SET syndication_of = ? WHERE id = ?", (aids[2], copy))
    people.link_authors(conn, copy, yle, None, ["Maija Toimittaja"], {}, None)
    conn.execute("UPDATE journalists SET title = '=HYPERLINK(\"x\")' WHERE id = ?", (jid,))
    out = tmp_path / "x.csv"
    assert journalists_csv(conn, str(out)) == 1
    [row] = list(csv.DictReader(out.open()))
    assert row["title"] == "'=HYPERLINK(\"x\")" and row["relevant_articles"] == "3"
    assert row["article_1_title"] == "'-2 % kopio" and row["article_1_url"] == "https://yle.fi/a/copy"
    # A future-dated article does not count towards the window.
    future, yle = _article(conn, "https://yle.fi/a/future", "yle", published=_days_ago(-30))
    people.link_authors(conn, future, yle, None, ["Liisa Virtanen"], {}, None)
    for n in range(2):
        aid, _ = _article(conn, f"https://yle.fi/a/l{n}", "yle", published=_days_ago(20 + n))
        people.link_authors(conn, aid, yle, None, ["Liisa Virtanen"], {}, None)
    assert journalists_csv(conn, str(out)) == 1
    # No stories and an activity filter must not crash.
    people.link_authors(conn, _article(conn, "https://yle.fi/a/old", "yle", published=_days_ago(400))[0],
                        yle, None, ["Pekka Vanha"], {}, None)
    assert journalists_csv(conn, str(out), min_articles=0, active_within_days=90) == 2
    # A suppressed name is never exported, even when its row exists again.
    conn.execute("INSERT INTO suppressed_names (name_hash, reason, added_at) VALUES (?, 'x', ?)",
                 (people.name_hash("Maija Toimittaja"), now()))
    assert journalists_csv(conn, str(out)) == 0


def test_merge_refuses_same_or_missing_ids(conn):
    aid, yle = _article(conn, "https://yle.fi/a/1", "yle")
    [jid] = people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {}, None)
    with pytest.raises(ValueError):
        people.merge(conn, jid, jid)
    with pytest.raises(KeyError):
        people.merge(conn, jid, jid + 999)
    assert conn.execute("SELECT COUNT(*) FROM journalists WHERE id = ?", (jid,)).fetchone()[0] == 1
    assert conn.execute("SELECT COUNT(*) FROM article_authors WHERE journalist_id = ?", (jid,)).fetchone()[0] == 1


def test_delete_redacts_names_with_extra_whitespace(conn):
    aid, yle = _article(conn, "https://yle.fi/a/9", "yle")
    conn.execute("UPDATE articles SET byline_raw = 'Liisa  Virtanen ja Matti Meikäläinen' WHERE id = ?", (aid,))
    [jid] = people.link_authors(conn, aid, yle, None, ["Liisa Virtanen"], {}, "LIISA\nVIRTANEN")
    people.delete(conn, jid, "objection")
    assert conn.execute("SELECT byline_raw FROM articles WHERE id = ?", (aid,)).fetchone()[0] == \
        "[poistettu] ja Matti Meikäläinen"


def test_failed_author_page_keeps_social_contacts(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.ledger import Ledger

    aid, yle = _article(conn, "https://yle.fi/a/74-5", "yle")
    [kept] = people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {"Maija Toimittaja": "https://yle.fi/p/1"}, None)
    [rebuilt] = people.link_authors(conn, aid, yle, None, ["Anna Svensson"], {"Anna Svensson": "https://yle.fi/p/2"}, None)
    for jid, handle in ((kept, "https://x.com/MaijaToimittaja"), (rebuilt, "https://x.com/AnnaSvensson")):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (?, 'social', ?, 'linked_from_outlet', 'https://yle.fi/p', ?)", (jid, handle, now()))

    class FakeNet:
        def __init__(self, *a):
            pass

        def get_text(self, url):
            if url == "https://yle.fi/p/2":
                return "<html>no handles any more</html>"
            raise RuntimeError("HTTP 503")

    monkeypatch.setattr(contacts, "Net", FakeNet)
    contacts.run(conn, settings, Ledger(conn, "contacts", None))
    social = {r[0] for r in conn.execute("SELECT journalist_id FROM contacts WHERE type = 'social'")}
    assert social == {kept}   # the failed fetch keeps Maija's handle; Anna's page was re-read


def test_llm_checks_the_budget_before_every_attempt(conn, settings):
    import httpx

    from press_db.apis import LLM
    from press_db.ledger import BudgetExceeded, Ledger

    calls = []

    def handler(request):
        calls.append(1)
        return httpx.Response(200, json={"choices": [{"message": {"content": "not json"}}], "usage": {"cost": 0.015}})

    settings.env["OPENROUTER_API_KEY"] = "test"
    llm = LLM(settings, Ledger(conn, "fetch_and_enrich", 0.02))
    llm.client = httpx.Client(transport=httpx.MockTransport(handler))
    with pytest.raises(BudgetExceeded):
        llm.json("system", "user")
    assert len(calls) == 1   # the JSON-repair retry is not sent over the cap


# -- review round 2 (PR #60) -------------------------------------------------------------------
def test_robots_unavailable_is_not_an_explicit_disallow(settings, fake_dns):
    import httpx

    from press_db.net import RobotsDisallowed, RobotsUnavailable

    def handler(request):
        if request.url.host == "down.example":
            return httpx.Response(503)
        return httpx.Response(200, text="User-agent: *\nDisallow: /\n")

    net = _net(settings, handler)
    with pytest.raises(RobotsUnavailable):
        net.require_allowed("https://down.example/a/1")
    with pytest.raises(RobotsDisallowed):
        net.require_allowed("https://closed.example/a/1")


def test_ingest_feed_outcomes(conn, settings):
    from press_db.discover import _ingest
    from press_db.ledger import BudgetExceeded, Ledger
    from press_db.net import RobotsDisallowed, RobotsUnavailable

    pages = {
        "https://a.fi/empty.xml": "<rss><channel></channel></rss>",   # valid, no items: success
        "https://a.fi/page.html": "<html><body>not a feed</body></html>",   # unsupported root
        "https://a.fi/broken.xml": "<rss><channel>",                   # parse error
    }

    class FakeNet:
        def get_text(self, url):
            if url == "https://a.fi/disallowed.xml":
                raise RobotsDisallowed(url)
            if url == "https://a.fi/unavailable.xml":
                raise RobotsUnavailable(url)
            if url == "https://a.fi/budget.xml":
                raise BudgetExceeded("cap")
            return pages[url]

    ledger = Ledger(conn, "discover", None)
    for url in ("https://a.fi/empty.xml", "https://a.fi/page.html", "https://a.fi/broken.xml",
                "https://a.fi/disallowed.xml", "https://a.fi/unavailable.xml"):
        _ingest(conn, settings, ledger, FakeNet(), url, "rss", since=None)
    assert ledger.outcomes["feed"] == [1, 3]   # empty ok; HTML, broken XML and unavailable robots fail
    assert ledger.counts["feed_robots_disallowed"] == 1
    with pytest.raises(BudgetExceeded):
        _ingest(conn, settings, ledger, FakeNet(), "https://a.fi/budget.xml", "rss", since=None)


def test_promote_counts_google_links_only_and_keeps_first_failure_time(conn, settings):
    from press_db.discover import promote
    from press_db.ledger import Ledger

    def add(raw, source, found, failed_at=None, error=None):
        conn.execute(
            "INSERT INTO discoveries (topic, source, detail, raw_url, title, published_at, found_at, screen, "
            "resolve_error, resolve_failed_at) VALUES ('electricity_prices', ?, 'd', ?, ?, '2026-11-01T00:00:00Z', ?, "
            "'strong', ?, ?)", (source, raw, raw, found, error, failed_at))

    first_failure = _days_ago(3)
    add("https://yle.fi/a/74-9", "rss", _days_ago(1))
    add("https://google.com/goto?url=late", "query", _days_ago(20), first_failure, "HTTP 429")   # found 20 days ago
    add("https://google.com/goto?url=old", "query", _days_ago(20), _days_ago(12), "HTTP 429")
    add("https://google.com/goto?url=new", "query", _days_ago(1))

    class FakeNet:
        def resolve_google(self, url):
            raise RuntimeError("HTTP 429")

    ledger = Ledger(conn, "discover", None)
    promote(conn, settings, ledger, FakeNet(), Outlets(conn))
    assert ledger.outcomes["google_link"] == [0, 2]   # late and new tried; old given up; rss not counted
    rows = {r["raw_url"]: r for r in conn.execute("SELECT * FROM discoveries")}
    assert rows["https://yle.fi/a/74-9"]["article_id"] is not None
    assert rows["https://google.com/goto?url=late"]["resolve_failed_at"] == first_failure   # never reset
    assert rows["https://google.com/goto?url=new"]["resolve_failed_at"] is not None   # set on first failure


def test_retained_handle_of_another_journalist_blocks_a_new_attribution(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.ledger import Ledger

    aid, yle = _article(conn, "https://yle.fi/a/74-6", "yle")
    [kept] = people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {"Maija Toimittaja": "https://yle.fi/p/1"}, None)
    [other] = people.link_authors(conn, aid, yle, None, ["Maija Toimi"], {"Maija Toimi": "https://yle.fi/p/2"}, None)
    conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                 "VALUES (?, 'social', 'https://x.com/maijatoimi', 'linked_from_outlet', 'https://yle.fi/p/1', ?)",
                 (kept, now()))

    class FakeNet:
        def __init__(self, *a):
            pass

        def get_text(self, url):
            if url == "https://yle.fi/p/2":
                return '<a href="https://x.com/MaijaToimi">x</a>'
            raise RuntimeError("HTTP 503")   # Maija Toimittaja's page fails: her handle is retained

    monkeypatch.setattr(contacts, "Net", FakeNet)
    contacts.run(conn, settings, Ledger(conn, "contacts", None))
    social = {(r[0], r[1]) for r in conn.execute("SELECT journalist_id, value FROM contacts WHERE type = 'social'")}
    assert social == {(kept, "https://x.com/maijatoimi")}   # ambiguous: not given to the other journalist


def test_alias_enrichment_survives_the_survivors_own_later_result(conn):
    from press_db.extract import Extracted
    from press_db.pipeline import Outcome, apply

    class L:
        def count(self, *a): pass

    survivor, yle = _article(conn, "https://yle.fi/a/74-2", "yle")
    alias, _ = _article(conn, "https://yle.fi/a/74-2-alias", "yle")
    conn.execute("UPDATE articles SET status = 'new' WHERE id IN (?, ?)", (survivor, alias))
    for url, aid in (("https://yle.fi/a/74-2", survivor), ("https://yle.fi/a/74-2-alias", alias)):
        conn.execute("INSERT INTO article_urls (url, article_id) VALUES (?, ?)", (url, aid))
    rows = {aid: dict(conn.execute("SELECT * FROM articles WHERE id = ?", (aid,)).fetchone()) for aid in (survivor, alias)}
    enriched = {"is_relevant": True, "angles": ["spot_market"], "summary_fi": "body", "quoted_sources": [],
                "competitors_mentioned": [], "mentions_voltikka": False, "byline_people": [], "byline_agencies": []}
    body = Outcome(alias, fetch_method="direct", final_url="https://yle.fi/a/74-2", ext=Extracted(title="x"),
                   title="x", llm_scope="body", enriched=enriched)
    assert apply(conn, Outlets(conn), rows[alias], body, L(), {})
    state = lambda: tuple(conn.execute("SELECT status, llm_scope, summary_fi, attempts FROM articles WHERE id = ?",
                                       (survivor,)).fetchone())
    after_alias = state()
    assert after_alias[:3] == ("enriched", "body", "body")
    # The survivor's own fetch failed in the same run: no failure update.
    assert apply(conn, Outlets(conn), rows[survivor], Outcome(survivor, retry=True, error="HTTP 500"), L(), {})
    assert state() == after_alias
    # Its own head-only result does not overwrite the body enrichment, but its URL is still linked.
    head = Outcome(survivor, fetch_method="firecrawl", final_url="https://yle.fi/a/74-2?amp", llm_scope="head",
                   ext=Extracted(canonical="https://yle.fi/a/74-2-canonical"),
                   enriched=dict(enriched, summary_fi="head"))
    assert apply(conn, Outlets(conn), rows[survivor], head, L(), {})
    assert state() == after_alias
    assert conn.execute("SELECT article_id FROM article_urls WHERE url = 'https://yle.fi/a/74-2-canonical'").fetchone()[0] == survivor
    # A normal retry of an article not enriched this run still counts as a failure.
    other, _ = _article(conn, "https://yle.fi/a/74-3", "yle")
    conn.execute("UPDATE articles SET status = 'new' WHERE id = ?", (other,))
    row = dict(conn.execute("SELECT * FROM articles WHERE id = ?", (other,)).fetchone())
    assert not apply(conn, Outlets(conn), row, Outcome(other, retry=True, error="HTTP 500"), L(), {})
    assert conn.execute("SELECT status FROM articles WHERE id = ?", (other,)).fetchone()[0] == "failed"


def test_host_fold_is_atomic(conn, settings, monkeypatch):
    conn.execute("INSERT INTO outlets (key, name, domains, type, core) VALUES ('yle.fi', 'yle.fi', '[\"yle.fi\"]', 'other', 0)")
    old = conn.execute("SELECT id FROM outlets WHERE key = 'yle.fi'").fetchone()[0]
    aid, yle = _article(conn, "https://yle.fi/a/74-8", "yle")
    conn.execute("UPDATE articles SET outlet_id = ? WHERE id = ?", (old, aid))
    people.link_authors(conn, aid, yle, None, ["Maija Toimittaja"], {}, None)   # twin at the seed
    [dup] = people.link_authors(conn, aid, old, None, ["Maija Toimittaja"], {}, None)

    def broken(*a, **k):
        raise RuntimeError("merge failed")

    original = people.merge
    monkeypatch.setattr(people, "merge", broken)
    with pytest.raises(RuntimeError):
        sync(conn, settings)
    assert not conn.in_transaction
    assert conn.execute("SELECT outlet_id FROM articles WHERE id = ?", (aid,)).fetchone()[0] == old   # rolled back
    assert conn.execute("SELECT COUNT(*) FROM outlets WHERE id = ?", (old,)).fetchone()[0] == 1
    monkeypatch.setattr(people, "merge", original)
    sync(conn, settings)
    assert conn.execute("SELECT outlet_id FROM articles WHERE id = ?", (aid,)).fetchone()[0] == yle
    assert conn.execute("SELECT COUNT(*) FROM journalists WHERE id = ?", (dup,)).fetchone()[0] == 0   # merged


def test_sitemap_index_is_judged_by_its_children(conn, settings):
    from press_db.discover import _ingest
    from press_db.ledger import Ledger
    from press_db.net import FetchError

    index = ("<sitemapindex xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'>"
             "<sitemap><loc>https://a.fi/child.xml</loc></sitemap></sitemapindex>")

    class FakeNet:
        def get_text(self, url):
            if url == "https://a.fi/child.xml":
                raise FetchError("HTTP 503")
            return index

    ledger = Ledger(conn, "discover", None)
    _ingest(conn, settings, ledger, FakeNet(), "https://a.fi/index.xml", "sitemap", since=None)
    assert ledger.outcomes["feed"] == [0, 1]   # the index itself is no success


def test_merge_keeps_reviews_with_other_journalists_open(conn):
    for jid, name in ((1, "Anna A"), (2, "Anna A"), (3, "Anna A")):
        conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                     "VALUES (?, ?, ?, 1, 'active', '2026-01-01', '2026-01-01')", (jid, name, f"anna a {jid}"))
    conn.execute("INSERT INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at) VALUES (1, 3, 'x', 'now')")
    conn.execute("INSERT INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at) VALUES (2, 3, 'x', 'now')")
    conn.execute("INSERT INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at) VALUES (1, 2, 'x', 'now')")
    people.merge(conn, 1, 2)
    open_reviews = conn.execute("SELECT journalist_id, other_journalist_id FROM journalist_reviews WHERE resolved_at IS NULL").fetchall()
    assert [tuple(r) for r in open_reviews] == [(1, 3)]


def test_suppress_by_name_blocks_the_person(conn, settings):
    from press_db import cli

    assert cli.main(["--settings", str(settings.path), "suppress", "--name", "Liisa Virtanen", "--reason", "erasure replay"]) == 0
    assert conn.execute("SELECT COUNT(*) FROM suppressed_names WHERE name_hash = ?",
                        (people.name_hash("Liisa Virtanen"),)).fetchone()[0] == 1


def test_migration_005_reaches_a_database_already_at_version_4(tmp_path):
    import sqlite3

    from press_db.db import MIGRATIONS, migrate

    path = tmp_path / "old.db"
    old = sqlite3.connect(path, isolation_level=None)
    old.execute("CREATE TABLE schema_version (version INTEGER PRIMARY KEY, applied_at TEXT)")
    for file in sorted(MIGRATIONS.glob("*.sql")):
        version = int(file.name.split("_", 1)[0])
        if version <= 4:
            for statement in file.read_text().split(";\n"):
                if statement.strip():
                    old.execute(statement)
            old.execute("INSERT INTO schema_version VALUES (?, 'x')", (version,))
    migrate(old)
    assert "resolve_failed_at" in {r[1] for r in old.execute("PRAGMA table_info(discoveries)")}


def test_merge_reopens_a_resolved_review_when_the_dropped_one_was_open(conn):
    for jid in (1, 2, 3):
        conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                     "VALUES (?, 'Anna A', ?, 1, 'active', '2026-01-01', '2026-01-01')", (jid, f"anna a {jid}"))
    conn.execute("INSERT INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at, resolved_at) "
                 "VALUES (1, 3, 'x', 'now', 'earlier')")
    conn.execute("INSERT INTO journalist_reviews (journalist_id, other_journalist_id, reason, created_at) VALUES (2, 3, 'x', 'now')")
    people.merge(conn, 1, 2)
    assert conn.execute("SELECT resolved_at FROM journalist_reviews WHERE journalist_id = 1 AND other_journalist_id = 3").fetchone()[0] is None


# -- email verification (VOL-55) ------------------------------------------------------------
def _verifying(settings):
    settings.raw.setdefault("contacts", {})["email_verification"] = {"provider": "bouncer", "recheck_days": 90}
    settings.env["BOUNCER_API_KEY"] = "test-key"
    return settings


def _journalist_with_emails(conn, *emails, status="pattern_generated"):
    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    for e in emails:
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (7, 'email', ?, ?, 'https://x.fi/yhteystiedot', '2026-12-01')", (e, status))


def test_verify_emails_applies_each_bouncer_result(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.apis import Bouncer
    from press_db.ledger import Ledger

    _verifying(settings)
    _journalist_with_emails(conn, "ok@hs.fi", "gone@hs.fi", "all@ts.fi", "risky@yle.fi", "quiet@mt.fi")
    conn.execute("INSERT INTO suppression_list (email, reason, added_at) VALUES ('quiet@mt.fi', 'asked', 'now')")
    answers = {
        "ok@hs.fi": {"status": "deliverable", "reason": "accepted_email", "domain": {"acceptAll": "no"}},
        "gone@hs.fi": {"status": "undeliverable", "reason": "rejected_email", "domain": {"acceptAll": "no"}},
        "all@ts.fi": {"status": "deliverable", "reason": "accepted_email", "domain": {"acceptAll": "yes"}},
        "risky@yle.fi": {"status": "risky", "reason": "low_deliverability", "domain": {"acceptAll": "no"}},
    }
    asked = []
    monkeypatch.setattr(Bouncer, "verify", lambda self, email: asked.append(email) or answers[email])

    contacts.verify_emails(conn, settings, Ledger(conn, "contacts", None))
    status = {r[0]: r[1] for r in conn.execute("SELECT value, status FROM contacts WHERE type = 'email'")}
    assert status == {"ok@hs.fi": "verified", "all@ts.fi": "pattern_generated",
                      "risky@yle.fi": "pattern_generated", "quiet@mt.fi": "pattern_generated"}
    assert "quiet@mt.fi" not in asked   # a suppressed address never goes to the verifier
    checks = {r[0]: r[1] for r in conn.execute("SELECT email, result FROM email_checks")}
    assert checks == {"ok@hs.fi": "valid", "gone@hs.fi": "invalid", "all@ts.fi": "unknown", "risky@yle.fi": "unknown"}

    asked.clear()
    contacts.verify_emails(conn, settings, Ledger(conn, "contacts", None))
    assert asked == []   # checked within recheck_days: not asked again
    assert contacts.known_invalid(conn, settings, "gone@hs.fi")
    assert not contacts.known_invalid(conn, settings, "ok@hs.fi")


def test_verify_emails_stops_when_bouncer_is_unavailable(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.apis import Bouncer, BouncerUnavailable
    from press_db.ledger import Ledger

    _verifying(settings)
    _journalist_with_emails(conn, "a@hs.fi", "b@hs.fi")
    calls = []

    def no_credits(self, email):
        calls.append(email)
        raise BouncerUnavailable("Bouncer HTTP 402")

    monkeypatch.setattr(Bouncer, "verify", no_credits)
    ledger = Ledger(conn, "contacts", None)
    contacts.verify_emails(conn, settings, ledger)
    assert calls == ["a@hs.fi"]   # stops at once, keeps the addresses
    assert conn.execute("SELECT COUNT(*) FROM contacts WHERE type = 'email'").fetchone()[0] == 2
    assert ledger.outcomes["email_check"] == [0, 1]


def test_bouncer_client_records_cost_and_stops_on_402(conn, settings):
    import httpx

    from press_db.apis import Bouncer, BouncerUnavailable
    from press_db.ledger import Ledger

    _verifying(settings)
    ledger = Ledger(conn, "contacts", None)
    b = Bouncer(settings, ledger)
    b.client = httpx.Client(transport=httpx.MockTransport(lambda r: httpx.Response(
        200, json={"status": "deliverable", "domain": {"acceptAll": "no"}})))
    assert b.verify("x@hs.fi")["status"] == "deliverable"
    b.client = httpx.Client(transport=httpx.MockTransport(lambda r: httpx.Response(402, json={})))
    with pytest.raises(BouncerUnavailable):
        b.verify("y@hs.fi")
    ledger.flush()
    costs = [r[0] for r in conn.execute("SELECT cost_usd FROM api_calls WHERE service = 'bouncer' ORDER BY id")]
    assert costs == [0.008, 0.0]


def test_pattern_step_does_not_add_back_a_rejected_address(conn, settings):
    from press_db import contacts

    _verifying(settings)
    contacts.record_check(conn, "liisa.virtanen@hs.fi", "invalid", "undeliverable", "rejected_email", "bouncer")
    assert contacts.known_invalid(conn, settings, "Liisa.Virtanen@hs.fi")
    conn.execute("UPDATE email_checks SET checked_at = '2026-01-01T00:00:00Z'")
    assert not contacts.known_invalid(conn, settings, "liisa.virtanen@hs.fi")   # older than recheck_days


def test_mark_email_and_gdpr_delete(conn, settings):
    from press_db import cli

    _journalist_with_emails(conn, "bounce@hs.fi", "fine@hs.fi")
    assert cli.main(["--settings", str(settings.path), "mark-email", "bounce@hs.fi", "--bounced", "--note", "550", "--apply"]) == 0
    assert cli.main(["--settings", str(settings.path), "mark-email", "fine@hs.fi", "--delivered", "--apply"]) == 0
    assert [tuple(r) for r in conn.execute("SELECT value, status FROM contacts WHERE type = 'email'")] == [("fine@hs.fi", "verified")]
    assert conn.execute("SELECT provider, raw_status FROM email_checks WHERE email = 'bounce@hs.fi'").fetchone()[:] == ("manual", "bounced")
    from press_db import contacts
    own_pattern = conn.execute("SELECT email_pattern FROM outlets WHERE id = 1").fetchone()[0]
    own = contacts.pattern_email(own_pattern, "Liisa Virtanen")
    other = "liisa.virtanen@elsewhere.fi"   # a namesake's address at another outlet: not this person's
    for address in (own, other):
        contacts.record_check(conn, address, "invalid", "undeliverable", None, "bouncer")
    people.delete(conn, 7, "erasure request")
    left = {r[0] for r in conn.execute("SELECT email FROM email_checks")}
    assert left == {other}   # owned checks (bounced page address) and the own-outlet pattern go
    suppressed = {r[0] for r in conn.execute("SELECT email FROM suppression_list")}
    assert {"bounce@hs.fi", "fine@hs.fi"} <= suppressed


def test_a_verified_generated_address_is_still_cleaned_up_when_the_pattern_changes(conn, settings):
    from press_db import contacts

    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    contacts._add(conn, 7, "email", "liisa.virtanen@old.fi", "pattern_generated", "pattern")
    contacts.record_check(conn, "liisa.virtanen@old.fi", "valid", "deliverable", "accepted_email", "bouncer")
    assert conn.execute("SELECT status, origin FROM contacts").fetchone()[:] == ("verified", "pattern_generated")
    # The weekly pattern step for a new outlet: the old generated address goes, verified or not.
    conn.execute("DELETE FROM contacts WHERE journalist_id = 7 AND type = 'email' "
                 "AND origin = 'pattern_generated' AND value != ?", ("liisa.virtanen@new.fi",))
    contacts._add(conn, 7, "email", "liisa.virtanen@new.fi", "pattern_generated", "pattern")
    contacts._promote_generated(conn, 7, "lv@new.fi")   # a page address replaces generated ones too
    assert [r[0] for r in conn.execute("SELECT value FROM contacts")] == []


def test_a_recent_delivered_result_verifies_the_address_when_it_comes_back(conn, settings):
    from press_db import contacts
    from press_db.ledger import Ledger

    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    contacts._add(conn, 7, "email", "liisa.virtanen@hs.fi", "pattern_generated", "pattern")
    contacts.record_check(conn, "liisa.virtanen@hs.fi", "invalid", "bounced", None, "manual")
    contacts.record_check(conn, "liisa.virtanen@hs.fi", "valid", "delivered", None, "manual")
    contacts._add(conn, 7, "email", "liisa.virtanen@hs.fi", "pattern_generated", "pattern")   # next week
    contacts.verify_emails(conn, settings, Ledger(conn, "contacts", None))   # verification off in tests
    assert conn.execute("SELECT status FROM contacts").fetchone()[0] == "verified"
    assert conn.execute("SELECT journalist_id FROM email_check_owners").fetchone()[0] == 7


def test_mark_email_previews_without_apply(conn, settings, capsys):
    from press_db import cli

    _journalist_with_emails(conn, "x@hs.fi")
    assert cli.main(["--settings", str(settings.path), "mark-email", "x@hs.fi", "--bounced"]) == 0
    assert "would record" in capsys.readouterr().out
    assert conn.execute("SELECT COUNT(*) FROM email_checks").fetchone()[0] == 0
    assert conn.execute("SELECT COUNT(*) FROM contacts").fetchone()[0] == 1


def test_shared_address_check_survives_until_its_last_owner_is_deleted(conn, settings):
    from press_db import contacts

    for jid, name in ((7, "Liisa Virtanen"), (8, "Matti Mäki")):
        conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                     "VALUES (?, ?, ?, 1, 'active', '2026-01-01', '2026-01-01')", (jid, name, name.lower()))
        contacts._add(conn, jid, "email", "talous@hs.fi", "found_on_page", "https://hs.fi/yhteystiedot")
    contacts.record_check(conn, "talous@hs.fi", "invalid", "undeliverable", "rejected_email", "bouncer")
    people.delete(conn, 7, "erasure")
    assert conn.execute("SELECT COUNT(*) FROM email_checks").fetchone()[0] == 1   # Matti still owns it
    assert conn.execute("SELECT COUNT(*) FROM suppression_list WHERE email = 'talous@hs.fi'").fetchone()[0] == 1
    people.delete(conn, 8, "erasure")
    assert conn.execute("SELECT COUNT(*) FROM email_checks").fetchone()[0] == 0


def test_accept_all_must_be_a_clear_no(conn):
    from press_db.contacts import bouncer_result

    assert bouncer_result({"status": "deliverable", "domain": {"acceptAll": "no"}}) == "valid"
    assert bouncer_result({"status": "deliverable", "domain": {"acceptAll": "unknown"}}) == "unknown"
    assert bouncer_result({"status": "deliverable"}) == "unknown"


def test_a_contact_added_after_its_check_becomes_an_owner(conn, settings):
    from press_db import contacts

    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    contacts.record_check(conn, "lv@hs.fi", "valid", "delivered", None, "manual")   # before the contact exists
    contacts._add(conn, 7, "email", "lv@hs.fi", "found_on_page", "https://hs.fi/yhteystiedot")
    conn.execute("DELETE FROM contacts")   # later cleanup
    people.delete(conn, 7, "erasure")
    assert conn.execute("SELECT COUNT(*) FROM email_checks").fetchone()[0] == 0
    assert conn.execute("SELECT COUNT(*) FROM suppression_list WHERE email = 'lv@hs.fi'").fetchone()[0] == 1


def test_mark_email_preview_handles_special_characters_in_the_path(tmp_path, settings, monkeypatch):
    from press_db import cli
    from press_db.db import connect

    odd = tmp_path / "press#review.db"
    connect(odd).close()
    monkeypatch.setenv("PRESS_DB_DATABASE", str(odd))
    assert cli.main(["--settings", str(settings.path), "mark-email", "x@hs.fi", "--bounced"]) == 0
    assert not (tmp_path / "press").exists()


def test_unverifiable_domains_are_skipped_but_probed_once_per_window(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.apis import Bouncer
    from press_db.ledger import Ledger

    _verifying(settings)
    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    old = "2026-01-01T00:00:00Z"   # older than the recheck window
    for n in range(5):   # hs.fi: five checks, all unknown → unverifiable
        conn.execute("INSERT INTO email_checks (email, result, raw_status, provider, checked_at) "
                     "VALUES (?, 'unknown', 'risky', 'bouncer', ?)", (f"a{n}@hs.fi", old))
    for n in range(5):   # yle.fi: mostly unknown, but one decided (invalid) → still worth checking
        conn.execute("INSERT INTO email_checks (email, result, raw_status, provider, checked_at) "
                     "VALUES (?, ?, 'x', 'bouncer', ?)", (f"b{n}@yle.fi", "invalid" if n == 0 else "unknown", old))
    for e in ("a1@hs.fi", "a2@hs.fi", "new@hs.fi", "b1@yle.fi", "b2@yle.fi"):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (7, 'email', ?, 'pattern_generated', 'p', '2026-12-01')", (e,))
    asked = []
    monkeypatch.setattr(Bouncer, "verify", lambda self, email: asked.append(email) or
                        {"status": "risky", "domain": {"acceptAll": "no"}})
    ledger = Ledger(conn, "contacts", None)
    contacts.verify_emails(conn, settings, ledger)
    assert asked == ["a1@hs.fi", "b1@yle.fi", "b2@yle.fi"]   # one hs.fi probe, every yle.fi address
    assert ledger.counts["emails_skipped_unverifiable_domain"] == 2

    asked.clear()
    contacts.verify_emails(conn, settings, Ledger(conn, "contacts", None))
    assert asked == []   # the probe refreshed hs.fi inside the window: no more hs.fi checks


def test_a_new_accept_all_domain_stops_after_the_threshold_in_the_same_run(conn, settings, monkeypatch):
    from press_db import contacts
    from press_db.apis import Bouncer
    from press_db.ledger import Ledger

    _verifying(settings)
    conn.execute("INSERT INTO journalists (id, full_name, name_key, primary_outlet_id, status, first_seen, last_seen) "
                 "VALUES (7, 'Liisa Virtanen', 'liisa virtanen', 1, 'active', '2026-01-01', '2026-01-01')")
    for n in range(12):
        conn.execute("INSERT INTO contacts (journalist_id, type, value, status, source_url, collected_at) "
                     "VALUES (7, 'email', ?, 'pattern_generated', 'p', '2026-12-01')", (f"x{n:02d}@new.fi",))
    asked = []
    monkeypatch.setattr(Bouncer, "verify", lambda self, email: asked.append(email) or
                        {"status": "deliverable", "domain": {"acceptAll": "yes"}})
    ledger = Ledger(conn, "contacts", None)
    contacts.verify_emails(conn, settings, ledger)
    assert len(asked) == 5   # the threshold, then the rest of the domain is skipped
    assert ledger.counts["emails_skipped_unverifiable_domain"] == 7


# -- VOL-58 U8: links_voltikka and the alias match ------------------------------------------------
def _linked(body, url="https://www.kaleva.fi/uutiset/1", head=""):
    return extract(_page(head, body), url, AGENCIES).links_voltikka


def test_links_voltikka_reads_hrefs_in_the_content_root():
    text = "<p>" + "Sähkön hinta nousee taas. " * 10 + "</p>"
    assert _linked(f'<article>{text}<a href="https://voltikka.fi/sahkosopimus">vertailu</a></article>')
    assert _linked(f'<article>{text}<a href="https://www.voltikka.fi/x">x</a></article>')        # subdomain
    assert _linked(f'<article>{text}<a href="HTTP://Voltikka.FI./x">x</a></article>')            # case, root dot
    # Relative links resolve against the page URL: ours only on a voltikka.fi page.
    assert _linked(f'<article>{text}<a href="/tilastot">x</a></article>', url="https://voltikka.fi/a/1")
    assert not _linked(f'<article>{text}<a href="/tilastot">x</a></article>')
    # Lookalike hosts, other schemes and plain text are not links to us.
    for href in ("https://voltikka.fi.evil.com/x", "https://notvoltikka.fi/x", "https://evil.com/voltikka.fi",
                 "https://evil.com/?u=https://voltikka.fi", "mailto:info@voltikka.fi", "ftp://voltikka.fi/x"):
        assert not _linked(f'<article>{text}<a href="{href}">x</a></article>'), href
    assert not _linked(f"<article>{text} voltikka.fi</article>")
    # Outside the content root (page chrome, or outside <article>) does not count.
    assert not _linked(f'<article>{text}</article><aside><a href="https://voltikka.fi">x</a></aside>')
    assert not _linked(f'<nav><a href="https://voltikka.fi">x</a></nav><article>{text}</article>')
    assert not _linked(f'<article>{text}</article><div><a href="https://voltikka.fi">x</a></div>')
    assert _linked(f'<div><a href="https://voltikka.fi">x</a></div><p>{text}</p>')   # no <article>: body


def test_clean_keeps_the_alias_match_apart_from_the_model_flag(settings):
    base = {"is_relevant": True, "in_archive": True, "angles": ["spot_market"], "summary_fi": "x",
            "quoted_sources": [],
            "competitors_mentioned": []}
    said = clean(settings, {**base, "mentions_voltikka": True}, shown_text="Sähkön hinta nousee.",
                 byline_text="", agency_names=AGENCIES)
    assert said["mentions_voltikka"] and not said["voltikka_alias_match"]
    named = clean(settings, {**base, "mentions_voltikka": False}, shown_text="Hinnat ovat Voltikka.fi:n mukaan nousussa.",
                  byline_text="", agency_names=AGENCIES)
    assert named["mentions_voltikka"] and named["voltikka_alias_match"]


@pytest.mark.parametrize("text", ["Voltikan mukaan hinnat nousevat.", "Tiedot ovat Voltikasta.",
                                  "Kerroimme Voltikalle."])
def test_an_inflected_voltikka_sets_the_alias_match(settings, text):
    base = {"is_relevant": True, "in_archive": True, "angles": ["spot_market"], "summary_fi": "x",
            "quoted_sources": [],
            "competitors_mentioned": [], "mentions_voltikka": False}
    assert clean(settings, base, shown_text=text, byline_text="", agency_names=AGENCIES)["voltikka_alias_match"]


@pytest.mark.parametrize("scope, links, expected", [("body", True, 1), ("body", False, 0), ("head", True, None)])
def test_apply_stores_links_voltikka_only_for_a_body_read(conn, scope, links, expected):
    from press_db.extract import Extracted
    from press_db.outlets import Outlets
    from press_db.pipeline import Outcome, apply

    class L:
        def count(self, *a): pass

    aid, _ = _article(conn, "https://yle.fi/a/74-78", "yle")
    conn.execute("UPDATE articles SET status = 'new' WHERE id = ?", (aid,))
    row = dict(conn.execute("SELECT * FROM articles WHERE id = ?", (aid,)).fetchone())
    ext = Extracted(canonical="https://yle.fi/a/74-78", title="Pörssisähkö", links_voltikka=links)
    enriched = {"is_relevant": False, "angles": [], "summary_fi": None, "quoted_sources": [],
                "competitors_mentioned": [], "mentions_voltikka": True, "voltikka_alias_match": False,
                "byline_people": [], "byline_agencies": []}
    # head: an ai_restricted outlet or a page without body text; only the page head reached the model.
    apply(conn, Outlets(conn), row, Outcome(aid, fetch_method="direct", ext=ext, title="Pörssisähkö",
                                            llm_scope=scope, enriched=enriched), L(), {})
    a = conn.execute("SELECT links_voltikka, voltikka_alias_match, mentions_voltikka FROM articles WHERE id = ?",
                     (aid,)).fetchone()
    assert tuple(a) == (expected, 0, 1)
