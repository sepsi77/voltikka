{{-- Verdict (replaces the grey summary box): an ink rule and a display verdict. --}}
<section class="vk-lr-verdict" aria-labelledby="conclusion-heading">
    <h2 id="conclusion-heading" class="vk-lr-verdict-title">
        @if ($fixedTwelveAnnual)
            Määräaikainen ei ole aina halvin, mutta sen energiahinta ei muutu kesken vuoden.
        @else
            Tuore vuosivertailu puuttuu, joten hintakysymykseen ei voi vastata nyt.
        @endif
    </h2>
    @if ($fixedTwelveAnnual)
        <div class="flex flex-col gap-4">
            @if ($largestSummaryMonthlyDifference !== null)
                <p class="vk-lr-text"><strong>Hintaerot jäävät tässä vertailussa enintään {{ $fmt($largestSummaryMonthlyDifference, 2) }} euroon kuukaudessa.</strong></p>
            @endif
            @if (($spotComparison['state'] ?? null) === 'complete')
                <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($spotComparison, 'Pörssisähkö', 'pörssisähkön') }}</strong> {{ $differenceCopy($spotComparison, 'pörssisähkön') }}</p>
            @endif
            @if (($openEndedComparison['state'] ?? null) === 'complete')
                <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($openEndedComparison, 'Toistaiseksi voimassa oleva sopimus', 'toistaiseksi voimassa olevan sopimuksen') }}</strong> {{ $differenceCopy($openEndedComparison, 'toistaiseksi voimassa olevan sopimuksen') }}</p>
            @endif
            <p class="vk-lr-text">Täysin kiinteähintainen sopimus helpottaa sähkölaskun ennakointia. Muut sopimustyypit voivat tulla halvemmiksi, mutta niiden tulevaa kustannusta ei tiedetä yhtä tarkasti.</p>
        </div>
        <p class="vk-lr-note">Vertailun hinnat <time datetime="{{ $annual['date'] }}">{{ $fiDate($annual['date']) }}</time>.</p>
    @else
        <p class="vk-lr-text">Vertaa sopimuksia myöhemmin uudelleen. Älä päättele yhden tämänhetkisen energiahinnan perusteella koko vuoden kustannusta.</p>
    @endif
</section>
