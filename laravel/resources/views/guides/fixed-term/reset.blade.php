<section class="vk-lr-section" aria-labelledby="reset-comparison-heading">
    <div class="vk-lr-glyph-heading !pt-0">
        <x-ink.glyph bucket="paivittyva" size="40" />
        <h3 id="reset-comparison-heading" class="vk-lr-h3">Määräaikainen vai jaksoittain vaihtuva hinta?</h3>
    </div>
    @if (($resetComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($resetComparison, 'Jaksoittain vaihtuva sopimus', 'jaksoittain vaihtuvan sopimuksen') }}</strong></p>
        <p class="vk-lr-text">{{ $differenceCopy($resetComparison, 'jaksoittain vaihtuvan sopimuksen') }}</p>
        @if ($resetComparison['consumption_effect_ignored'] ?? false)
            <p class="vk-lr-text">{{ number_format($resetComparison['base_only_count'], 0, ',', ' ') }} sopimuksen kulutusvaikutus oletetaan nollaksi. Todellinen vuosikustannus voi siksi olla suurempi tai pienempi.</p>
        @endif
        @if ($resetComparison['low_sample'] ?? false)
            <p class="vk-lr-text">Mukana on alle 10 sopimusta. Tulos on siksi vain suuntaa antava.</p>
        @endif
    @else
        <p class="vk-lr-text"><strong>Luotettavaa hintavertailua ei voi tehdä.</strong></p>
        <p class="vk-lr-text">Tuore vuosiarvio puuttuu.</p>
    @endif
    <p class="vk-lr-text">Jaksoittain vaihtuvassa sopimuksessa hinta vahvistetaan aina seuraavalle jaksolle. Nykyinen hinta tunnetaan, mutta myöhempien jaksojen hinnat ovat arvioita.</p>
    @if (($resetComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text">Kiinteässä sopimuksessa energiahinta pysyy samana koko vuoden. Jaksoittain vaihtuvan sopimuksen myöhempien hintajaksojen arviot voivat vielä muuttua.</p>
    @endif
</section>
