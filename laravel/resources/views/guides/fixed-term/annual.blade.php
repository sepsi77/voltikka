<section class="vk-lr-figure" aria-labelledby="annual-heading">
    <x-site.section-heading id="annual-heading" wave="300">Mitä eri sopimustyypit maksavat vuodessa?</x-site.section-heading>

    @if (! $fixedTwelveAnnual || empty($annual['chart']['labels']))
        <p class="vk-lr-empty">Vuosikustannusten vertailu ei ole juuri nyt saatavilla.</p>
    @else
        <p id="annual-comparison-takeaway" class="vk-lr-text">
            <strong>Mediaanin perusteella halvin on {{ lcfirst($lowestAnnual['label']) }}. Vuosikustannus on {{ $fmt($lowestAnnual['median'], 0) }} €.
            @if ($lowestAnnual['consumption_effect_ignored'] ?? false)
                @if ($lowestAnnual['base_only_count'] === $lowestAnnual['contract_count'])
                    Kulutusvaikutus oletetaan nollaksi.
                @else
                    {{ number_format($lowestAnnual['base_only_count'], 0, ',', ' ') }} sopimuksen kulutusvaikutus oletetaan nollaksi.
                @endif
            @endif</strong>
        </p>
        <p class="vk-lr-text">Kiinteä 12 kuukauden sopimus on vertailun lähtökohta, mutta vertailu ei oleta sen olevan halvin. Kaaviossa näkyvät vain sopimustyypit, joille koko seuraavan 12 kuukauden kustannus voidaan arvioida.</p>
        @if (($resetComparison['state'] ?? null) === 'complete' && ($resetComparison['low_sample'] ?? false))
            <p class="vk-lr-text">Jaksoittain vaihtuvia sopimuksia on mukana alle 10. Tulos voi muuttua paljon jo muutaman sopimuksen myötä, joten sitä pitää tulkita varovasti.</p>
        @endif

        <div class="flex flex-col gap-3">
            <div class="vk-lr-legend" aria-label="Vuosikustannuskaavion selite">
                <span class="vk-lr-legend-item"><span class="vk-lr-swatch" style="--lr-swatch: var(--color-fox)" aria-hidden="true"></span><span>Kiinteä 12 kk, vertailukohta</span></span>
                <span class="vk-lr-legend-item"><span class="vk-lr-swatch" style="--lr-swatch: var(--color-ink-muted)" aria-hidden="true"></span><span>Muut vuosikustannukset</span></span>
            </div>
            <div class="vk-lr-chart" style="height: 360px;">
                <canvas
                    id="fixedAnnualComparisonChart"
                    data-chart="{{ json_encode($annual['chart']) }}"
                    role="img"
                    aria-label="Sopimustyyppien arvioitujen vuosikustannusten mediaanit 5 000 kilowattitunnin kulutuksella."
                    aria-describedby="annual-comparison-takeaway"
                ></canvas>
            </div>
        </div>

        <details class="vk-lr-details">
            <summary>Näytä tarkemmat vuosikustannukset</summary>
            <p class="vk-lr-note mt-3">p20–p80 on listattujen hintojen keskimmäinen 60 %. Sen ulkopuolelle jää edullisin ja kallein viidennes.</p>
            <div class="vk-lr-table-wrap">
                <table class="vk-lr-table min-w-[48rem]">
                    <caption class="sr-only">Arvioidut vuosikustannukset ja niiden rajaukset.</caption>
                    <thead>
                        <tr>
                            <th scope="col">Sopimustyyppi</th>
                            <th scope="col" class="is-num">p20</th>
                            <th scope="col" class="is-num">Mediaani</th>
                            <th scope="col" class="is-num">p80</th>
                            <th scope="col" class="is-num">Sopimuksia</th>
                            <th scope="col">Huomio</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($annualRows as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td class="is-num">{{ $fmt($row['p20'], 0) }} €</td>
                                <td class="is-num is-strong">{{ $fmt($row['median'], 0) }} €</td>
                                <td class="is-num">{{ $fmt($row['p80'], 0) }} €</td>
                                <td class="is-num">{{ number_format($row['contract_count'], 0, ',', ' ') }}</td>
                                <td class="!whitespace-normal">{{ $annualCaveats[$row['caveat']] }} @if (($row['consumption_effect_ignored'] ?? false) && $row['caveat'] !== 'consumption_effect_ignored') {{ number_format($row['base_only_count'], 0, ',', ' ') }} sopimuksen kulutusvaikutus oletetaan nollaksi. @endif @if ($row['low_sample']) Aineisto on pieni, alle 10 sopimusta. @endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
@include('guides.fixed-term.chart-scripts')
