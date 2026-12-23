@php(extract(\App\Support\Guides\FixedTermGuide::viewData($articleData)))

<div>
    <x-schema-markup :schemas="[$jsonLdSchema]" />

    {{-- Editorial header (Paper 6HX-0, "also kannattaako-maaraaikainen"): no painted plate, so
         the page passes no heroTone and the top bar sits on its night band above it. --}}
    <x-site.longread-hero variant="article" tone="light" figure="article-fox-fireside" figure-width="560" figure-height="420" :drift="false">
        <div>
            <h1 class="vk-lr-title vk-lr-title--long">Kannattaako määräaikainen sähkösopimus?</h1>
            <x-ink.wave width="520" stroke="5" class="vk-lr-title-wave" />
        </div>
        <p class="vk-lr-hero-lead">
            Vertaamme täysin kiinteähintaista 12 kuukauden sopimusta pörssisähköön, toistaiseksi voimassa olevaan sopimukseen, jaksoittain vaihtuvaan hintaan, kvartaalisähköön ja kulutusvaikutukseen.
        </p>
        <dl class="vk-lr-dates">
            <div>
                <dt>Markkina- ja ennustetiedot päivitetty</dt>
                <dd>{{ $fiDate($dataDate) }}</dd>
            </div>
            <div>
                <dt>Artikkeli tarkistettu</dt>
                <dd>{{ $fiDate($editorialReviewDate) }}</dd>
            </div>
        </dl>
    </x-site.longread-hero>

    <x-page-action-strip />

    <div class="vk-wrap vk-lr-page">
        <nav class="vk-crumbs" aria-label="Breadcrumb">
            <ol>
                <li><a href="/" class="vk-focus">Etusivu</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="/sahkosopimus" class="vk-focus">Sähkösopimukset</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page">Määräaikainen sähkösopimus</li>
            </ol>
        </nav>

        <div class="vk-lr-layout vk-lr-layout--article">
            <x-site.longread-toc title="Tässä artikkelissa" label="Artikkelin sisältö" :items="[
                ['benchmark-heading', 'Mitä luvuissa verrataan?'],
                ['annual-heading', 'Mitä eri sopimustyypit maksavat vuodessa?'],
                ['type-comparisons-heading', 'Miten määräaikainen vertautuu muihin sopimustyyppeihin?'],
                ['current-heading', 'Mikä on kiinteän sähkön hinta nyt?'],
                ['duration-heading', 'Mitä sopimusajan pituus merkitsee?'],
                ['history-heading', 'Miten määräaikaisten sopimusten hinnat ovat muuttuneet?'],
                ['forecast-heading', 'Mitä ennuste kertoo hinnoista?'],
                ['checklist-heading', 'Tarkista nämä ennen tilaamista'],
                ['offers-heading', 'Vertaa määräaikaisia tarjouksia'],
            ]" />

            <article class="vk-lr-article vk-lr-article--wide">
                @include('guides.fixed-term.verdict')

                <section class="vk-lr-section" aria-labelledby="benchmark-heading">
                    <x-site.section-heading id="benchmark-heading" wave="240">Mitä luvuissa verrataan?</x-site.section-heading>
                    <p class="vk-lr-text">
                        Määräaikaisuus kertoo sopimusajan. Se ei yksin kerro, miten hinta määräytyy. Tässä kiinteä 12 kuukauden sopimus toimii vertailukohtana, ja sen energiahinta pysyy samana koko vuoden.
                    </p>
                    <p class="vk-lr-text">
                        Mukana ovat myös pörssisähkö, toistaiseksi voimassa oleva sopimus, jaksoittain vaihtuva hinta, kvartaalisähkö ja kulutusvaikutus. Kiinteät 6 ja 24 kuukauden sopimukset auttavat vertaamaan sopimusaikoja.
                    </p>
                    <p class="vk-lr-text">
                        Vuosikustannus lasketaan seuraaville 12 kuukaudelle 5 000 kWh:n kulutuksella. Se sisältää sähköenergian ja sopimuksen kuukausimaksut. Sähkönsiirto ei kuulu vertailuun. Mediaanikustannus on ryhmän keskimmäinen vuosikustannus.
                    </p>
                </section>

                @include('guides.fixed-term.annual')

                <section class="vk-lr-section" aria-labelledby="type-comparisons-heading">
                    <x-site.section-heading id="type-comparisons-heading" wave="320">Miten määräaikainen vertautuu muihin sopimustyyppeihin?</x-site.section-heading>
                    <p class="vk-lr-text"><strong>Valinta on tasapaino hinnan ja hintariskin välillä.</strong></p>
                    <p class="vk-lr-text">Suurempi hintariski voi tuoda säästöä, jos markkinahinta laskee tai sähkönkäyttö osuu edullisiin aikoihin. Se ei kuitenkaan takaa halvempaa sopimusta.</p>
                </section>

                @include('guides.fixed-term.risk')

                @include('guides.fixed-term.spot')

                @include('guides.fixed-term.open-ended')

                @include('guides.fixed-term.reset')

                @include('guides.fixed-term.quarterly')

                @include('guides.fixed-term.hybrid')

                @include('guides.fixed-term.current')

                @include('guides.fixed-term.duration')

                @include('guides.fixed-term.history')

                @include('guides.fixed-term.forecast')

                <section class="vk-lr-section" aria-labelledby="checklist-heading">
                    <x-site.section-heading id="checklist-heading" wave="280">Tarkista nämä ennen tilaamista</x-site.section-heading>
                    <ul class="vk-lr-rows max-w-[760px]">
                        <li class="grid gap-2 py-5 md:grid-cols-[12rem_minmax(0,1fr)]"><strong class="vk-lr-row-title">Miten hinta määräytyy</strong><span class="vk-lr-text vk-lr-text--small">Tarkista, pysyykö energiahinta samana vai muuttuuko se markkinan, uuden hintajakson tai kulutuksen ajoituksen mukaan.</span></li>
                        <li class="grid gap-2 py-5 md:grid-cols-[12rem_minmax(0,1fr)]"><strong class="vk-lr-row-title">Koko kustannus</strong><span class="vk-lr-text vk-lr-text--small">Laske energian ja kuukausimaksujen vuosikustannus omalla kulutuksellasi.</span></li>
                        <li class="grid gap-2 py-5 md:grid-cols-[12rem_minmax(0,1fr)]"><strong class="vk-lr-row-title">Sopimuksen kesto</strong><span class="vk-lr-text vk-lr-text--small">Valitse sopimusaika, joka sopii omaan tilanteeseesi. Lue myyjän ehdot ennen tilaamista.</span></li>
                        <li class="grid gap-2 py-5 md:grid-cols-[12rem_minmax(0,1fr)]"><strong class="vk-lr-row-title">Mikä on arvio</strong><span class="vk-lr-text vk-lr-text--small">Erota tunnettu energiahinta tulevien markkinahintojen ja hintajaksojen arvioista.</span></li>
                    </ul>
                </section>

                <section class="vk-lr-section" aria-labelledby="offers-heading">
                    <x-site.section-heading id="offers-heading" wave="280">Vertaa määräaikaisia tarjouksia</x-site.section-heading>
                    <p class="vk-lr-text">Mediaanikustannus antaa vertailukohdan. Tarkista tarjouksen vuosikustannus, hinnoittelutapa ja ehdot ennen tilaamista.</p>
                    <div class="vk-lr-actions pt-2">
                        <a href="/sahkosopimus/maaraaikainen" class="vk-action vk-focus"><span>Vertaa kaikkia määräaikaisia →</span><x-ink.wave width="full" stroke="2.6" /></a>
                        <a href="/sahkosopimus/maaraaikainen-6-kk" class="vk-action vk-focus"><span>Vertaa 6 kk:n sopimuksia →</span><x-ink.wave width="full" stroke="2.6" /></a>
                        <a href="/sahkosopimus/maaraaikainen-12-kk" class="vk-action vk-focus"><span>Vertaa 12 kk:n sopimuksia →</span><x-ink.wave width="full" stroke="2.6" /></a>
                        <a href="/sahkosopimus/maaraaikainen-24-kk" class="vk-action vk-focus"><span>Vertaa 24 kk:n sopimuksia →</span><x-ink.wave width="full" stroke="2.6" /></a>
                    </div>
                </section>

                {{-- "Löysitkö etsimäsi?" after the last section, before the byline. --}}
                <x-page-feedback page-type="article" />

                <x-methodology-byline updated="31.8.2026" :inked="true" class="border-t-[1.5px] border-edge pt-6" />
            </article>
        </div>
    </div>
</div>
