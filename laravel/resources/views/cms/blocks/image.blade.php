@php($picture = $context->picture($block['asset_id']))
<figure class="cms-figure">
    <img
        src="{{ $picture['src'] }}"
        @if ($picture['srcset']) srcset="{{ $picture['srcset'] }}" sizes="(min-width: 1280px) 860px, calc(100vw - 32px)" @endif
        alt="{{ ($block['decorative'] ?? false) ? '' : $block['alt'] ?? '' }}"
        width="{{ $picture['width'] }}"
        height="{{ $picture['height'] }}"
        loading="lazy"
        decoding="async"
    >
    @isset($block['caption'])
        <figcaption class="mr-figcaption">{{ $context->inline($block['caption']) }}</figcaption>
    @endisset
</figure>
