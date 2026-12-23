{{--
    Figure 1 of a market review: the monthly bill of two homes. $data: kuva-1.json; $caption: visible
    text or null; $finding: what the figure shows, for a reader who does not see it.
    Keep the indentation: October and November 2026 use these partials, and their output is frozen.
--}}
@use('App\Support\MarketReviewFigures', 'Figures')
            <x-market-review.figure number="1" :caption="$caption">
                <div class="mr-chart-group" data-review-chart-data>
                    <ul class="mr-legend" aria-hidden="true">
                        <li><span class="mr-key" style="--key: var(--color-cat-spot)"></span>Pörssisähkö, tyypillinen sopimus</li>
                        <li><span class="mr-key" style="--key: var(--color-cat-fixed)"></span>12 kk kiinteä hinta, mediaani</li>
                        <li><span class="mr-key mr-key--whisker"></span>Kolmen talven säävaihtelu</li>
                    </ul>
                    @foreach ($data['homes'] as $home)
                        <p class="mr-chart-title">{{ $home['title'] }}</p>
                        <div class="mr-chart-box mr-chart-box--bill">
                            <canvas data-review-chart="bill-outlook" data-home="{{ $home['key'] }}" role="img" aria-label="{{ $home['title'] }}: arvioitu energia ja sähkövero kuukaudessa. {{ $finding }}"></canvas>
                        </div>
                    @endforeach
                    <script type="application/json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
                </div>
                <x-slot:table>
                    <table class="vk-lr-table">
                        <caption class="sr-only">Arvioitu energia ja sähkövero kuukaudessa, euroa</caption>
                        <thead>
                            <tr>
                                <th scope="col">Kuukausi</th>
                                @foreach ($data['homes'] as $home)
                                    <th scope="col" class="is-num">{{ $home['key'] === 'BE02' ? 'Sähkölämmitteinen' : 'Ei sähkölämmitystä' }}: pörssi</th>
                                    <th scope="col" class="is-num">kiinteä</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['labels'] as $i => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    @foreach ($data['homes'] as $home)
                                        <td class="is-num">{{ Figures::number($home['spot'][$i]) }}&nbsp;€ ({{ Figures::number($home['spot_low'][$i]) }}–{{ Figures::number($home['spot_high'][$i]) }})</td>
                                        <td class="is-num">{{ Figures::number($home['fixed'][$i]) }}&nbsp;€</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-slot:table>
            </x-market-review.figure>
