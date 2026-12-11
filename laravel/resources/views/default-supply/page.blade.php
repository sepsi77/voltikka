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
    $priceLabel = fn (array $row) => $row['headline_covers_reference_date'] ? null : Table::validity($row['headline_tariff'], $row, $areas->referenceDate());
    $comparatorSentence = $hasComparator ? "Torkkumaksu on laskettu halvimman määräaikaisen sopimuksen {$comparatorDate} hinnasta." : null;
    $matchLabel = ($lookup['status'] ?? null) === 'whole' ? 'Postinumerosi alue' : 'Mahdollinen alueesi';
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
            Toimitusvelvollinen sähkö on sopimus, jonka saat alueellasi, jos et ole valinnut sopimusta itse.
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

        <p class="vk-lr-intro">
            Jos ostat sähkösi toimitusvelvollisella sopimuksella, vertaa sopimuksia ja valitse itse.
            <a href="/sahkosopimus" class="vk-inked-link vk-focus">Vertaa sähkösopimuksia →</a>
        </p>

        {{-- Postcode lookup: a plain GET form, no Livewire binding. --}}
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
                                siirtolaskussa; etsi sen rivi alla olevasta taulukosta. Jos verkkoyhtiötäsi ei ole
                                taulukossa, emme ole vielä tarkistaneet sen alueen hintaa.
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
                            @foreach ($lookup['candidates'] as $row)
                                <div class="ds-result-area">
                                    <p class="ds-result-name">{{ $row['network_company'] }}</p>
                                    <p class="vk-lr-text vk-lr-text--small">
                                        Toimitusvelvollinen myyjä on {{ $row['seller'] }} ja sopimus {{ $row['product'] }}:
                                        {{ Table::cents($row['headline_tariff']['cents_per_kwh']) }}&nbsp;c/kWh ja
                                        {{ Table::fee($row['headline_tariff']) }}, {{ Table::priceValidity($row, $areas->referenceDate()) }}.
                                        @if (Table::assumedSentence($row))
                                            Vuosikustannus: {{ Table::assumedSentence($row) }}.
                                        @endif
                                    </p>
                                    @if ($row['note'])
                                        <p class="vk-lr-note">{{ $row['note'] }}</p>
                                    @endif
                                    <dl class="ds-result-figures">
                                        @foreach ($presets as $kwh)
                                            @php($preset = $row['presets'][$kwh])
                                            <div>
                                                <dt>{{ Table::kwh($kwh) }}&nbsp;kWh vuodessa</dt>
                                                <dd>
                                                    {{ Table::euros($preset['annual_cost_display']) }}&nbsp;€
                                                    @if (Table::torkkumaksuText($preset) !== null)
                                                        <span @class(['ds-result-torkku', 'is-words' => ! $preset['has_torkkumaksu']])>{{ $preset['has_torkkumaksu'] ? 'torkkumaksu ' : '' }}{{ Table::torkkumaksuText($preset) }}</span>
                                                    @endif
                                                </dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                    @if ($hasComparator)
                                        <p class="vk-lr-note">{{ $comparatorSentence }}</p>
                                    @endif
                                </div>
                            @endforeach
                    @endswitch
                </div>
            @endif
        </section>

        <section id="taulukko" class="vk-lr-section ds-table-section" aria-labelledby="ds-table-title">
            <x-site.section-heading id="ds-table-title">
                Toimitusvelvollisen sähkön hinta verkkoalueittain
                <x-slot:actions>
                    <a href="/postinumerolotto.csv" class="vk-inked-link vk-focus" download>Lataa CSV</a>
                </x-slot:actions>
            </x-site.section-heading>
            <p class="vk-lr-text vk-lr-text--small">
                Kallein ensin 5&nbsp;000&nbsp;kWh:n vuosikulutuksella. Hinnat ovat voimassa {{ $referenceDate }},
                ellei hinnan kohdalla ole muuta voimassaoloaikaa.
                @if ($hasComparator)
                    {{ $comparatorSentence }}
                @else
                    {{ $pendingNote }}
                @endif
            </p>

            @if ($rows === [])
                <p class="vk-lr-empty">Tarkistettuja verkkoalueita ei vielä ole.</p>
            @else
                <div class="vk-lr-table-wrap ds-table-wrap">
                    <table class="vk-lr-table ds-table">
                        <caption class="sr-only">Toimitusvelvollisen sähkön hinta, vuosikustannus @if ($hasComparator)ja torkkumaksu @endif verkkoalueittain</caption>
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2">Verkkoalue</th>
                                <th scope="col" rowspan="2">Myyjä ja sopimus</th>
                                <th scope="col" rowspan="2" class="is-num">Energia c/kWh</th>
                                <th scope="col" rowspan="2" class="is-num">Perusmaksu</th>
                                <th scope="colgroup" colspan="{{ count($presets) }}" class="ds-group">Vuodessa</th>
                                @if ($hasComparator)
                                    <th scope="colgroup" colspan="{{ count($presets) }}" class="ds-group">Torkkumaksu, vertailu {{ $comparatorDate }}</th>
                                @endif
                                <th scope="col" rowspan="2">Kunnat</th>
                                <th scope="col" rowspan="2">Lähde</th>
                            </tr>
                            <tr>
                                @foreach ($hasComparator ? [...$presets, ...$presets] : $presets as $kwh)
                                    <th scope="col" class="is-num">{{ Table::kwh($kwh) }}&nbsp;kWh</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php($isMatch = in_array($row['network_company'], $matched, true))
                                <tr @class(['is-match' => $isMatch]) @if ($isMatch) data-default-supply-match @endif>
                                    <th scope="row" data-label="Verkkoalue">
                                        {{ $row['network_company'] }}
                                        @if ($isMatch)
                                            <span class="ds-match-label">{{ $matchLabel }}</span>
                                        @endif
                                    </th>
                                    <td data-label="Myyjä ja sopimus">
                                        {{ $row['seller'] }}
                                        <span class="ds-sub">{{ $row['product'] }}</span>
                                        @foreach (Table::assumedTexts($row) as $assumed)
                                            <span class="ds-sub ds-held">{{ $assumed }}</span>
                                        @endforeach
                                        @if ($row['note'])
                                            <span class="ds-sub ds-note">{{ $row['note'] }}</span>
                                        @endif
                                    </td>
                                    <td class="is-num" data-label="Energia, c/kWh">
                                        {{ Table::cents($row['headline_tariff']['cents_per_kwh']) }}
                                        @if ($priceLabel($row))
                                            <span class="ds-sub">{{ $priceLabel($row) }}</span>
                                        @endif
                                        @if ($row['tariff_at_check'])
                                            <span class="ds-sub">{{ Table::atCheckCents($row, $areas->referenceDate()) }}</span>
                                        @endif
                                    </td>
                                    <td class="is-num" data-label="Perusmaksu">
                                        {{ Table::fee($row['headline_tariff']) }}
                                        @if ($row['tariff_at_check'] && Table::atCheckFee($row, $areas->referenceDate()))
                                            <span class="ds-sub">{{ Table::atCheckFee($row, $areas->referenceDate()) }}</span>
                                        @endif
                                    </td>
                                    @foreach ($presets as $kwh)
                                        <td class="is-num is-strong" data-label="Vuodessa, {{ Table::kwh($kwh) }} kWh">{{ Table::euros($row['presets'][$kwh]['annual_cost_display']) }}&nbsp;€</td>
                                    @endforeach
                                    @if ($hasComparator)
                                        @foreach ($presets as $kwh)
                                            @php($torkku = Table::torkkumaksuText($row['presets'][$kwh]))
                                            <td @class(['is-num', 'ds-torkku', 'is-words' => $torkku !== null && ! $row['presets'][$kwh]['has_torkkumaksu']]) data-label="Torkkumaksu, {{ Table::kwh($kwh) }} kWh">{{ $torkku ?? 'tarkistamatta' }}</td>
                                        @endforeach
                                    @endif
                                    <td class="ds-towns" data-label="Kunnat">
                                        @if ($row['municipalities_source_url'] === null)
                                            ei julkaistu
                                        @else
                                            {{ Table::municipalitiesText($row) }}
                                            <span class="ds-sub"><a href="{{ $row['municipalities_source_url'] }}" rel="nofollow noopener" target="_blank" class="vk-focus underline">verkkoyhtiön sivu</a>, tarkistettu {{ Table::date($row['municipalities_checked_on']) }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Lähde">
                                        <a href="{{ $row['source_url'] }}" rel="nofollow noopener" target="_blank" class="vk-inked-link vk-focus">Myyjän sivu</a>
                                        <span class="ds-sub">tarkistettu {{ Table::date($row['checked_on']) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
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
                    oletamme edellisen hinnan jatkuvan ja kerromme sen rivillä. Vuodessa ilmoitettu perusmaksu jaetaan kahdelletoista kuukaudelle. Luku on vuoden hinta
                    näillä hinnoilla, ei laskuennuste.
                </li>
                <li class="vk-lr-text vk-lr-text--small">Kun perusmaksu riippuu pääsulakkeen koosta, käytämme pienimmän pääsulakkeen maksua.</li>
                <li class="vk-lr-text vk-lr-text--small">Mukana on vain yleissähkö. Aika- ja kausisähköä emme vertaa.</li>
                <li class="vk-lr-text vk-lr-text--small">Jos myyjä ei ole vielä julkaissut {{ $referenceDate }} alkavaa hintaa, käytämme viimeisintä ennen {{ $referenceDate }} voimassa olevaa julkaistua hintaa ja kerromme rivillä sen voimassaoloajan.</li>
                <li class="vk-lr-text vk-lr-text--small">
                    Vertailusopimus on halvin koko Suomessa myytävä kotitalouksien määräaikainen sopimus, jonka kesto on
                    vähintään 12 kuukautta. Sen 12 kuukauden hinnassa ovat mukana sopimuksen ilmoitetut hinnanmuutokset ja
                    alennukset. Torkkumaksu lasketaan samalla kulutuksella ennen pyöristystä.
                </li>
                <li class="vk-lr-text vk-lr-text--small">Siirtomaksut eivät ole mukana: ne maksat verkkoyhtiölle, valitsitpa minkä sähkösopimuksen tahansa.</li>
                <li class="vk-lr-text vk-lr-text--small">Alueen kunnat ovat verkkoyhtiön omalta sivulta. Jos verkkoyhtiö ei julkaise kuntiaan, aluetta ei voi hakea postinumerolla.</li>
                <li class="vk-lr-text vk-lr-text--small">Tarkistimme jokaisen rivin hinnat myyjän omalta sivulta. Tarkistuspäivä on taulukossa lähteen vieressä.</li>
            </ul>
        </section>

        <x-page-feedback page-type="default_supply" />
    </div>
</div>
@endcomponent
