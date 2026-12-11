{{--
    One network area on /postinumerolotto (VOL-77): seller and price, annual cost and torkkumaksu
    per preset, municipalities and sources. The full list and the postcode result both use this
    block (user decision 2026-12-12: one block per network area instead of a wide table, which hid
    the figures behind a horizontal scroll). Each part carries data-field for the page tests.
    Expects $row (a DefaultSupplyTable::rows() row), $areas and $presets.
--}}
@php
    use App\Support\DefaultSupplyTable as Table;
@endphp
<article class="ds-area" data-default-supply-area>
    <h3 class="ds-area-name" data-field="Verkkoalue">{{ $row['network_company'] }}</h3>
    <p class="ds-area-towns" data-field="Kunnat">
        @if ($row['municipalities_source_url'] === null)
            Verkkoyhtiö ei julkaise alueensa kuntia.
        @else
            {{ Table::municipalitiesText($row) }}
        @endif
    </p>
    <p class="vk-lr-text vk-lr-text--small" data-field="Myyjä ja sopimus">
        Toimitusvelvollinen myyjä on {{ $row['seller'] }} ja sopimus {{ $row['product'] }}:
        {{ Table::cents($row['headline_tariff']['cents_per_kwh']) }}&nbsp;c/kWh ja
        {{ Table::fee($row['headline_tariff']) }}, {{ Table::priceValidity($row, $areas->referenceDate()) }}.
        @if (Table::assumedSentence($row))
            Vuosikustannus: {{ Table::assumedSentence($row) }}.
        @endif
    </p>
    @if ($row['tariff_at_check'])
        {{-- The tariff in force on the check date, labelled by its own dates (never "nyt"). --}}
        <p class="ds-area-sub" data-field="Tarkistuspäivän hinta">
            Hinta {{ Table::validity($row['tariff_at_check'], $row, $areas->referenceDate()) }}:
            {{ Table::cents($row['tariff_at_check']['cents_per_kwh']) }}&nbsp;c/kWh ja {{ Table::fee($row['tariff_at_check']) }}.
        </p>
    @endif
    @if ($row['note'])
        <p class="ds-area-sub" data-field="Huomio">{{ $row['note'] }}</p>
    @endif
    <dl class="ds-result-figures">
        @foreach ($presets as $kwh)
            @php($preset = $row['presets'][$kwh])
            <div data-field="{{ Table::kwh($kwh) }} kWh">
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
    <p class="ds-area-sub" data-field="Lähde">
        Hinta: <a href="{{ $row['source_url'] }}" rel="nofollow noopener" target="_blank" class="vk-focus underline">myyjän sivu</a>, tarkistettu {{ Table::date($row['checked_on']) }}.
        @if ($row['municipalities_source_url'] !== null)
            Kunnat: <a href="{{ $row['municipalities_source_url'] }}" rel="nofollow noopener" target="_blank" class="vk-focus underline">verkkoyhtiön sivu</a>, tarkistettu {{ Table::date($row['municipalities_checked_on']) }}.
        @endif
    </p>
</article>
