<section class="vk-lr-section" aria-labelledby="spot-comparison-heading">
    <div class="vk-lr-glyph-heading !pt-0">
        <x-ink.glyph bucket="porssisahko" size="40" />
        <h3 id="spot-comparison-heading" class="vk-lr-h3">Määräaikainen vai pörssisähkö?</h3>
    </div>
    @if (($spotComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($spotComparison, 'Pörssisähkö', 'pörssisähkön') }}</strong></p>
        <p class="vk-lr-text">{{ $differenceCopy($spotComparison, 'pörssisähkön') }}</p>
    @else
        <p class="vk-lr-text"><strong>Luotettavaa hintavertailua ei voi tehdä.</strong></p>
        <p class="vk-lr-text">Tuore vuosiarvio puuttuu. Yhden päivän pörssihinta ei kerro seuraavan vuoden kustannusta.</p>
    @endif
    <p class="vk-lr-text">Pörssisähkön hinta seuraa markkinaa ja muuttuu päivän aikana. Vuosikustannus on arvio seuraavien 12 kuukauden markkinahinnoista. Toteutunut kustannus riippuu myös siitä, milloin sähköä käytetään.</p>
    <p class="vk-lr-text">Kiinteän sopimuksen energiahinta on helpompi ennakoida.</p>
</section>
