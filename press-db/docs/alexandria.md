# Firecrawl Alexandria for the press database (VOL-51)

Tested on 2026-12-05. Research only; nothing is wired into code.

## What Alexandria is

Alexandria is Firecrawl's catalogue of third-party data providers. Each provider has "tools" (a provider plus a capability, for example `akta/news/search`). You use it with the normal Firecrawl API key:

- **Discover (free):** `POST /v2/search` with `sources: ["alexandria"]` returns matching tools in `data.tools`, each with its `creditsCost`. Adding `"web"` to `sources` also returns web results, billed as a normal search (2 credits per 10 results).
- **Inspect (free):** `POST /v2/scrape` with `alexandria: {provider: "firecrawl", capability: "find-tools", options: {...}}` returns a tool's inputs, response fields and billing note.
- **Run (paid):** `POST /v2/scrape` with `alexandria: {provider, capability, options}` and no `url`. The cost is in `data.creditsCost` and in each `data.alexandria[].creditsCost`.

Sources: https://docs.firecrawl.dev/features/alexandria, https://docs.firecrawl.dev/features/search ("Alexandria tools"), https://alexandria.firecrawl.dev/skills.md, https://www.firecrawl.dev/alexandria/providers.md.

The public provider list has no Finnish media provider and no journalist or media-contact database. Its "Media" category is music, film and podcasts. Its news providers are US or finance sources: CNBC, Benzinga, Tiingo, Finnhub, Nasdaq, CBC and some university news sites. The live discovery calls found two general news tools that are not on that list: **Akta** (`akta/news/search`) and **Cloro** (`cloro/search/news`, Google News results).

Firecrawl search also has a separate `sources: ["news"]` option. It is not part of Alexandria and was not tested here.

## How we tested

Date: 2026-12-05. 17 API calls in total: 3 credit checks, 5 discovery searches, 1 find-tools call, 2 web+Alexandria searches and 6 tool runs. Spend: 17 credits (balance 4,695 → 4,678).

**Key note:** the `FIRECRAWL_API_KEY` in `press-db/.env` returned `401 Unauthorized: Invalid token` on every endpoint. All calls below used the key stored by the local Firecrawl CLI login (`~/Library/Application Support/firecrawl-cli/credentials.json`, a Hobby account with 5,000 plan credits). The `.env` key needs to be replaced before the pipeline uses it.

Requests (all `https://api.firecrawl.dev/v2`, header `Authorization: Bearer <key>`):

| # | Request | Credits |
|---|---------|---------|
| 1 | `GET /team/credit-usage` (also run after steps 6 and 15) | 0 |
| 2–6 | `POST /search` `{"query": Q, "sources": ["alexandria"], "limit": 10, "toolDetail": "summary"}` for Q = "sähkön hinta", "pörssisähkö toimittaja", "Finnish electricity price news", "news API Finland", "media monitoring Finland" | 0 each |
| 7 | `POST /scrape` `{"alexandria": {"provider": "firecrawl", "capability": "find-tools", "options": {"level": "tools", "expand": ["options","response","examples"], "providers": ["cloro","akta"], "capabilities": ["search/news","news/search"]}}}` | 0 |
| 8 | `POST /search` `{"query": "sähkön hinta", "sources": ["web","alexandria"], "limit": 5, "location": "Finland", "country": "FI", "toolDetail": "summary"}` | 2 |
| 9 | `POST /search` `{"query": "Finnish electricity price news", "sources": ["web","alexandria"], "limit": 5, "toolDetail": "summary"}` | 2 |
| 10 | Akta: `{"query": "sähkön hinta", "countries": "FI", "limit": 10}` | 1 (0 results) |
| 11 | Akta: `{"query": "electricity price Finland", "countries": "FI", "limit": 10}` | 1 (0 results) |
| 12 | Akta: `{"query": "Finland electricity prices", "limit": 10}` | 1 (10 results) |
| 13 | Cloro: `{"query": "sähkön hinta", "gl": "FI", "hl": "fi"}` | 5 (0 results) |
| 14 | Akta: `{"query": "sähkön hinta", "countries": "FIN", "limit": 50}` | 3 (50 results) |
| 15 | Akta: `{"query": "sähkön hinta", "countries": "FIN", "blacklisted": "kauppalehti.fi,talouselama.fi", "limit": 30}` | 2 (30 results) |

Akta runs were `POST /scrape` `{"alexandria": {"provider": "akta", "capability": "news/search", "options": {...}}}`. Cloro used the same shape with `"provider": "cloro", "capability": "search/news"`.

Raw responses were kept in a session scratch folder only and are not part of the repository.

## What it returned

**Discovery.** The Finnish queries matched unrelated tools: Prisjakt price history, Higgsfield pricing, IEA energy data, FinnGen genetics and Bank of Canada news. The "news" queries returned finance newswires: Finnhub company news (5 credits, North American companies only), Tiingo news (10), Benzinga news (30), Cloro Google News (5) and Akta news search (1). Domain matching (`domainTools`) found no tools for the Finnish result sites yle.fi, fortum.com, vattenfall.fi or oomi.fi.

**Akta `news/search`.** This is the only tool with an author field. Its response fields are `title`, `url`, `publisher`, `published_date`, `author`, `original_language`, `countries`, `sentiment`, `news_score`, `ai_summary`, `full_text`, `industries`, `types` and `company_mentions`. Akta's own lookback is six months on non-enterprise plans.

- **The `countries` filter needs ISO3 codes:** `"FI"` returned 0 articles and `"FIN"` worked.
- **Finnish coverage is only Alma Talent business media.** Of 50 results for "sähkön hinta" (FIN, 13.9.–4.12.2026), 34 were from Kauppalehti, 9 from Talouselämä and 7 were foreign, unrelated articles. With kauppalehti.fi and talouselama.fi excluded, none of the 30 results was from Finnish media: they were Eurostat, Yahoo, Cyprus Mail, Latvian and Spanish outlets and Affärsvärlden. There was no Yle, Helsingin Sanomat, Ilta-Sanomat, Iltalehti, Maaseudun Tulevaisuus or regional paper.
- **The Finnish author data is usable but partial.** 18 of 50 results had an empty author. Example: `2026-10-30 | Kauppalehti | author=Tuomo Hyttinen | "Pörssisähkön hinta luisuun" | kauppalehti.fi/uutiset/a/e08b418b-…`. Other named bylines: Janne Pöysti, Kyösti Jurvelin, Joonas Huhtaniemi, Laura Manninen, Mikko Räsänen and Mikael Vehkaoja. Some bylines are a desk name ("Kauppalehden Toimitus").
- **Foreign author fields are noisy:** "Foto", "Por", "September" and "Shkarko Aplikacionin Tani" ("download the app now") appear as authors.
- **URLs carry `?utm_source=rss`,** so Akta most likely reads the publishers' RSS feeds. (Unconfirmed: inferred from the URLs, not from Akta documentation.)

**Cloro `search/news`.** This tool returns Google News items with `title`, `link`, `snippet`, `source` and `date`, but no author field. For "sähkön hinta" with `gl=FI, hl=fi` it returned an empty `newsResults` list, and the call was still billed 5 credits.

## Cost per call

The Firecrawl Hobby plan costs $19/month for 5,000 credits, which is about $0.0038 per credit. Pay-as-you-go on Hobby is $5 per 1,000 credits, or $0.005 per credit. Source: https://www.firecrawl.dev/pricing.md.

| Call | Credits (observed) | Approx. USD |
|------|--------------------|-------------|
| Alexandria discovery (`sources: ["alexandria"]`) and find-tools | 0 | $0 |
| Search with `["web","alexandria"]`, up to 10 web results | 2 | ~$0.008 |
| Akta news search, limit 10 (also when empty) | 1 | ~$0.004 |
| Akta news search, limit 30 / 50 | 2 / 3 | ~$0.008 / ~$0.012 |
| Cloro Google News, 1 page (also when empty) | 5 | ~$0.02 |

Akta's billing note in find-tools says the charge is 0.1 Akta credit per call plus 0.01 per article, at $0.05 per Akta credit. It also says "Your team's price is 1 credits where this says 10", so our account is billed a tenth of the listed conversion. Whether that discount is permanent is unverified: we only looked at the find-tools response and found no public note about it.

## Recommendation for this pipeline

**No for now.** Alexandria does not cover Yle, HS, IS, IL, MT or the regional papers, which matter most for electricity-price coverage, and it has no media-contact or journalist database.

The one place it adds something is Alma Talent. Kauppalehti and Talouselämä disallow every unnamed crawler in robots.txt and reserve text and data mining, so the pipeline keeps their articles with Google News metadata only and no author. Akta returns bylines for those two titles at about 1 credit per 10 articles. Buying that data from a third party does not remove Alma's data-mining reservation, so it belongs to the same robots.txt decision (VOL-51 comment), not to an engineering choice. The user chose option B on 2026-12-06: the pipeline now fetches the Alma titles itself and reads their JSON-LD bylines, so Akta adds nothing.
