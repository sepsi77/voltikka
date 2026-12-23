@if($hasMedianComparison)
@php
    $diff = $fixedMedian - $spotMedian;
    $diffPct = $fixedMedian > 0 ? round(($diff / $fixedMedian) * 100, 1) : 0;
    $diffAbs = abs($diff);
    $diffPctAbs = abs($diffPct);
    $diffSign = $diff > 0 ? '−' : ($diff < 0 ? '+' : '');
    $diffLabel = $diff > 0
        ? "Pörssisähkö {$diffPctAbs} % edullisempi"
        : ($diff < 0 ? "Kiinteä 12 kk {$diffPctAbs} % edullisempi" : 'Sama hintataso');
@endphp
<div id="markkinatilanne" class="vk-lr-score">
    <p class="vk-lr-figure-kicker">Markkinatilanne nyt</p>
    <div class="vk-lr-score-row">
        <div class="vk-lr-score-item">
            <x-ink.glyph bucket="porssisahko" size="56" />
            <div class="vk-lr-score-figure">
                <p class="vk-lr-score-label text-cat-spot">Pörssisähkö</p>
                <p class="vk-lr-score-value tabular-nums">{{ number_format($marketSnapshot['spot'], 0, ',', ' ') }} €/v</p>
                <p class="vk-lr-score-sub">Mediaani, 5 000 kWh</p>
            </div>
        </div>
        <p class="vk-lr-score-vs" aria-hidden="true">vs.</p>
        <div class="vk-lr-score-item">
            <x-ink.glyph bucket="kiintea" size="56" />
            <div class="vk-lr-score-figure">
                <p class="vk-lr-score-label text-cat-fixed">Kiinteä 12 kk</p>
                <p class="vk-lr-score-value tabular-nums">{{ number_format($marketSnapshot['fixed'], 0, ',', ' ') }} €/v</p>
                <p class="vk-lr-score-sub">Mediaani, 5 000 kWh</p>
            </div>
        </div>
        <div class="vk-lr-score-figure vk-lr-score-diff">
            <p class="vk-lr-score-label text-fox-deep">Ero</p>
            <p class="vk-lr-score-value tabular-nums text-fox-deep">{{ $diffSign }}{{ number_format($diffAbs, 0, ',', ' ') }} €/v</p>
            <p class="vk-lr-score-sub !font-extrabold {{ $diff == 0 ? '' : 'text-saving' }}">{{ $diffLabel }}</p>
            <svg class="vk-lr-score-loop" viewBox="0 0 300 76" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <path d="M262 10 C 214 0, 70 0, 26 12 C 2 22, 6 56, 56 66 C 120 76, 246 72, 278 54 C 300 39, 290 18, 236 7" fill="none" style="stroke: var(--color-fox)" stroke-width="2.6" stroke-linecap="round" vector-effect="non-scaling-stroke" />
            </svg>
        </div>
    </div>
    <div class="flex max-w-[900px] flex-col gap-1">
        <p class="vk-lr-note">
            Tilanne {{ $marketSnapshot['date'] }}. Hinnat sisältävät ALV 25,5 %.
            {{ ($marketSnapshot['pricing_basis'] ?? null) === 'canonical_calculation' ? 'Spot-vuosikustannus käyttää tulevan 12 kuukauden tukkumarkkinan ennakkohintoja ja sopimusten tarkkoja kuluja; alempien historiallisten kuvaajien Spot-luvut ovat toteutuneita liukuvia hintoja.' : 'Nykyhinnat perustuvat havaittuun myyjädataan.' }}
        </p>
        <p class="vk-lr-note">
            Mediaani kuvaa sopimustyypin keskitasoa, mutta yksittäinen sopimus voi olla sitä halvempi tai kalliimpi.
        </p>
    </div>
</div>
@endif
