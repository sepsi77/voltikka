{{--
    /postinumerolotto (VOL-77): default-supply (toimitusvelvollinen) electricity by network area.
    Rendered by App\Http\Controllers\DefaultSupplyController (plain GET, no Livewire). @component
    renders layouts.app around this content after it, so the action strip's @push('scripts')
    reaches the layout's stack. Figures come only from App\Support\DefaultSupplyTable (the same
    projection as the CSV); this view formats, it never calculates.
--}}
@php
    use App\Support\DefaultSupplyAreas;
    use App\Support\DefaultSupplyTable as Table;

    $presets = DefaultSupplyAreas::PRESETS;
    $referenceDate = Table::date($areas->referenceDate());
    $comparatorDate = $hasComparator ? Table::date($areas->comparatorCheckedOn()) : null;
    $pendingNote = 'Vertailu halvimpaan määräaikaiseen sopimukseen lisätään, kun se on tarkistettu.';
    $place = $lookup === null ? null : trim($lookup['postcode'].' '.$lookup['place']
        .($lookup['municipality'] && $lookup['municipality'] !== $lookup['place'] ? ', '.$lookup['municipality'] : ''));
        $comparatorSentence = $hasComparator ? "Torkkumaksu on laskettu halvimman määräaikaisen sopimuksen {$comparatorDate} hinnasta." : null;
    // A matched postcode (whole or split) narrows the list to its candidate areas, in list order.
    $filtered = in_array($lookup['status'] ?? null, ['whole', 'split'], true);
    $shown = $filtered ? array_values(array_filter($rows, fn (array $row) => in_array($row['network_company'], $matched, true))) : $rows;
    $annual5000 = array_map(fn (array $row) => $row['presets'][5000]['annual_cost_display'], $rows);
    // The explainer states the range only when the areas differ; null without rows.
    $cheapest = $annual5000 === [] ? null : min($annual5000);
    $dearest = $annual5000 === [] ? null : max($annual5000);
@endphp
@component('layouts.app', [
    'title' => 'Sähkön postinumerolotto: toimitusvelvollinen sähkö verkkoalueittain | Voltikka',
    'metaDescription' => 'Toimitusvelvollisen sähkön hinta riippuu verkkoalueesta. Katso postinumerollasi, mitä sopimus maksaa vuodessa ja paljonko säästät halvimmalla määräaikaisella.',
    'canonical' => $canonical,
    'robots' => $robots,
    'ogArt' => 'fox-compass',
])
<div>
    <x-site.longread-hero variant="article" tone="light" figure="fox-compass" figure-width="440" figure-height="440" :drift="false" class="ds-hero">
        <h1 class="ds-h1">
            <span class="vk-lr-kicker">Toimitusvelvollinen sähkö verkkoalueittain</span><span class="sr-only">: </span>
            <span class="vk-lr-title">Sähkön postinumerolotto</span>
        </h1>
        <x-ink.wave width="560" stroke="5" class="vk-lr-title-wave" />
        <p class="vk-lr-hero-lead">
            Toimitusvelvollinen sähkö on alueen sähkönmyyjän perussopimus, johon moni päätyy vertailematta.
            Sen hinta riippuu verkkoalueesta eli siitä, missä asut. Torkkumaksu on summa, jonka
            maksat sillä vuodessa enemmän kuin halvimmalla vähintään 12 kuukauden määräaikaisella sopimuksella.
        </p>
    </x-site.longread-hero>

    <x-page-action-strip />

    <div class="vk-wrap vk-lr-page ds-page">
        <nav class="vk-crumbs" aria-label="Breadcrumb">
            <ol>
                <li><a href="/" class="vk-focus">Etusivu</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="/sahkosopimus" class="vk-focus">Sähkösopimukset</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page">Sähkön postinumerolotto</li>
            </ol>
        </nav>

        {{-- What the default contract is and how a household ends up on it (user request 2026-12-12). --}}
        <section id="mita-se-on" class="vk-lr-section ds-explainer" aria-labelledby="ds-explainer-title">
            <x-site.section-heading id="ds-explainer-title" size="sub">Mitä toimitusvelvollinen sähkö tarkoittaa?</x-site.section-heading>
            <div class="ds-explainer-grid">
                <div>
                    <h3 class="ds-explainer-head">Alueen oletussopimus</h3>
                    <p class="vk-lr-text vk-lr-text--small">
                        Jokaisella sähköverkkoalueella on yksi toimitusvelvollinen myyjä, yleensä alueen suurin
                        sähkönmyyjä. Sen on myytävä sähköä alueen kotitalouksille julkisella hinnalla. Myyjä päättää
                        hinnan itse.
                        @if ($rows !== [] && $cheapest < $dearest)
                            Hinnat eroavat paljon: {{ Table::kwh(5000) }}&nbsp;kWh:n vuosikulutuksella
                            {{ Table::euros($cheapest) }}&nbsp;eurosta {{ Table::euros($dearest) }}&nbsp;euroon vuodessa.
                        @endif
                    </p>
                </div>
                <div>
                    <h3 class="ds-explainer-head">Näin sille päätyy</h3>
                    <p class="vk-lr-text vk-lr-text--small">
                        Uuteen asuntoon tarvitset aina sähkösopimuksen; ilman sitä verkkoyhtiö voi katkaista sähköt.
                        Moni tilaa sähkön muuttaessaan alueen tutulta sähköyhtiöltä vertailematta ja päätyy sen
                        toimitusvelvolliseen sopimukseen. Sopimus jatkuu, kunnes vaihdat sen, eikä lasku kerro, että
                        sama sähkö olisi saatavilla halvemmalla.
                    </p>
                </div>
                <div>
                    <h3 class="ds-explainer-head">Näin siitä pääsee</h3>
                    <p class="vk-lr-text vk-lr-text--small">
                        Toimitusvelvollinen sopimus on toistaiseksi voimassa, joten voit vaihtaa milloin tahansa.
                        Valitse uusi sopimus, ja uusi myyjä hoitaa vaihdon. Siirtomaksu ei muutu: maksat sen
                        verkkoyhtiölle, valitsitpa minkä myyjän tahansa.
                        <a href="/sahkosopimus" class="vk-inked-link vk-focus">Vertaa sähkösopimuksia →</a>
                    </p>
                </div>
            </div>
        </section>

        {{-- Postcode search: a plain GET form. A matched postcode narrows the list below to its areas. --}}
        <section id="hae" class="vk-lr-section ds-lookup" aria-labelledby="ds-lookup-title">
            <x-site.section-heading id="ds-lookup-title" size="sub">Hae oma alueesi</x-site.section-heading>
            <form method="get" action="/postinumerolotto#hae" class="ds-form">
                <label for="ds-postinumero" class="vk-form-label">Postinumero</label>
                <span id="ds-postinumero-hint" class="vk-form-hint">Viisi numeroa</span>
                <div class="ds-form-row">
                    <input
                        id="ds-postinumero"
                        name="postinumero"
                        type="text"
                        inputmode="numeric"
                        pattern="\d{5}"
                        maxlength="5"
                        autocomplete="postal-code"
                        value="{{ $lookup['input'] ?? '' }}"
                        aria-describedby="ds-postinumero-hint{{ ($lookup['status'] ?? null) === 'invalid' ? ' ds-postinumero-error' : '' }}"
                        aria-invalid="{{ ($lookup['status'] ?? null) === 'invalid' ? 'true' : 'false' }}"
                        class="vk-input ds-input"
                    >
                    <button type="submit" class="vk-inked-link vk-focus">Hae alue →</button>
                </div>
            </form>

            @if ($lookup !== null)
                <div class="ds-result" data-default-supply-result="{{ $lookup['status'] }}">
                    @switch ($lookup['status'])
                        @case('invalid')
                            <p id="ds-postinumero-error" class="vk-notice" role="alert">Postinumerossa on viisi numeroa. Tarkista numero.</p>
                            @break
                        @case('unknown')
                            <p class="vk-notice" role="alert">Postinumeroa {{ $lookup['input'] }} ei löytynyt. Tarkista numero.</p>
                            @break
                        @case('unchecked')
                            <p class="ds-result-place">{{ $place }}</p>
                            <p class="vk-lr-text">
                                Emme pysty kertomaan tämän postinumeron verkkoaluetta. Verkkoyhtiösi nimi lukee sähkön
                                siirtolaskussa; etsi se alla olevasta listasta. Jos verkkoyhtiötäsi ei ole listassa, emme
                                ole vielä tarkistaneet sen alueen hintaa.
                            </p>
                            @break
                        @default
                            <p class="ds-result-place">{{ $place }}</p>
                            @if ($lookup['status'] === 'split')
                                <p class="vk-lr-text">
                                    @if (count($lookup['candidates']) > 1)
                                        Kunnassa on useampi verkkoalue, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.
                                    @else
                                        Alla oleva verkkoalue kattaa vain osan kunnasta, joten toimitusvelvollinen sopimuksesi riippuu
                                        osoitteesta. Kunnan muut verkkoalueet eivät ole vielä haussa.
                                    @endif
                                    Verkkoyhtiösi nimi lukee sähkön siirtolaskussa.
                                </p>
                            @endif
                    @endswitch
                </div>
            @endif
        </section>

        <section id="alueet" class="vk-lr-section ds-areas-section" aria-labelledby="ds-areas-title">
            <x-site.section-heading id="ds-areas-title">
                {{ match (true) {
                    ! $filtered => 'Toimitusvelvollinen sähkö verkkoalueittain',
                    $lookup['status'] === 'whole' => 'Postinumerosi verkkoalue',
                    count($shown) > 1 => 'Mahdolliset alueesi',
                    default => 'Mahdollinen alueesi',
                } }}
                <x-slot:actions>
                    @if ($filtered)
                        <a href="/postinumerolotto#alueet" class="vk-inked-link vk-focus">Kaikki {{ count($rows) }} verkkoaluetta</a>
                    @else
                        <a href="/postinumerolotto.csv" class="vk-inked-link vk-focus" download>Lataa CSV</a>
                    @endif
                </x-slot:actions>
            </x-site.section-heading>
            <p class="vk-lr-text vk-lr-text--small">
                @unless ($filtered)
                    Kallein ensin {{ Table::kwh(5000) }}&nbsp;kWh:n vuosikulutuksella.
                @endunless
                Hinnat ovat voimassa {{ $referenceDate }}, ellei hinnan kohdalla ole muuta voimassaoloaikaa.
                @if ($hasComparator)
                    {{ $comparatorSentence }}
                @else
                    {{ $pendingNote }}
                @endif
            </p>

            @if ($shown === [])
                <p class="vk-lr-empty">Tarkistettuja verkkoalueita ei vielä ole.</p>
            @else
                <div class="ds-areas">
                    @foreach ($shown as $row)
                        @include('default-supply.area', ['row' => $row])
                    @endforeach
                </div>
            @endif
        </section>

        @if ($hasComparator)
            <section id="vertailu" class="vk-lr-section" aria-labelledby="ds-comparator-title">
                <x-site.section-heading id="ds-comparator-title" size="sub">Halvin määräaikainen sopimus</x-site.section-heading>
                <p class="vk-lr-text vk-lr-text--small">
                    Halvimmat koko Suomessa myytävät kotitalouksien määräaikaiset sopimukset, joiden kesto on vähintään
                    12 kuukautta. Hinnat tarkistimme {{ $comparatorDate }}; luku on sopimuksen 12 kuukauden hinta
                    kyseisellä kulutuksella:
                </p>
                <ul class="vk-lr-list ds-comparators">
                    @foreach ($presets as $kwh)
                        @php($comparator = $areas->comparator($kwh))
                        <li>
                            <b>{{ Table::kwh($kwh) }}&nbsp;kWh:</b>
                            @if ($comparator['total_eur'] === null)
                                tarkistamatta
                            @else
                                @if ($comparator['contract_id'] !== null && isset($comparatorLinks[$comparator['contract_id']]))
                                    <a href="{{ Table::contractUrl($comparator['contract_id'], $kwh) }}" class="vk-inked-link vk-focus">{{ $comparator['contract_name'] }}</a>,
                                @else
                                    {{ $comparator['contract_name'] }},
                                @endif
                                {{ $comparator['seller'] }},
                                {{ Table::euros(DefaultSupplyAreas::euros($comparator['total_eur'])) }}&nbsp;€
                                @php($source = Table::source($comparator['source']))
                                (lähde:
                                @if ($source['url'] !== null)
                                    <a href="{{ $source['url'] }}" class="vk-inked-link vk-focus" rel="noopener">{{ $source['label'] }}</a>)
                                @else
                                    {{ $source['label'] }})
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section id="nain-laskimme" class="vk-lr-section" aria-labelledby="ds-method-title">
            <x-site.section-heading id="ds-method-title" size="sub">Näin laskimme</x-site.section-heading>
            <ul class="vk-lr-list">
                <li class="vk-lr-text vk-lr-text--small">Hinnat ovat myyjien julkaisemia kuluttajahintoja, ja niissä on mukana arvonlisävero 25,5&nbsp;%.</li>
                <li class="vk-lr-text vk-lr-text--small">
                    Vuosikustannus lasketaan kuukausittain 12 kuukaudelta {{ $referenceDate }} alkaen: kuukauden kulutus
                    (vuosikulutus / 12) kertaa sinä kuukautena voimassa oleva energian hinta plus kuukauden perusmaksu.
                    Mukana ovat myyjän ilmoittamat hinnanmuutokset. Jos jollekin kuukaudelle ei ole julkaistua hintaa,
                    oletamme edellisen hinnan jatkuvan ja kerromme sen alueen kohdalla. Vuodessa ilmoitettu perusmaksu jaetaan kahdelletoista kuukaudelle. Luku on vuoden hinta
                    näillä hinnoilla, ei laskuennuste.
                </li>
                <li class="vk-lr-text vk-lr-text--small">Kun perusmaksu riippuu pääsulakkeen koosta, käytämme pienimmän pääsulakkeen maksua.</li>
                <li class="vk-lr-text vk-lr-text--small">Mukana on vain yleissähkö. Aika- ja kausisähköä emme vertaa.</li>
                <li class="vk-lr-text vk-lr-text--small">Jos myyjä ei ole vielä julkaissut {{ $referenceDate }} alkavaa hintaa, käytämme viimeisintä ennen {{ $referenceDate }} voimassa olevaa julkaistua hintaa ja kerromme alueen kohdalla sen voimassaoloajan.</li>
                <li class="vk-lr-text vk-lr-text--small">
                    Vertailusopimus on halvin koko Suomessa myytävä kotitalouksien määräaikainen sopimus, jonka kesto on
                    vähintään 12 kuukautta. Sen 12 kuukauden hinnassa ovat mukana sopimuksen ilmoitetut hinnanmuutokset ja
                    alennukset. Torkkumaksu lasketaan samalla kulutuksella ennen pyöristystä.
                </li>
                <li class="vk-lr-text vk-lr-text--small">Siirtomaksut eivät ole mukana: ne maksat verkkoyhtiölle, valitsitpa minkä sähkösopimuksen tahansa.</li>
                <li class="vk-lr-text vk-lr-text--small">Alueen kunnat ovat verkkoyhtiön omalta sivulta. Jos verkkoyhtiö ei julkaise kuntiaan, aluetta ei voi hakea postinumerolla.</li>
                <li class="vk-lr-text vk-lr-text--small">Tarkistimme jokaisen alueen hinnat myyjän omalta sivulta. Tarkistuspäivä on alueen kohdalla lähteen vieressä.</li>
            </ul>
        </section>

        <x-page-feedback page-type="default_supply" />
    </div>
</div>
@endcomponent
