<section class="vk-lr-section" aria-labelledby="quarterly-comparison-heading">
    <h3 id="quarterly-comparison-heading" class="vk-lr-h3 !pt-0">Määräaikainen vai kvartaalisähkö?</h3>
    @if (($quarterlyComparison['state'] ?? null) === 'complete')
        <p class="vk-lr-text"><strong>{{ $comparisonVerdictCopy($quarterlyComparison, 'Kvartaalisähkö', 'kvartaalisähkön') }}</strong></p>
        <p class="vk-lr-text">{{ $differenceCopy($quarterlyComparison, 'kvartaalisähkön') }}</p>
        @if ($quarterlyComparison['consumption_effect_ignored'] ?? false)
            <p class="vk-lr-text">{{ number_format($quarterlyComparison['base_only_count'], 0, ',', ' ') }} sopimuksen kulutusvaikutus oletetaan nollaksi. Todellinen vuosikustannus voi siksi olla suurempi tai pienempi.</p>
        @endif
    @else
        <p class="vk-lr-text"><strong>Luotettavaa hintavertailua ei voi tehdä.</strong></p>
        <p class="vk-lr-text">Tuore vuosiarvio puuttuu.</p>
    @endif
    <p class="vk-lr-text">Kvartaalisähkön hinta vaihtuu yleensä kolmen kuukauden välein. Kiinteässä sopimuksessa energiahinta pysyy samana.</p>
</section>
