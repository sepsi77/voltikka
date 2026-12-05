{{--
    Market review, November 2026 (figures: futures 30.11.2026, contracts 1.12.2026). Frozen copy
    and figures: do not change a figure after publication without a dated correction note. Source
    draft and calculations: market-review/editions/2026-11/2026-11-katsaus.md.
    Charts: frozen data in resources/market-reviews/2026-11/kuva-*.json (written by
    market-review/tools/site_payloads.py); CSV: luvut.csv in the same folder.
--}}
@php
    use App\Support\MarketReviews;

    $month = $review['month'];
    $bills = MarketReviews::chartData($month, 'kuva-1');
    $daily = MarketReviews::chartData($month, 'kuva-2');
    $index = MarketReviews::chartData($month, 'kuva-3');
    $fmt = fn ($value, int $decimals = 0) => $value === null ? '–' : number_format((float) $value, $decimals, ',', "\u{00A0}");
    $signed = fn ($value) => $value === null ? '–' : ($value > 0 ? '+' : ($value < 0 ? '−' : '')).number_format(abs((float) $value), 1, ',', '');
@endphp

<section class="mr-score" aria-labelledby="mr-score-title">
    <h2 id="mr-score-title" class="mr-caps mr-caps--fox">Pörssisähkön hinta, alv 25,5 %</h2>
    <div class="mr-score-row">
        <div class="mr-score-item">
            <svg class="mr-score-glyph" viewBox="0 0 44 44" aria-hidden="true" focusable="false">
                <g fill="var(--color-aurora)" opacity="0.6">
                    <rect x="6.2" y="27" width="5" height="10" /><rect x="12.2" y="19" width="5" height="18" /><rect x="18.2" y="31" width="5" height="6" />
                    <rect x="24.2" y="11" width="5" height="26" /><rect x="30.2" y="22" width="5" height="15" /><rect x="36.2" y="26" width="4.6" height="11" />
                </g>
                <path d="M5 37.5 L5.2 25.8 L10.3 26.1 L10.1 37.5 M11.1 37.5 L11.2 17.9 L16.2 18.1 L16.1 37.5 M17.2 37.5 L17.1 30.2 L22.1 29.9 L22.3 37.5 M23.1 37.5 L23.3 9.8 L28.2 10.1 L28.1 37.5 M29.2 37.5 L29.1 21 L34.2 21.2 L34.1 37.5 M35.2 37.5 L35.1 25.1 L39.9 24.9 L40 37.5" fill="none" stroke="var(--color-ink)" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M3 38.6 C 14 37.6, 28 39.3, 41.5 38.2" fill="none" stroke="var(--color-ink)" stroke-width="1.6" stroke-linecap="round" />
            </svg>
            <div>
                <p class="mr-score-label">Marraskuu 2026, toteutunut</p>
                <p class="mr-score-value mr-score-value--spot">10,33&nbsp;c</p>
                <p class="mr-score-sub">+117&nbsp;% lokakuusta</p>
            </div>
        </div>
        <span class="mr-score-arrow" aria-hidden="true">→</span>
        <div class="mr-score-item">
            <div>
                <p class="mr-score-label mr-score-label--high">Joulu–maaliskuu, odotus</p>
                <p class="mr-score-value mr-score-value--high">11–16&nbsp;c</p>
                <p class="mr-score-sub">Futuurit 30.11.2026</p>
            </div>
        </div>
        <div class="mr-score-item mr-score-item--summer">
            <div>
                <p class="mr-score-label">Huhti–marraskuu 2027, odotus</p>
                <p class="mr-score-value">3–10&nbsp;c</p>
                <p class="mr-score-sub mr-score-sub--saving">Kesä pysyy halpana</p>
            </div>
        </div>
    </div>
    <p class="mr-note">Hinnat senttiä kilowattitunnilta (c/kWh). Odotus on kuukausien futuurien vaihteluväli; laskelman perusteet ovat sivun lopussa.</p>
</section>

<div class="vk-lr-layout vk-lr-layout--article">
    <x-market-review.contents :archive="$archive" :next-label="$review['next_label']" :items="[
        ['talvi', 'Miltä tuleva talvi nyt näyttää'],
        ['sahkolammitteinen-pientalo', 'Sähkölämmitteinen pientalo'],
        ['pientalo', 'Pientalo ilman sähkölämmitystä'],
        ['kerrostaloasunto', 'Kerrostaloasunto'],
        ['tarkemmat-tiedot', 'Tarkemmat tiedot: marraskuu 2026'],
        ['nain-laskimme', 'Näin laskimme'],
    ]" />

    <article class="vk-lr-article vk-lr-article--wide mr-article">
        {{-- 1 · Winter outlook --}}
        <section class="vk-lr-section mr-block" aria-labelledby="talvi">
            <x-site.section-heading id="talvi" wave="330">Miltä tuleva talvi nyt näyttää</x-site.section-heading>
            <p class="mr-stance">Talvesta tulee kallis, ja syitä on kolme.</p>
            <ol class="mr-reasons">
                <li>Norjan vesialtaat ovat 14 prosenttiyksikköä tavallista vajaammat.</li>
                <li>Euroopan kaasuvarastot ovat selvästi vajaammat kuin vuosi sitten (65&nbsp;% ja 75&nbsp;%).</li>
                <li>Olkiluoto 3 on venttiilivian vuoksi pois verkosta, ja TVO:n ilmoituksen mukaan se palaa vasta 7.12.</li>
            </ol>
            <p class="vk-lr-text">Marraskuu näytti, miten nopeasti hinta nousee. Arkipäivinä pörssisähkö maksoi keskimäärin 13,1&nbsp;c/kWh, viikonloppuina vain 3,8&nbsp;c/kWh. Kun pakkanen kiristyi ja Olkiluoto 3 pysähtyi, 26.11. pörssisähkö maksoi keskimäärin 32,6&nbsp;c/kWh. Pahin riski on kylmä ja tyyni viikko, kuten tammikuussa 2024: silloin pörssisähkö maksaa viikon ajan noin 34&nbsp;c/kWh.</p>
            <x-market-review.figure number="1" caption="Arvioitu energia ja sähkövero kuukaudessa, joulukuu 2026 – marraskuu 2027. Viiksi näyttää kolmen menneen talven säävaihtelun.">
                <div class="mr-chart-group" data-review-chart-data>
                    <ul class="mr-legend" aria-hidden="true">
                        <li><span class="mr-key" style="--key: var(--color-cat-spot)"></span>Pörssisähkö, tyypillinen sopimus</li>
                        <li><span class="mr-key" style="--key: var(--color-cat-fixed)"></span>12 kk kiinteä hinta, mediaani</li>
                        <li><span class="mr-key mr-key--whisker"></span>Kolmen talven säävaihtelu</li>
                    </ul>
                    @foreach ($bills['homes'] as $home)
                        <p class="mr-chart-title">{{ $home['title'] }}</p>
                        <div class="mr-chart-box mr-chart-box--bill">
                            <canvas data-review-chart="bill-outlook" data-home="{{ $home['key'] }}" role="img" aria-label="{{ $home['title'] }}: arvioitu energia ja sähkövero kuukaudessa. Talvella pörssisähkö on kalliimpi, kesällä halvempi kuin kiinteä hinta."></canvas>
                        </div>
                    @endforeach
                    <script type="application/json">{!! json_encode($bills, JSON_UNESCAPED_UNICODE) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Arvioitu energia ja sähkövero kuukaudessa, euroa</caption>
                        <thead>
                            <tr>
                                <th scope="col">Kuukausi</th>
                                @foreach ($bills['homes'] as $home)
                                    <th scope="col" class="is-num">{{ $home['key'] === 'BE02' ? 'Sähkölämmitteinen' : 'Ei sähkölämmitystä' }}: pörssi</th>
                                    <th scope="col" class="is-num">kiinteä</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bills['labels'] as $i => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    @foreach ($bills['homes'] as $home)
                                        <td class="is-num">{{ $fmt($home['spot'][$i]) }}&nbsp;€ ({{ $fmt($home['spot_low'][$i]) }}–{{ $fmt($home['spot_high'][$i]) }})</td>
                                        <td class="is-num">{{ $fmt($home['fixed'][$i]) }}&nbsp;€</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
        </section>

        {{-- 2 · Electrically heated house --}}
        <section class="vk-lr-section mr-block" aria-labelledby="sahkolammitteinen-pientalo">
            <x-market-review.home art="home-house" kwh="11 100" id="sahkolammitteinen-pientalo">Sähkölämmitteinen pientalo</x-market-review.home>
            <x-market-review.advice stance="Pörssisähkö on pitkällä aikavälillä halvempi, mutta tuleva talvi on sille riski.">Kiinteä hinta antaa varmuuden talven laskusta, mutta siitä maksat kesällä.</x-market-review.advice>

            <div class="mr-table-wrap">
                <table class="mr-compare">
                    <caption class="sr-only">Sähkölämmitteisen pientalon energia ja sähkövero: pörssisähkö ja 12 kuukauden kiinteä hinta</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="mr-caps">Energia + vero</th>
                            <th scope="col" class="mr-compare-head mr-compare-head--spot">Pörssisähkö</th>
                            <th scope="col" class="mr-compare-head mr-compare-head--fixed">Kiinteä 12&nbsp;kk</th>
                            <th scope="col" class="mr-caps">Ero</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row">Joulu–maaliskuu <span>kylmänä talvena</span></th>
                            <td><span class="mr-num">991&nbsp;€</span> <span>1&nbsp;055&nbsp;€</span></td>
                            <td><span class="mr-num">834&nbsp;€</span> <span>869&nbsp;€</span></td>
                            <td class="mr-diff mr-diff--high">Pörssisähkö noin 155&nbsp;€ kalliimpi, kylmänä talvena noin 185&nbsp;€</td>
                        </tr>
                        <tr>
                            <th scope="row">Huhti–marraskuu</th>
                            <td><span class="mr-num">586&nbsp;€</span></td>
                            <td><span class="mr-num">851&nbsp;€</span></td>
                            <td class="mr-diff mr-diff--saving">Pörssisähkö noin 265&nbsp;€ halvempi</td>
                        </tr>
                        <tr class="mr-compare-total">
                            <th scope="row">Koko vuosi</th>
                            <td><span class="mr-num">1&nbsp;578&nbsp;€</span></td>
                            <td><span class="mr-num">1&nbsp;685&nbsp;€</span></td>
                            <td class="mr-diff mr-diff--saving">Pörssisähkö noin 105&nbsp;€ halvempi</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mr-cases">
                <div>
                    <h3 class="mr-case-title">Jos haluat kiinteän hinnan, valitse 24 kuukautta.</h3>
                    <p class="mr-case-text">Sen hinta on alempi kuin 12 kuukauden sopimuksen (mediaanit 10,70 ja 12,14&nbsp;c/kWh). Edullisin on Korpelan Energian Korpela Kesto Kiinteä 24 kk: ensimmäinen vuosi maksaa noin 1&nbsp;440&nbsp;€, kun edullisin pörssisähkö, Herrfors Spot+, maksaa noin 1&nbsp;540&nbsp;€. Toisena vuonna pörssisähkö on noin 165&nbsp;€ halvempi, joten koko 24 kuukauden aikana se on noin 70&nbsp;€ edullisempi. 36 kuukauden sopimus maksaa kolmessa vuodessa noin 360&nbsp;€ enemmän kuin pörssisähkö.</p>
                </div>
                <div>
                    <h3 class="mr-case-title">Jos siirrät kulutusta halvoille tunneille</h3>
                    <p class="mr-case-text">Lämminvesivaraaja tai sähköauton lataus, noin 900&nbsp;kWh vuodessa: säästät pörssisähköllä vielä noin 76&nbsp;€ vuodessa.</p>
                </div>
                <div>
                    <h3 class="mr-case-title mr-case-title--warn"><span aria-hidden="true">! </span>Jos sinulla on kvartaalisähkö</h3>
                    <p class="mr-case-text">Hintasi nousee 1.1. noin 3,7&nbsp;c/kWh, ja tammi–maaliskuu maksaa noin 150&nbsp;€ enemmän kuin nyt. Vaihda ennen vuodenvaihdetta pörssisähköön tai 24 kuukauden kiinteään hintaan.</p>
                </div>
            </div>
        </section>

        {{-- 3 · House without electric heating --}}
        <section class="vk-lr-section mr-block" aria-labelledby="pientalo">
            <x-market-review.home art="home-rowhouse" kwh="6 800" wave="360" id="pientalo">Pientalo ilman sähkölämmitystä</x-market-review.home>
            <x-market-review.advice stance="Pysy pörssisähkössä.">Talvella se maksaa noin 95&nbsp;€ enemmän kuin kiinteä hinta, mutta huhti–marraskuussa noin 175&nbsp;€ vähemmän, joten vuodessa se on noin 85&nbsp;€ halvempi. Edullisin 24 kuukauden kiinteä hinta on ensimmäisenä vuonna noin 40&nbsp;€ pörssisähköä halvempi, mutta toisena vuonna noin 115&nbsp;€ kalliimpi.</x-market-review.advice>
            <div class="mr-cases">
                <div>
                    <h3 class="mr-case-title mr-case-title--warn"><span aria-hidden="true">! </span>Jos sinulla on kvartaalisähkö</h3>
                    <p class="mr-case-text">Tammi–maaliskuu maksaa noin 85&nbsp;€ enemmän kuin nyt. Vaihda pörssisähköön ennen vuodenvaihdetta.</p>
                </div>
            </div>
        </section>

        {{-- 4 · Apartment --}}
        <section class="vk-lr-section mr-block" aria-labelledby="kerrostaloasunto">
            <x-market-review.home art="home-apartment" kwh="2 100" wave="220" id="kerrostaloasunto">Kerrostaloasunto</x-market-review.home>
            <x-market-review.advice stance="Pysy pörssisähkössä.">Se on vuoden aikana noin 45&nbsp;€ kiinteää halvempi, ja kalleinkin talviviikko maksaa vain noin 30&nbsp;€. Edullisin on Herrfors Spot+.</x-market-review.advice>
        </section>

        <div class="mr-cta">
            <div>
                <p class="mr-cta-title">Kulutatko enemmän tai vähemmän?</p>
                <p class="mr-cta-text">Laske sopimusten hinnat omalla kulutuksellasi. Laskelman perusteet ovat sivun lopussa.</p>
            </div>
            <a href="/sahkosopimus" class="vk-action vk-focus">
                <span>Vertaa sopimuksia →</span>
                <x-ink.wave width="full" />
            </a>
        </div>

        <x-site.interlude art="interlude-skitrip" class="vk-lr-interlude" />

        {{-- 5 · Details (mainly for journalists; the heading does not name an audience) --}}
        <section class="mr-details-intro" aria-labelledby="tarkemmat-tiedot">
            <p class="mr-caps mr-caps--fox">Luvut, syyt ja ennusteet</p>
            <div>
                <h2 id="tarkemmat-tiedot" class="mr-layer-title">Tarkemmat tiedot: marraskuu 2026</h2>
                <x-ink.wave width="520" stroke="4" class="vk-lr-title-wave" />
            </div>
            <p class="vk-lr-text">Kuukauden luvut lähteineen. Voit lainata lukuja ja kuvia, kun mainitset lähteeksi Voltikan.</p>
        </section>

        <section class="vk-lr-section mr-block" aria-labelledby="tarkeimmat-luvut">
            <div class="mr-sub-head">
                <h3 id="tarkeimmat-luvut" class="mr-sub-title">Tärkeimmät luvut</h3>
                <a href="/markkinakatsaus/{{ $month }}.csv" class="vk-action vk-focus mr-csv" download>
                    <span>Lataa CSV ↓</span>
                    <x-ink.wave width="full" stroke="2.2" />
                </a>
            </div>
            <dl class="mr-figures">
                <div>
                    <dt>Pörssisähkön keskihinta marraskuussa</dt>
                    <dd class="mr-figure-values"><span class="mr-big">10,33&nbsp;c/kWh</span></dd>
                    <dd class="mr-figure-note">+117&nbsp;% lokakuusta, +72&nbsp;% vuodentakaisesta. Alv 25,5&nbsp;%.</dd>
                </div>
                <div>
                    <dt>Kulutuksella painotettu hinta marraskuussa <span class="mr-figure-flag">Alustava 11.12. asti</span></dt>
                    <dd class="mr-figure-pairs">
                        <span class="mr-big">10,94&nbsp;c/kWh</span><span>Kerrostaloasunto, lokakuussa 5,08</span>
                        <span class="mr-big">10,39&nbsp;c/kWh</span><span>Sähkölämmitteinen pientalo, lokakuussa 4,81</span>
                    </dd>
                    <dd class="mr-figure-note mr-figure-note--after">Kerrostalon kulutus painottuu kalliisiin iltatunteihin.</dd>
                </div>
                <div>
                    <dt>Sähkölämmitteisen pientalon marraskuun energialasku <span>Mediaanisopimukset, sähkövero mukana</span></dt>
                    <dd class="mr-figure-pairs">
                        <span class="mr-big">151&nbsp;€</span><span>Pörssisähköllä</span>
                        <span class="mr-big">162&nbsp;€</span><span>Määräaikaisella sopimuksella</span>
                    </dd>
                </div>
                <div>
                    <dt>Voltikan hintaindeksi <span>Myyjien asettamat energiahinnat</span></dt>
                    <dd class="mr-figure-values"><span class="mr-big">13,49&nbsp;c/kWh</span></dd>
                    <dd class="mr-figure-note mr-figure-note--high">+1,7&nbsp;% marraskuussa (31.10.–30.11.)</dd>
                </div>
                <div>
                    <dt>12 kuukauden kiinteän hinnan mediaani 30.11.</dt>
                    <dd class="mr-figure-values"><span class="mr-big">12,14&nbsp;c/kWh</span></dd>
                    <dd class="mr-figure-note">+0,8&nbsp;% marraskuussa.</dd>
                </div>
                <div>
                    <dt>Tuleva talvi, sähkölämmitteinen pientalo <span>Mediaanisopimukset, futuurit 30.11.</span></dt>
                    <dd class="mr-figure-pairs">
                        <span class="mr-big">155&nbsp;€</span><span>Kiinteä halvempi joulu–maaliskuussa</span>
                        <span class="mr-big">105&nbsp;€</span><span>Pörssisähkö halvempi koko vuonna</span>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="vk-lr-section mr-block" aria-labelledby="mika-vaikutti">
            <h3 id="mika-vaikutti" class="mr-sub-title">Mikä vaikutti sähkön hintaan</h3>
            <p class="vk-lr-text">Tuuli piti marraskuun hinnan kurissa, mutta se ei riittänyt korvaamaan puuttuvaa ydinvoimaa ja kalliita naapurimaita.</p>
            <x-market-review.figure number="2">
                <div class="mr-chart-group" data-review-chart-data>
                    <ul class="mr-legend" aria-hidden="true">
                        <li><span class="mr-key" style="--key: var(--color-cat-spot)"></span>Pörssisähkön vuorokausikeskihinta, c/kWh</li>
                        <li><span class="mr-key mr-key--dash"></span>Kuukauden keskihinta {{ $fmt($daily['price_mean'], 2) }}</li>
                        <li><span class="mr-key" style="--key: var(--color-cat-fixed)"></span>Tuulivoima, GWh</li>
                        <li><span class="mr-key mr-key--split"></span>Lämpötila normaaliin verrattuna, °C: lämpimämpi / kylmempi</li>
                    </ul>
                    <div class="mr-chart-box mr-chart-box--daily">
                        <canvas data-review-chart="daily-drivers" role="img" aria-label="Pörssisähkön vuorokausikeskihinta marraskuussa 2026 sekä tuulivoiman tuotanto ja lämpötila normaaliin verrattuna samoina päivinä. Tyyninä arkipäivinä hinta nousi, tuulisimpina päivinä se jäi alle 2 c/kWh:n."></canvas>
                    </div>
                    <script type="application/json">{!! json_encode($daily, JSON_UNESCAPED_UNICODE) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Pörssisähkö, tuulivoima ja lämpötila päivittäin, marraskuu 2026</caption>
                        <thead>
                            <tr>
                                <th scope="col">Päivä</th>
                                <th scope="col" class="is-num">Pörssisähkö, c/kWh</th>
                                <th scope="col" class="is-num">Tuulivoima, GWh</th>
                                <th scope="col" class="is-num">Lämpötila normaaliin, °C</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daily['labels'] as $i => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td class="is-num">{{ $fmt($daily['price'][$i], 2) }}</td>
                                    <td class="is-num">{{ $fmt($daily['wind'][$i], 1) }}</td>
                                    <td class="is-num">{{ $signed($daily['temperature_anomaly'][$i]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
            <div class="mr-table-wrap">
                <table class="mr-factors">
                    <caption class="sr-only">Hintaan vaikuttaneet tekijät marraskuussa 2026</caption>
                    <thead>
                        <tr>
                            <th scope="col">Tekijä</th>
                            <th scope="col">Vaikutus</th>
                            <th scope="col">Selitys</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row">Tuulivoima</th>
                            <td class="mr-effect mr-effect--low">↓ Laski</td>
                            <td>Tuotanto oli 3,03&nbsp;TWh, 43&nbsp;% enemmän kuin vuotta aiemmin (kapasiteetti 9&nbsp;581&nbsp;MW). Tuulisimpina päivinä sähkö maksoi alle 2&nbsp;c/kWh.</td>
                        </tr>
                        <tr>
                            <th scope="row">Ydinvoima</th>
                            <td class="mr-effect mr-effect--high">↑ Nosti</td>
                            <td>Käytettävyys oli 67,6&nbsp;% (vuotta aiemmin 93,5&nbsp;%). Olkiluoto 3:n vuosihuolto venyi tarkastuksissa löytyneiden korjausten vuoksi 17.11. asti, ja 25.11. alkaen venttiilivika ensin rajoitti sen tehoa ja pysäytti sen sitten.</td>
                        </tr>
                        <tr>
                            <th scope="row">Naapurimaiden hinnat</th>
                            <td class="mr-effect mr-effect--high">↑ Nosti</td>
                            <td>Etelä-Ruotsin SE3:ssa sähkö maksoi ilman veroa 16,69&nbsp;c/kWh, Virossa 15,73 ja Saksassa 23,73. Etelä-Ruotsissa ja Saksassa hinta oli yli kaksinkertainen vuodentakaiseen verrattuna. Suomen hinta (8,23) oli Pohjois-Ruotsin SE1:n (4,86) ja näiden välissä.</td>
                        </tr>
                        <tr>
                            <th scope="row">Lämpötila</th>
                            <td class="mr-effect">– Vähäinen</td>
                            <td>Marraskuu oli 1,5 astetta normaalia (1991–2020) lämpimämpi, ja lämmitystarve oli 91&nbsp;% normaalista. Kylmä jakso alkoi vasta 24.11.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mr-dated"><span class="mr-dated-date">26.11.</span> <span>Kuun kallein päivä (32,6&nbsp;c/kWh): pakkanen kiristyi, Olkiluoto 3 oli ilmoittanut pysähtyvänsä, ja koko Pohjoismaissa sähkö oli kallista, myös Pohjois-Ruotsissa.</span></p>
        </section>

        <section class="vk-lr-section mr-block" aria-labelledby="sopimusmarkkina">
            <h3 id="sopimusmarkkina" class="mr-sub-title">Sopimusmarkkina</h3>
            <p class="mr-stance mr-stance--sub">Kiinteät hinnat pysyivät paikallaan, vaikka pörssisähkö kallistui.</p>
            <p class="vk-lr-text">Myyjät hinnoittelevat kiinteät sopimukset futuureista, eivätkä talven ja vuoden 2027 futuurit juuri muuttuneet marraskuussa: tammi–maaliskuun futuuri laski 0,6&nbsp;% ja vuoden 2027 futuuri 0,9&nbsp;%. 12 kuukauden sopimusten mediaani nousi 12,04 sentistä 12,14 senttiin, ja 24 kuukauden mediaani laski 10,90 sentistä 10,70 senttiin, koska vuoden 2028 futuuri laski 6&nbsp;%.</p>
            <x-market-review.figure number="3" caption="Myyjien asettamat energiahinnat päivittäin 31.10.–30.11.2026, c/kWh (alv 25,5 %).">
                <ul class="data-legend mr-index-legend" aria-hidden="true">
                    @foreach ($index['series'] as $i => $series)
                        <li><x-ink.series-line :label="$series['label']" :lead="$i === 0 ? 'var(--color-fox)' : null" /><span>{{ $series['label'] }}</span></li>
                    @endforeach
                </ul>
                <div
                    wire:ignore
                    data-line-chart="seller-set-index"
                    data-chart-skin="ink"
                    class="relative h-72 w-full select-none"
                    role="img"
                    aria-label="Viivakaavio: Voltikan hintaindeksi ja sen kolme sopimusryhmää päivittäin 31.10.–30.11.2026. Indeksi oli 31.10. 13,27 c/kWh ja 30.11. 13,49 c/kWh; toistaiseksi voimassa olevat nousivat 15,29:stä 16,51 c/kWh:iin."
                >
                    <script type="application/json">{!! json_encode($index, JSON_UNESCAPED_UNICODE) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Voltikan hintaindeksi päivittäin 31.10.–30.11.2026, c/kWh</caption>
                        <thead>
                            <tr>
                                <th scope="col">Päivä</th>
                                @foreach ($index['series'] as $series)
                                    <th scope="col" class="is-num">{{ $series['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($index['x'] as $i => $timestamp)
                                <tr>
                                    <th scope="row">{{ \Illuminate\Support\Carbon::createFromTimestamp($timestamp, 'Europe/Helsinki')->format('j.n.') }}</th>
                                    @foreach ($index['series'] as $series)
                                        <td class="is-num">{{ $fmt($series['values'][$i], 2) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
            <dl class="mr-families">
                <div class="mr-family-total">
                    <dt>Voltikan hintaindeksi</dt>
                    <dd class="mr-num mr-num--high">+1,7&nbsp;%</dd>
                    <dd>13,49&nbsp;c/kWh · 38&nbsp;% yli toukokuun pohjan</dd>
                </div>
                <div>
                    <dt>Toistaiseksi voimassa</dt>
                    <dd class="mr-num mr-num--high">+8,0&nbsp;%</dd>
                    <dd>16,51&nbsp;c/kWh · Fortum nosti 5&nbsp;senttiä</dd>
                </div>
                <div>
                    <dt>Kvartaali- ja kuukausihintaiset</dt>
                    <dd class="mr-num">−3,0&nbsp;%</dd>
                    <dd>14,12&nbsp;c/kWh · ryhmän sopimukset vaihtuivat</dd>
                </div>
                <div>
                    <dt>Määräaikaiset</dt>
                    <dd class="mr-num">−0,8&nbsp;%</dd>
                    <dd>11,46&nbsp;c/kWh</dd>
                </div>
            </dl>
            <p class="vk-lr-text">Selvin muutos oli Fortumin: se nosti 7.11. toistaiseksi voimassa olevien Kesto-sopimustensa hintaa uusille asiakkaille 5 sentillä (yleissähkö 14,99 → 19,99&nbsp;c/kWh). Toistaiseksi voimassa olevien ryhmän nousuun vaikutti myös se, että kolme halvempaa sopimusta poistui ryhmästä. Kvartaali- ja kuukausihintaisten ryhmän muutos johtuu lähinnä siitä, mitkä sopimukset ryhmässä olivat myynnissä, ei hinnanmuutoksista.</p>
        </section>

        <section class="vk-lr-section mr-block" aria-labelledby="ennusteet">
            <h3 id="ennusteet" class="mr-sub-title">Ennusteet</h3>
            <div class="mr-forecast">
                <p class="mr-caps mr-caps--spot">Pörssisähkö · futuurit 30.11.2026</p>
                <dl class="mr-forecast-values">
                    <div><dt>Joulukuu</dt><dd>12,21&nbsp;c</dd></div>
                    <div><dt>Tammi–maaliskuu</dt><dd class="mr-num--high">14,45&nbsp;c</dd></div>
                    <div><dt>Vuosi 2027</dt><dd>8,33&nbsp;c</dd></div>
                </dl>
                <p class="mr-case-text">Marraskuulle futuuri odotti 30.10. hintaa 11,33&nbsp;c/kWh, ja toteutunut hinta oli 9&nbsp;% halvempi. Joulukuu alkoi halpana: 1.–5.12. pörssisähkö maksoi keskimäärin 5,4&nbsp;c/kWh, ja sääennusteen mukaan ensimmäinen viikko on normaalia lämpimämpi ja toinen tavallinen. Joulukuu jää futuuria halvemmaksi, mutta tammi–helmikuun riski ei pienene.</p>
            </div>
            <div class="mr-forecast">
                <p class="mr-caps mr-caps--fixed">Sopimushinnat</p>
                <dl class="mr-forecast-values">
                    <div class="mr-forecast-wide">
                        <dt>Määräaikaiset vuodenvaihteeseen</dt>
                        <dd>Ennallaan</dd>
                        <dd class="mr-forecast-note"><a href="/sahkosopimus/sahkon-hintaennuste" class="vk-focus">Voltikan hintaennuste</a></dd>
                    </div>
                    <div class="mr-forecast-wide">
                        <dt>Kvartaalisähkön mediaani 1.1.2027</dt>
                        <dd class="mr-num--high">13,17 → 16,9&nbsp;c</dd>
                        <dd class="mr-forecast-note">Tammi–maaliskuun futuuri on selvästi korkeampi kuin loka–joulukuun futuuri oli syyskuun lopussa.</dd>
                    </div>
                </dl>
                <p class="mr-case-text">Lokakuun katsaus ennusti marraskuun jäävän futuuria halvemmaksi ja määräaikaisten hintojen pysyvän ennallaan. Molemmat toteutuivat. Olkiluoto 3 palasi vuosihuollosta 17.11., kuusi päivää ennustettua myöhemmin.</p>
            </div>
            <div class="mr-forecast">
                <p class="mr-caps">Tulossa</p>
                <ul class="mr-events">
                    <li><span class="mr-event-date">7.12.</span> <span>TVO:n ilmoituksen mukaan Olkiluoto 3 palaa verkkoon.</span></li>
                    <li><span class="mr-event-date">1.1.2027</span> <span>Kvartaalisopimukset saavat uudet hinnat.</span></li>
                    <li><span class="mr-event-date">huhti 2027</span> <span>Olkiluoto 2:n teho on rajoitettu siihen asti.</span></li>
                </ul>
            </div>
        </section>

        {{-- 6 · Method and sources --}}
        <section class="mr-method" aria-labelledby="nain-laskimme">
            <h2 id="nain-laskimme" class="mr-sub-title">Näin laskimme</h2>
            <p class="mr-caps">Kotien sähkölaskut</p>
            <dl class="mr-method-rows">
                <div><dt>Mitä lasku sisältää</dt><dd>Sähköenergian ja sähköveron (2,918&nbsp;c/kWh alv mukaan lukien). Siirtomaksut eivät ole mukana.</dd></div>
                <div><dt>Kodit</dt><dd>Fingridin Datahub kertoo, kuinka paljon keskimääräinen kerrostaloasunto, pientalo ilman sähkölämmitystä ja sähkölämmitteinen pientalo kuluttavat sähköä kunakin tuntina: noin 2&nbsp;100, 6&nbsp;800 ja 11&nbsp;100&nbsp;kWh vuodessa. Jos kulutat enemmän, energian ja sähköveron osuus kasvaa samassa suhteessa. Perusmaksu pysyy samana. Marraskuun Datahub-luvut päättyvät 30.11. kello 1; saman päivän muut tunnit saavat edellisen päivän kulutuksen.</dd></div>
                <div><dt>Tulevat hinnat</dt><dd>Kunkin kuukauden hintataso on Suomen sähköfutuuri 30.11.2026. Tuntien vaihtelu tulee kolmesta menneestä talvesta: jokainen tuleva tunti saa saman päivän ja kellonajan hinnan ja kulutuksen menneeltä talvelta, siirrettynä futuurin tasolle. Kylmä talvi tarkoittaa talven 2023–24 säätä.</dd></div>
                <div><dt>Toinen ja kolmas vuosi</dt><dd>Futuurit kvartaaleittain syyskuuhun 2028 sekä vuosifutuurit 2028 ja 2029. Kulutus ja tuntien vaihtelu ovat samat kuin ensimmäisenä vuonna, ja kiinteä hinta pysyy samana koko sopimuskauden.</dd></div>
                <div><dt>Sopimukset</dt><dd>Tyypillinen pörssisähkö: marginaali 0,50&nbsp;c/kWh ja perusmaksu 4,12&nbsp;€/kk; tyypillinen 12 kuukauden kiinteä hinta 12,14&nbsp;c/kWh ja 4,56&nbsp;€/kk (mediaanit 1.12.). Edullisimmat: kaikki 1.12. koko maassa tarjolla olleet kotitaloussopimukset samalla laskentamoottorilla kuin Voltikan vertailu, normaalihinnoilla ilman kampanjaetuja.</dd></div>
                <div><dt>Kvartaalisähkö 1.1.</dt><dd>Uusi hinta on nykyinen hinta, johon lisätään tammi–maaliskuun futuurin ero siihen loka–joulukuun futuuriin, jolla nykyinen hinta asetettiin.</dd></div>
                <div><dt>Voltikan hintaindeksi</dt><dd>Koko maassa tarjolla olevien kiinteiden, toistaiseksi voimassa olevien sekä kvartaali- ja kuukausihintaisten sopimusten energiahintojen painotettu keskiarvo. Kukin myyjän sopimusryhmä on mukana yhdellä hinnalla, ja ryhmien painot ovat kiinteät. Pörssisähkö ei ole mukana.</dd></div>
            </dl>
            <p class="mr-caps mr-sources-title">Lähteet</p>
            <p class="mr-sources">Pörssisähkö ja ydinvoiman häiriöilmoitukset: ENTSO-E Transparency Platform ja TVO. Kulutus: Fingrid Datahub (aineisto 364) ja Fingridin avoin data (CC BY 4.0); marraskuun Datahub-luvut ovat alustavia noin 11.12. asti. Sää: <a href="https://open-meteo.com/" class="vk-focus" rel="noopener">Weather data by Open-Meteo.com</a> (ERA5, ECMWF); marraskuun lämpötila 1.–28.11. Vesi ja kaasu: NVE, GIE AGSI. Sopimukset: Voltikan päivittäin keräämät kotitaloussopimusten hinnat. Futuurit: EEX, Finnish Power Base -päätöskurssit, alv 25,5&nbsp;%. Sähkövero: Verohallinto. Julkaistut luvut on jäädytetty 5.12.2026.</p>
        </section>
    </article>
</div>

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    @vite(['resources/js/market-review-charts.js', 'resources/js/contract-price-statistics.js'])
@endpush
