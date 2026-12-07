<div>
    <x-schema-markup :schemas="$jsonLdSchemas" />

    {{-- Editorial header like the articles: no painted plate, so the page passes no heroTone. --}}
    <x-site.longread-hero variant="article" tone="light" figure="article-fox-fireside" figure-width="560" figure-height="420" :drift="false">
        <p class="vk-lr-kicker">Voltikan musiikkivideo</p>
        <div>
            <h1 class="vk-lr-title">Vartti kerrallaan</h1>
            <x-ink.wave width="460" stroke="5" class="vk-lr-title-wave" />
        </div>
        <p class="vk-lr-hero-lead">
            Rakkauslaulu pörssisähkölle, joka herättää kolmelta pesemään pyykkiä, pimentää talon hintapiikin aikaan ja joskus jopa maksaa sinulle. Mutta keskimäärin, kulta, se on halvempi.
        </p>
    </x-site.longread-hero>

    <x-page-action-strip />

    <div class="vk-wrap vk-lr-page">

        <nav class="vk-crumbs" aria-label="Breadcrumb">
            <ol>
                <li><a href="/" class="vk-focus">Etusivu</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page">Vartti kerrallaan</li>
            </ol>
        </nav>

        {{-- The player loads only after a click (no YouTube request or cookie before it). --}}
        <x-market-review.video :video="$video" />

        <div class="vk-lr-layout vk-lr-layout--article">
            <p class="vk-lr-dropcap vk-lr-lead">
                <strong>Vartti kerrallaan</strong> kertoo ihmisestä, joka elää pörssisähkön tahdissa. Hän katsoo huomisen hinnat heti, kun ne julkaistaan, pesee pyykit yöllä ja lämmittää varaajan, kun hinta painuu nollaan. Jokainen säe viittaa johonkin, minkä pörssisähkön käyttäjä tunnistaa: Olkiluoto 3:n katkoihin, tammikuun 2024 ennätyshintaan ja Estlink 2:n katkeamiseen jouluna 2024.
            </p>

            <x-site.longread-toc title="Tällä sivulla" label="Sivun sisältö" :items="[
                ['sanat', 'Sanat'],
                ['mista-laulu-kertoo', 'Mistä laulu kertoo'],
                ['tekijat', 'Tekijät'],
            ]" />

            <article class="vk-lr-article">
                <section class="vk-lr-section">
                    <x-site.section-heading id="sanat" wave="120">Sanat</x-site.section-heading>
                    <div class="vk-song-lyrics" data-song-lyrics>
                        @foreach ($lyrics as $stanza)
                            <div class="vk-song-stanza">
                                <p class="vk-song-stanza-label">{{ $stanza['label'] }}</p>
                                <p class="vk-song-stanza-lines">
                                    @foreach ($stanza['lines'] as $line)
                                        {{ $line }}@unless ($loop->last)<br>@endunless
                                    @endforeach
                                </p>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="vk-lr-section">
                    <x-site.section-heading id="mista-laulu-kertoo" wave="280">Mistä laulu kertoo</x-site.section-heading>
                    <dl class="vk-song-notes" data-song-notes>
                        <div class="vk-song-note">
                            <dt>”Mä elän vartin kerrallaan”</dt>
                            <dd>Pörssisähkön hinta vaihtuu 15 minuutin välein. Vartin hinnat tulivat sähköpörssiin lokakuussa 2025, ja sitä ennen hinta vaihtui kerran tunnissa.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Huomisen hinnat tuli vähän ennen kahta”</dt>
                            <dd>Seuraavan vuorokauden pörssihinnat julkaistaan iltapäivällä vähän ennen kello kahta Suomen aikaa, ja <a href="/spot-price" class="vk-text-link vk-focus">pörssisähkön hinta -sivulla</a> ne näkyvät pian sen jälkeen.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Olkiluoto kolme, älä laukea nyt”</dt>
                            <dd>Olkiluoto 3 on Suomen suurin voimala, noin 1&nbsp;600 megawattia. Kun se irtoaa verkosta yllättäen kesken pakkasjakson, seuraava pörssihuutokauppa hinnoittelee katkon ja hinnat nousevat jyrkästi. Jo julkaistut hinnat eivät enää muutu.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Hydrologinen tase kääntyi”</dt>
                            <dd>Hydrologinen tase kertoo, paljonko Pohjoismaiden vesivarastoissa, lumessa ja maaperässä on vettä normaaliin verrattuna. Kun tase on miinuksella, vesivoimaa on vähemmän ja sähkö kallistuu myös Suomessa.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Forsmark on huollossa ja Fenno-Skan on poikki”</dt>
                            <dd>Forsmark on Ruotsin ydinvoimala, ja Fenno-Skan on Suomen ja Ruotsin välinen merikaapeliyhteys. Kun Ruotsin ydinvoimaa tai siirtoyhteyksiä on poissa, Suomeen tulee vähemmän halpaa sähköä Ruotsista ja hinta nousee.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Viides tammikuuta, kello seitsemän illalla, kaks euroo kolkytviis”</dt>
                            <dd>5.1.2024 kello 19–20 pörssisähkö maksoi 189,6 senttiä kilowattitunnilta ilman arvonlisäveroa, eli 2,35 euroa silloisella 24 prosentin arvonlisäverolla. Se on kallein tunti Voltikan hintahistoriassa, joka alkaa vuodesta 2022.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Se on kilowattitunti, ei kilowatti”</dt>
                            <dd>Sähkön hinta ilmoitetaan kilowattitunnilta (kWh) eli käytetyn energian mukaan. Kilowatti (kW) on teho: 8 kilowatin kiuas käyttää tunnissa 8 kilowattituntia.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Joulupäivänä yks tankkeri hukkas ankkurin”</dt>
                            <dd>Joulupäivänä 2024 Suomen ja Viron välinen Estlink 2 -kaapeli katkesi, kun tankkerin ankkuri raahasi Suomenlahden pohjaa. Ilman yhteyttä hinnat erkanivat: 27.12.2024 sähkö maksoi Suomessa keskimäärin 0,26 senttiä ja Virossa 14,1 senttiä kilowattitunnilta (alv 0).</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Kun hinta menee miinukselle, mulle maksetaan (paitsi siirto ja vero)”</dt>
                            <dd>Pörssihinta voi olla negatiivinen, kun tuulivoimaa on tarjolla enemmän kuin kulutusta. Pörssisähkösopimuksessa se pienentää laskua, mutta siirtomaksu, sähkövero ja sopimuksen marginaali maksetaan silti. Matalin hinta Voltikan historiassa on −50 senttiä kilowattitunnilta ilman arvonlisäveroa. Se oli voimassa kymmenen tuntia 24.11.2023 kello 15 alkaen, kun yksi markkinaosapuoli teki virheellisen tarjouksen.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Home Assistant valvoo, kun mä nukahdan”</dt>
                            <dd>Home Assistant on avoimen lähdekoodin kotiautomaatio. Sillä voi ohjata varaajan, lämmityksen ja sähköauton latauksen halvimmille varteille, eikä kenenkään tarvitse valvoa öitä.</dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Vuoden yli mä maksan vähemmän kuin se, mut pakkasyönä naapuri nauraa”</dt>
                            <dd>Tässä on pörssisähkön ja kiinteän hinnan valinta yhdessä säkeessä. Pitkällä aikavälillä pörssisähkö on ollut kiinteää halvempi, mutta kylmä talvi on sen riski: pakkasjakson piikit osuvat juuri silloin, kun kulutus on suurimmillaan. Kiinteä hinta antaa varmuuden, ja siitä maksetaan. Katso ajantasainen vertailu: <a href="/sahkosopimus/kannattaako-porssisahko" class="vk-text-link vk-focus">Kannattaako pörssisähkö?</a></dd>
                        </div>
                        <div class="vk-song-note">
                            <dt>”Futuurit kuiskaa jotain”</dt>
                            <dd>Sähköfutuureilla käydään kauppaa tulevien kuukausien sähköstä. Niiden hinnat ovat markkinan paras arvio siitä, mitä tammikuu maksaa, mutta pakkanen ja tuuli ratkaisevat lopullisen hinnan.</dd>
                        </div>
                    </dl>
                </section>

                <section class="vk-lr-section">
                    <x-site.section-heading id="tekijat" wave="130">Tekijät</x-site.section-heading>
                    <p class="vk-lr-text">
                        Sanat ja animaatio ovat Voltikan. Musiikki ja laulu on tehty tekoälyllä (Suno). Video julkaistiin 7.12.2026 <a href="https://www.youtube.com/watch?v={{ $video['youtube_id'] }}" class="vk-text-link vk-focus">Voltikan YouTube-kanavalla</a>, ja kappaleesta on myös lyhyempi <a href="https://www.youtube.com/shorts/{{ $video['short_id'] }}" class="vk-text-link vk-focus">pystyversio Shortsina</a>.
                    </p>
                </section>

                <x-page-feedback page-type="article" />

                <section class="vk-lr-more">
                    <h2 class="vk-lr-more-title">Lue lisää</h2>
                    <div class="vk-lr-more-links">
                        <a href="/spot-price" class="vk-focus">Pörssisähkön hinta tänään</a>
                        <a href="/sahkosopimus/porssisahko" class="vk-focus">Pörssisähkösopimukset</a>
                        <a href="/sahkosopimus/kannattaako-porssisahko" class="vk-focus">Kannattaako pörssisähkö?</a>
                        <a href="/markkinakatsaus" class="vk-focus">Sähkömarkkinakatsaus</a>
                    </div>
                </section>
            </article>
        </div>
    </div>
</div>
