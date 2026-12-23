{{-- Figure 3: the price index of each day. Variables as in bill-outlook; $data: kuva-3.json. --}}
@use('App\Support\MarketReviewFigures', 'Figures')
            <x-market-review.figure number="3" :caption="$caption">
                <ul class="data-legend mr-index-legend" aria-hidden="true">
                    @foreach ($data['series'] as $i => $series)
                        <li><x-ink.series-line :label="$series['label']" :lead="$i === 0 ? 'var(--color-fox)' : null" /><span>{{ $series['label'] }}</span></li>
                    @endforeach
                </ul>
                <div
                    wire:ignore
                    data-line-chart="seller-set-index"
                    data-chart-skin="ink"
                    class="relative h-72 w-full select-none"
                    role="img"
                    aria-label="Viivakaavio: Voltikan hintaindeksi ja sen kolme sopimusryhmää päivittäin {{ Figures::period($data['x']) }}. {{ $finding }}"
                >
                    <script type="application/json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Voltikan hintaindeksi päivittäin {{ Figures::period($data['x']) }}, c/kWh</caption>
                        <thead>
                            <tr>
                                <th scope="col">Päivä</th>
                                @foreach ($data['series'] as $series)
                                    <th scope="col" class="is-num">{{ $series['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['x'] as $i => $timestamp)
                                <tr>
                                    <th scope="row">{{ Figures::day($timestamp) }}</th>
                                    @foreach ($data['series'] as $series)
                                        <td class="is-num">{{ Figures::number($series['values'][$i], 2) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
