<section class="vk-lr-section" aria-labelledby="forecast-heading">
    <x-site.section-heading id="forecast-heading" wave="300">Mitä {{ $forecast['horizon_days'] }} päivän ennuste kertoo hinnoista?</x-site.section-heading>
    @if (empty($forecast['date']))
        <p class="vk-lr-empty">Ennustetta ei ole juuri nyt saatavilla.</p>
    @else
        <p class="vk-lr-text"><strong>
            @if (($forecast['direction_summary'] ?? 'none') === 'down') Hintojen odotetaan laskevan kaikissa kolmessa sopimuspituudessa.
            @elseif (($forecast['direction_summary'] ?? 'none') === 'up') Hintojen odotetaan nousevan kaikissa kolmessa sopimuspituudessa.
            @elseif (($forecast['direction_summary'] ?? 'none') === 'stable') Hintatason odotetaan pysyvän suunnilleen ennallaan kaikissa kolmessa sopimuspituudessa.
            @elseif (($forecast['direction_summary'] ?? 'none') === 'mixed') Hintojen suunnat eroavat sopimuspituuksittain.
            @elseif (($forecast['direction_summary'] ?? 'none') === 'incomplete') Hintanäkymä on saatavilla vain osalle sopimuspituuksista.
            @else Yhdellekään sopimusajalle ei ole kattavaa ennustetta. @endif
        </strong></p>
        <p class="vk-lr-text">Suuntaa antava arvio, ei varma hintakehitys.</p>
        <p class="vk-lr-note">Ennuste laadittu <time datetime="{{ $forecast['date'] }}">{{ $fiDate($forecast['date']) }}</time>.</p>
        <div class="vk-lr-rows">
            @foreach ([6, 12, 24] as $duration)
                @php
                    $durationForecast = $forecastDurations->get($duration);
                    $available = $durationForecast && $durationForecast['available'];
                    $change = $available ? (float) $durationForecast['median_change'] : null;
                @endphp
                <section class="py-6" aria-labelledby="forecast-{{ $duration }}-heading">
                    <div class="grid gap-4 md:grid-cols-[9rem_minmax(0,1fr)_auto] md:items-center">
                        <div><h3 id="forecast-{{ $duration }}-heading" class="vk-lr-h3 !pt-0 !text-[20px]">{{ $duration }} kuukautta</h3>@if ($available)<p class="mt-1 text-[14px] text-ink-muted">Ennusteen tietopohja: <strong class="font-bold text-ink">{{ $confidenceLabels[$durationForecast['confidence']] ?? 'ei ilmoitettu' }}</strong></p>@endif</div>
                        @if (! $available)
                            <p class="text-ink-body">Ennustetta ei ole saatavilla.</p>
                        @else
                            <div class="flex flex-wrap gap-x-6 gap-y-2 tabular-nums"><p><span class="text-ink-muted">Nyt</span> <strong class="font-display text-[20px] font-extrabold text-ink">{{ $fmt($durationForecast['current']['median']) }} c/kWh</strong></p><p><span class="text-ink-muted">Ennuste</span> <strong class="font-display text-[20px] font-extrabold text-ink">{{ $fmt($durationForecast['forecast']['median']) }} c/kWh</strong></p></div>
                            <p class="font-display text-[18px] font-extrabold tabular-nums text-ink">{{ $durationForecast['outlook']['label'] }}</p>
                        @endif
                    </div>
                    @if ($available)
                        <p class="vk-lr-note mt-3">{{ $durationForecast['horizon_days'] }} päivän arvio ajalle {{ $fiDate($durationForecast['forecast_date']) }}–{{ $fiDate($durationForecast['target_date']) }}. Suuntaa antava arvio, ei varma hintakehitys.</p>
                        <details class="vk-lr-details mt-4"><summary>Näytä hintahaarukka ja ennusteen taustatiedot</summary><div class="vk-lr-table-wrap"><table class="vk-lr-table min-w-[34rem]"><caption class="sr-only">{{ $duration }} kuukauden sopimusten nykyinen ja ennustettu hintaväli.</caption><thead><tr><th scope="col">Hintataso</th><th scope="col" class="is-num">Nyt</th><th scope="col" class="is-num">{{ $durationForecast['horizon_days'] }} päivän ennuste</th></tr></thead><tbody>@foreach (['p20' => 'p20', 'median' => 'Mediaani', 'p80' => 'p80'] as $quantile => $label)<tr><th scope="row">{{ $label }}</th><td class="is-num">{{ $fmt($durationForecast['current'][$quantile]) }} c/kWh</td><td class="is-num is-strong">{{ $fmt($durationForecast['forecast'][$quantile]) }} c/kWh</td></tr>@endforeach</tbody></table></div><p class="vk-lr-note mt-3">Ennusteen kohdepäivä on {{ $fiDate($durationForecast['target_date']) }}. Mukana on {{ number_format($durationForecast['contract_count'], 0, ',', ' ') }} sopimusta. Ennusteen tietopohja: {{ $confidenceLabels[$durationForecast['confidence']] ?? 'ei ilmoitettu' }}.</p></details>
                    @endif
                </section>
            @endforeach
        </div>
        <p class="vk-lr-text vk-lr-text--small">Tietopohja kuvaa vertailukelpoisen hintahistorian määrää, ei mitattua osumatarkkuutta tai toteutumisen todennäköisyyttä. Rajallinen historia ei tarkoita varmasti väärää arviota. p20 ja p80 kuvaavat sopimusten hintajakaumaa, eivät ennusteen epävarmuusväliä.</p>
    @endif
</section>
