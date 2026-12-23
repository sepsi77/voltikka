<section class="vk-lr-figure" aria-labelledby="history-heading">
    <x-site.section-heading id="history-heading" wave="320">Miten määräaikaisten sopimusten hinnat ovat muuttuneet?</x-site.section-heading>
    @if ($historySeries->isEmpty() || $historySeries->every(fn ($series) => empty($series['points'])))
        <p class="vk-lr-empty">Hintahistoriaa ei ole vielä riittävästi.</p>
    @else
        <p id="fixed-history-takeaway" class="vk-lr-text"><strong>{{ $historyLead }}</strong></p>
        <p class="vk-lr-text">Kaavio näyttää täysin kiinteiden 6, 12 ja 24 kuukauden sopimusten viikoittaiset mediaanihinnat enintään viimeisten 12 kuukauden ajalta.</p>
        <p class="vk-lr-text">
            <strong>Tarkat muutokset:</strong>
            @foreach ($historySeries->filter(fn ($series) => !empty($series['summary'])) as $series)
                {{ $series['duration_months'] }} kk:n mediaani
                @if ($series['summary']['direction'] === 'rose') nousi @elseif ($series['summary']['direction'] === 'fell') laski @else pysyi lähes ennallaan @endif
                — alussa {{ $fmt($series['summary']['start_median']) }} c/kWh, lopussa {{ $fmt($series['summary']['end_median']) }} c/kWh{{ $loop->last ? '.' : ';' }}
            @endforeach
        </p>
        <div class="flex flex-col gap-3">
            <div class="vk-lr-legend" aria-label="Hintahistoriakaavion selite">
                <span class="vk-lr-legend-item"><span class="vk-lr-swatch vk-lr-swatch--dash" style="--lr-swatch: var(--color-ink)" aria-hidden="true"></span><span>6 kk, kolmio</span></span>
                <span class="vk-lr-legend-item"><span class="vk-lr-swatch vk-lr-swatch--line" style="--lr-swatch: var(--color-fox)" aria-hidden="true"></span><span>12 kk, ympyrä</span></span>
                <span class="vk-lr-legend-item"><span class="vk-lr-swatch vk-lr-swatch--dash" style="--lr-swatch: var(--color-ink-muted)" aria-hidden="true"></span><span>24 kk, vinoneliö</span></span>
            </div>
            <div class="vk-lr-chart" style="height: 340px;">
                <canvas
                    id="fixedPriceHistoryChart"
                    data-chart="{{ json_encode($historyChart) }}"
                    role="img"
                    aria-label="Täysin kiinteiden 6, 12 ja 24 kuukauden sopimusten viikoittainen mediaanihinta."
                    aria-describedby="fixed-history-takeaway"
                ></canvas>
            </div>
        </div>
        <details class="vk-lr-details">
            <summary>Näytä viikoittaiset hinnat</summary>
            <div class="vk-lr-table-wrap max-h-96 overflow-auto">
                <table class="vk-lr-table min-w-[44rem]">
                    <caption class="sr-only">Täysin kiinteiden sopimusten viikoittaiset energiahinnat ja aineiston koko.</caption>
                    <thead class="sticky top-0 bg-ground"><tr><th scope="col">Viikko alkoi</th><th scope="col">Sopimusaika</th><th scope="col" class="is-num">p20</th><th scope="col" class="is-num">Mediaani</th><th scope="col" class="is-num">p80</th><th scope="col" class="is-num">Sopimuksia</th></tr></thead>
                    <tbody>
                        @foreach ($historySeries as $series)
                            @foreach ($series['points'] as $point)
                                <tr><th scope="row">{{ $fiDate($point['date']) }}</th><td>{{ $series['duration_months'] }} kk</td><td class="is-num">{{ $fmt($point['p20']) }}</td><td class="is-num is-strong">{{ $fmt($point['median']) }}</td><td class="is-num">{{ $fmt($point['p80']) }}</td><td class="is-num">{{ number_format($point['contract_count'], 0, ',', ' ') }}</td></tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
@include('guides.fixed-term.chart-scripts')
