<section class="vk-lr-section" aria-labelledby="hybrid-comparison-heading">
    <div class="vk-lr-glyph-heading !pt-0">
        <x-ink.glyph bucket="kulutusvaikutus" size="40" />
        <h3 id="hybrid-comparison-heading" class="vk-lr-h3">Määräaikainen vai kulutusvaikutussopimus?</h3>
    </div>
    @if (($hybridComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($hybridComparison, 'Kulutusvaikutussopimus', 'kulutusvaikutussopimuksen') }}</strong></p>
        <p class="vk-lr-text">{{ $differenceCopy($hybridComparison, 'kulutusvaikutussopimuksen') }}</p>
        <p class="vk-lr-text">Vuosikustannus perustuu perushintaan, ja kulutusvaikutus oletetaan nollaksi. Todellinen vuosikustannus voi olla suurempi tai pienempi.</p>
    @else
        <p class="vk-lr-text"><strong>Perushintaan perustuvaa vuosivertailua ei ole saatavilla.</strong></p>
    @endif
    <p class="vk-lr-text">Kulutusvaikutus lisätään perushintaan tai vähennetään siitä. Vaikutus riippuu siitä, milloin sähköä käytetään.</p>
    <p class="vk-lr-text">Ennakoitavuus jää pörssisähkön ja täysin kiinteän sopimuksen väliin: perushinta tunnetaan, mutta kulutusvaikutuksen määrää ei tiedetä etukäteen.</p>
</section>
