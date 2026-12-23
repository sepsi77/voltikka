<section class="vk-lr-section" aria-labelledby="current-heading">
    <x-site.section-heading id="current-heading" wave="280">Mikä on kiinteän sähkön hinta nyt?</x-site.section-heading>
    @if ($currentRows->isEmpty())
        <p class="vk-lr-empty">Saman päivän energiahintoja ei ole juuri nyt saatavilla.</p>
    @else
        <p class="vk-lr-text"><strong>Matalin mediaanihinta on {{ $lowestFixedCurrent['duration_months'] }} kuukauden sopimuksilla: {{ $fmt($lowestFixedCurrent['median']) }} c/kWh.</strong></p>
        <p class="vk-lr-text">Alla ovat 6, 12 ja 24 kuukauden kiinteähintaisten sopimusten mediaanihinnat. Kuukausimaksut eivät ole mukana.</p>
        <dl class="vk-lr-rows max-w-[760px]">
            @foreach ($currentRows->whereNotNull('duration_months') as $row)
                <div class="grid gap-1 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-baseline">
                    <dt class="vk-lr-row-title text-[16px]">{{ $segmentLabels[$row['segment_key']] }}</dt>
                    <dd class="vk-lr-big-value">{{ $fmt($row['median']) }} c/kWh</dd>
                </div>
            @endforeach
        </dl>
        <p class="vk-lr-note">Hinnat <time datetime="{{ $current['date'] }}">{{ $fiDate($current['date']) }}</time>.</p>
        <details class="vk-lr-details">
            <summary>Näytä hintahaarukka ja sopimusten määrä</summary>
            <div class="vk-lr-table-wrap">
                <table class="vk-lr-table min-w-[40rem]">
                    <caption class="sr-only">Täysin kiinteiden energiahintojen vaihteluväli ja sopimusten määrä.</caption>
                    <thead><tr><th scope="col">Sopimustyyppi</th><th scope="col" class="is-num">p20</th><th scope="col" class="is-num">Mediaani</th><th scope="col" class="is-num">p80</th><th scope="col" class="is-num">Sopimuksia</th></tr></thead>
                    <tbody>
                        @foreach ($currentRows->whereNotNull('duration_months') as $row)
                            <tr><th scope="row">{{ $segmentLabels[$row['segment_key']] }}</th><td class="is-num">{{ $fmt($row['p20']) }}</td><td class="is-num is-strong">{{ $fmt($row['median']) }}</td><td class="is-num">{{ $fmt($row['p80']) }}</td><td class="is-num">{{ number_format($row['contract_count'], 0, ',', ' ') }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
