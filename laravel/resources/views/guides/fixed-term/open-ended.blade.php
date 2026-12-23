<section class="vk-lr-section" aria-labelledby="open-ended-comparison-heading">
    <div class="vk-lr-glyph-heading !pt-0">
        <x-ink.glyph bucket="toistaiseksi" size="40" />
        <h3 id="open-ended-comparison-heading" class="vk-lr-h3">Määräaikainen vai toistaiseksi voimassa oleva sopimus?</h3>
    </div>
    @if (($openEndedComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($openEndedComparison, 'Toistaiseksi voimassa oleva sopimus', 'toistaiseksi voimassa olevan sopimuksen') }}</strong></p>
        <p class="vk-lr-text">{{ $differenceCopy($openEndedComparison, 'toistaiseksi voimassa olevan sopimuksen') }}</p>
    @else
        <p class="vk-lr-text"><strong>Luotettavaa hintavertailua ei voi tehdä.</strong></p>
        <p class="vk-lr-text">Tuore vuosiarvio puuttuu.</p>
    @endif
    <p class="vk-lr-text">Toistaiseksi voimassa olevan sopimuksen nykyinen hinta tunnetaan. Myyjä voi kuitenkin muuttaa sitä sopimusehtojen mukaisesti, joten vuosikustannus on arvio.</p>
    <p class="vk-lr-text">Kiinteä 12 kuukauden sopimus suojaa paremmin hinnanmuutoksilta, jos kotitalous haluaa tietää energian hinnan vuodeksi eteenpäin.</p>
</section>
