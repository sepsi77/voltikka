{{-- A chart of the imported bundle with its table; resources/views/market-reviews/figures/. --}}
@if ($bundle)
    @include('market-reviews.figures.'.[1 => 'bill-outlook', 'daily-drivers', 'price-index'][$block['number']], [
        'data' => $bundle->chart($block['number']),
        'caption' => $block['caption'] ?? null,
        'finding' => $block['alt'] ?? 'Samat luvut ovat taulukossa kuvan alla.',
    ])
@else
    <p class="vk-lr-empty">Kuva {{ $block['number'] }} tulee katsauksen aineistosta, jota ei ole vielä liitetty.</p>
@endif
