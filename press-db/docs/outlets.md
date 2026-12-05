# Outlet research (2026-12-05)

Checked with curl: robots.txt, RSS, news sitemaps, archive sitemaps, one article's byline markup
and the contact page. `config/outlets.yaml` holds the result; this file keeps the reasons.

## robots.txt

| Outlets | Rule that matters | Pipeline behaviour |
|---|---|---|
| Kauppalehti, Talouselämä, Tekniikka & Talous, Arvopaperi (Alma Talent) | `User-agent: * Disallow: /`; only named search/social/SEO bots allowed; text and data mining reserved (Copyright Act 13 b) | Fetched anyway (`obey_robots: false`, user decision 2026-12-05); `ai_restricted`, head metadata only to the LLM |
| HS, IS, Iltalehti (incl. Uusi Suomi), MTV, HBL, Aamulehti, Satakunnan Kansa, Keskisuomalainen group, Turun Sanomat | Disallow AI agents by name (Claude-User, GPTBot, …); `*` allowed | Fetched as VoltikkaPressBot; `ai_restricted: true`, so only head metadata reaches the LLM |
| Yle, Svenska Yle, Maaseudun Tulevaisuus, Kaleva, Ilkka-Pohjalainen | Block AI training crawlers only | Fetched; body text reaches the LLM |
| Verkkouutiset (added 2026-12-05) | Cloudflare challenge on every direct request, robots.txt included; the real robots.txt (read through Firecrawl) allows us and names no AI agents | Fetched through Firecrawl; body text reaches the LLM; Google discovery only |

## Feeds and backfill sources

| Outlet | Daily | 12-month backfill | Notes |
|---|---|---|---|
| Yle | RSS tuoreimmat + Talous topic feed | none (no sitemap) | Google only |
| Svenska Yle | RSS senaste-nytt | sitemap pages have bare numeric URLs | Google only |
| HS, IS | news sitemap (news:title) | daily sitemaps hold 50 bare URLs | Google only |
| Iltalehti | — | monthly sitemaps `/sitemap/iltalehti/{yyyymm}.xml`, ~5,000 URLs/month with image captions | captions are the only text to filter on |
| MTV Uutiset | news sitemap | none for news | Google only |
| HBL | — | no sitemap | Google only |
| Maaseudun Tulevaisuus | RSS (with author) + news sitemap | `sitemap-uutiset.xml`: 4,000 newest with titles (rolling, back to 2025-12-20 on 2026-12-05) | capture early: the oldest weeks drop out daily |
| Aamulehti, Satakunnan Kansa | RSS + news sitemap | daily sitemaps capped at 50 bare URLs | Google only |
| Turun Sanomat | RSS + news sitemap | monthly `sitemap_{yyyy}_{m}.xml` with tags, but Feb–Nov 2026 return 404; `sitemap_latest.xml` = 30 days | gap in the middle of the year |
| Kaleva, Ilkka-Pohjalainen | RSS + news sitemap | yearly `articles-{yyyy}.xml` with readable slugs | best archives; pohjalainen.fi redirects to ilkkapohjalainen.fi |
| Keskisuomalainen, Savon Sanomat, ESS, Karjalainen | RSS (30 items, no description) | none; `/aihe/` pages 403, search disallowed | forward collection + Google only; one story has the same numeric id on all four domains |

## Byline markup

| Platform | Where the author is |
|---|---|
| Yle / Svenska Yle | JSON-LD Person list with author-page URL (`yle.fi/p/56-…`) |
| Maaseudun Tulevaisuus | JSON-LD Person with givenName/familyName only; `article:author` meta; STT as a Person named "STT" |
| Sanoma (Aamulehti, SK) | JSON-LD Person; `.article-byline` |
| Kaleva Media | JSON-LD list mixing Person and Organization "STT"; `.article__byline-author-name` |
| Turun Sanomat | JSON-LD Person + `article:author` |
| Keskisuomalainen group | no JSON-LD author; `article:author` meta; `.diks-byline__author` |

## Email patterns

All `{first}.{last}@`, with Finnish letters folded to ASCII:

| Outlet | Domain | Source |
|---|---|---|
| HS | hs.fi | https://www.hs.fi/yhteystiedot/ |
| Yle, Svenska Yle | yle.fi | https://yle.fi/uutiset/yhteystiedot |
| Maaseudun Tulevaisuus | mt.fi | https://viestimedia.fi/yhteystiedot/mt/toimitus/ |
| Aamulehti | aamulehti.fi | https://www.aamulehti.fi/info/art-2000007612516.html |
| Satakunnan Kansa | sanoma.com | https://www.satakunnankansa.fi/info/art-2000007614648.html |
| Turun Sanomat | ts.fi | https://www.ts.fi/yhteystiedot/ |
| Kaleva | kaleva.fi | https://asiakaspalvelu.kalevamedia.fi/kaleva/yhteystiedot/ |
| Ilkka-Pohjalainen | ilkkapohjalainen.fi | https://asiakaspalvelu.kalevamedia.fi/ilkkapohjalainen/yhteystiedot/ |
| Iltalehti | iltalehti.fi | https://www.iltalehti.fi/info |
| Ilta-Sanomat | iltasanomat.fi | contact page, quoted to VOL-51 on 2026-12-05 |
| MTV Uutiset | mtv.fi | contact page, quoted to VOL-51 on 2026-12-05 |
| HBL | bonniernews.fi | contact page (`fornamn.efternamn@bonniernews.fi`), quoted to VOL-51 on 2026-12-05 |
| Keskisuomalainen | keskisuomalainen.fi | contact page, quoted to VOL-51 on 2026-12-05 |
| Kauppalehti, Talouselämä, Tekniikka & Talous, Arvopaperi | almamedia.fi | each homepage footer lists editors as `etunimi.sukunimi@almamedia.fi` (20–44 addresses per site) |

No pattern: Uusi Suomi, Savon Sanomat, ESS and Karjalainen (their `oma.media.fi` contact pages return 403). The IS, MTV and
Keskisuomalainen contact pages render with JavaScript, so a plain fetch does not show the format.
Named journalists with addresses or phones: ts.fi/yhteystiedot, Ilkka-Pohjalainen and MT staff
pages.
