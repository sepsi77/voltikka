{{--
    Default-supply (toimitusvelvollinen) card of a city listing, page 1 (VOL-77). Included by
    livewire/seo-contracts-list.blade.php with $card = SeoContractsList::defaultSupplyCard() and
    $locative (the city name in the locative case). Figures come from DefaultSupplyAreas::rows()
    through the DefaultSupplyTable formatters, the same as /postinumerolotto; this view never
    calculates. whole: the area's contract at 5,000 kWh; split: the candidate areas and a link
    to the postcode lookup. A pending comparator shows no torkkumaksu.
--}}
@php
    use App\Support\DefaultSupplyAreas;
    use App\Support\DefaultSupplyTable as Table;

    $kwh = DefaultSupplyAreas::SORT_PRESET;
    $comparatorDate = $card['comparator_checked_on'] !== null ? Table::date($card['comparator_checked_on']) : null;
@endphp
<section class="ds-city" aria-labelledby="ds-city-title" data-default-supply-card="{{ $card['status'] }}">
    <div>
        <x-site.section-heading id="ds-city-title" :wave="300">Toimitusvelvollinen sähkö {{ $locative }}</x-site.section-heading>
        <p class="vk-seo-subline">Sopimus, jonka saat tällä alueella, jos et ole valinnut sopimusta.</p>
    </div>

    @if ($card['status'] === 'whole')
        @php
            $row = $card['rows'][0];
            $preset = $row['presets'][$kwh];
            $tariff = $row['headline_tariff'];
            $priceDate = $row['headline_covers_reference_date']
                ? 'voimassa '.Table::date($card['reference_date'])
                : 'hinta '.Table::date($row['checked_on']);
        @endphp
        <p class="vk-body">
            Verkkoalue on {{ $row['network_company'] }}. Toimitusvelvollinen myyjä on {{ $row['seller'] }}
            ja sopimus {{ $row['product'] }}.
        </p>
        <dl class="vk-figures">
            <div class="flex flex-col-reverse">
                <dt class="vk-figure-label">Vuodessa {{ Table::kwh($kwh) }}&nbsp;kWh:n kulutuksella</dt>
                <dd class="vk-figure-number" data-default-supply-annual>{{ Table::euros($preset['annual_cost_display']) }}&nbsp;€</dd>
            </div>
            @if ($preset['has_torkkumaksu'] === true)
                <div class="flex flex-col-reverse">
                    <dt class="vk-figure-label">Torkkumaksu, vertailu {{ $comparatorDate }}</dt>
                    <dd class="vk-figure-number" data-default-supply-torkkumaksu>{{ Table::torkkumaksuText($preset) }}</dd>
                </div>
            @endif
        </dl>
        @if ($preset['has_torkkumaksu'] === true)
            <p class="vk-body">
                Torkkumaksu on summa, jonka maksat vuodessa enemmän kuin halvimmalla vähintään 12 kuukauden
                määräaikaisella sopimuksella.
            </p>
        @elseif ($preset['has_torkkumaksu'] === false)
            <p class="vk-body">
                {{ Table::kwh($kwh) }}&nbsp;kWh:n kulutuksella sopimus on {{ Table::torkkumaksuText($preset) }} sopimus (vertailu {{ $comparatorDate }}).
            </p>
        @endif
        <p class="vk-fine-print">
            Energia {{ Table::cents($tariff['cents_per_kwh']) }}&nbsp;c/kWh ja perusmaksu {{ Table::fee($tariff) }}, {{ $priceDate }}.
            @if (Table::heldText($row))
                Vuosikustannus: {{ Table::heldText($row) }}.
            @endif
            @if ($row['note'])
                {{ $row['note'] }}
            @endif
        </p>
        <p><a href="/postinumerolotto" class="vk-inked-link vk-focus">Kaikki verkkoalueet: sähkön postinumerolotto →</a></p>
    @else
        <p class="vk-body">
            @if (count($card['rows']) > 1)
                {{ $locative }} on useampi verkkoalue, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.
            @else
                Tämä verkkoalue kattaa vain osan kunnasta, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.
                Kunnan muita verkkoalueita emme ole vielä tarkistaneet.
            @endif
            Verkkoyhtiösi nimi lukee sähkön siirtolaskussa.
        </p>
        <ul class="vk-rows ds-city-candidates">
            @foreach ($card['rows'] as $row)
                <li data-default-supply-candidate>
                    <b>{{ $row['network_company'] }}:</b> {{ $row['seller'] }}, {{ $row['product'] }}
                </li>
            @endforeach
        </ul>
        <p><a href="/postinumerolotto#hae" class="vk-inked-link vk-focus">Hae alueesi postinumerolla →</a></p>
    @endif
</section>
