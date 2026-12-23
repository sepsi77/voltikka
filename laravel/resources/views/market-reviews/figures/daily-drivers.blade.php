{{-- Figure 2: price, wind and temperature of each day. Variables as in bill-outlook; $data: kuva-2.json. --}}
@use('App\Support\MarketReviewFigures', 'Figures')
            <x-market-review.figure number="2" :caption="$caption">
                <div class="mr-chart-group" data-review-chart-data>
                    <ul class="mr-legend" aria-hidden="true">
                        <li><span class="mr-key" style="--key: var(--color-cat-spot)"></span>Pörssisähkön vuorokausikeskihinta, c/kWh</li>
                        <li><span class="mr-key mr-key--dash"></span>Kuukauden keskihinta {{ Figures::number($data['price_mean'], 2) }}</li>
                        <li><span class="mr-key" style="--key: var(--color-cat-fixed)"></span>Tuulivoima, GWh</li>
                        <li><span class="mr-key mr-key--split"></span>Lämpötila normaaliin verrattuna, °C: lämpimämpi / kylmempi</li>
                    </ul>
                    <div class="mr-chart-box mr-chart-box--daily">
                        <canvas data-review-chart="daily-drivers" role="img" aria-label="Pörssisähkön vuorokausikeskihinta {{ Figures::month($data['days'], 'ssa') }} sekä tuulivoiman tuotanto ja lämpötila normaaliin verrattuna samoina päivinä. {{ $finding }}"></canvas>
                    </div>
                    <script type="application/json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Pörssisähkö, tuulivoima ja lämpötila päivittäin, {{ Figures::month($data['days']) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Päivä</th>
                                <th scope="col" class="is-num">Pörssisähkö, c/kWh</th>
                                <th scope="col" class="is-num">Tuulivoima, GWh</th>
                                <th scope="col" class="is-num">Lämpötila normaaliin, °C</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['labels'] as $i => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td class="is-num">{{ Figures::number($data['price'][$i], 2) }}</td>
                                    <td class="is-num">{{ Figures::number($data['wind'][$i], 1) }}</td>
                                    <td class="is-num">{{ Figures::signed($data['temperature_anomaly'][$i]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
