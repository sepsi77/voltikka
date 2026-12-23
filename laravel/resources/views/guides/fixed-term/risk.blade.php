<section class="vk-lr-section" aria-labelledby="risk-tradeoff-heading">
    <h3 id="risk-tradeoff-heading" class="vk-lr-h3 !pt-0">Hinta ja hintariski rinnakkain</h3>
    <p class="vk-lr-text">Mitä heikommin hinta on ennakoitavissa, sitä enemmän lopullinen kustannus voi poiketa arviosta. Vuosikustannus perustuu 5 000 kWh:n kulutukseen.</p>
    <div class="vk-lr-rows" role="list" aria-label="Sopimustyyppien hinnan ennakoitavuus ja vuosikustannus">
        <div class="hidden grid-cols-[12rem_10rem_10rem_minmax(0,1fr)] gap-3 py-3 text-[13px] font-extrabold uppercase tracking-[0.1em] text-ink-muted md:grid" aria-hidden="true">
            <span>Sopimustyyppi</span>
            <span>Ennakoitavuus</span>
            <span>Vuosikustannus</span>
            <span>Mikä hinnassa voi muuttua?</span>
        </div>
        @foreach ($riskTradeoffRows as $riskRow)
            <div class="grid grid-cols-2 gap-3 py-5 md:grid-cols-[12rem_10rem_10rem_minmax(0,1fr)] md:items-center" role="listitem">
                <p class="vk-lr-row-title col-span-2 text-[17px] md:col-span-1">{{ $riskRow['label'] }}</p>
                <div>
                    <p class="text-[14px] font-bold text-ink">Ennakoitavuus: {{ mb_strtolower($riskRow['predictability']) }}</p>
                    <div class="vk-lr-meter" aria-label="Hinnan ennakoitavuus: {{ mb_strtolower($riskRow['predictability']) }}">
                        @for ($level = 1; $level <= 3; $level++)
                            <span class="{{ $level <= $riskRow['level'] ? 'is-on' : '' }}" aria-hidden="true"></span>
                        @endfor
                    </div>
                </div>
                <p class="tabular-nums">
                    @if ($riskRow['annual'])
                        <strong class="font-display text-[20px] font-extrabold leading-6 text-ink">{{ $fmt($riskRow['annual']['median'], 0) }} € vuodessa</strong>
                        @if ($riskRow['annual']['consumption_effect_ignored'] ?? false)
                            <span class="mt-1 block text-[13px] text-ink-muted">Kulutusvaikutus ei sisälly</span>
                        @elseif ($riskRow['annual']['low_sample'])
                            <span class="mt-1 block text-[13px] text-ink-muted">Pieni aineisto</span>
                        @endif
                    @else
                        <span class="text-[14px] text-ink-muted">Ei luotettavaa vuosiarviota</span>
                    @endif
                </p>
                <p class="col-span-2 text-[15px] leading-6 text-ink-body md:col-span-1">{{ $riskRow['explanation'] }}</p>
            </div>
        @endforeach
    </div>
    <p class="vk-lr-note">Parempi ennakoitavuus ei tarkoita automaattisesti korkeampaa tai matalampaa hintaa. Se kertoo vain, kuinka paljon kustannus voi muuttua sopimuksen aikana.</p>
</section>
