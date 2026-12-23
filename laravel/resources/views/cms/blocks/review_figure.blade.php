{{-- The charts of a review come from its imported bundle (the review slice of VOL-62). --}}
<figure class="cms-figure">
    <p class="vk-lr-empty">Kuva {{ $block['number'] }} tulee katsauksen aineistosta.</p>
    @isset($block['caption'])
        <figcaption class="mr-figcaption">{{ $block['caption'] }}</figcaption>
    @endisset
</figure>
