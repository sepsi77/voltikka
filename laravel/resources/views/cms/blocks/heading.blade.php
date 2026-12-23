@php
    $wave = max(120, min(320, 60 + 11 * mb_strlen($block['text'])));
@endphp
@if (isset($block['home']))
    <x-market-review.home :art="$block['home']['art']" :kwh="number_format($block['home']['kwh'], 0, ',', ' ')" :wave="$wave" :id="$block['anchor']">{{ $block['text'] }}</x-market-review.home>
@elseif ($block['level'] === 2)
    <x-site.section-heading :id="$block['anchor']" :wave="$wave">{{ $block['text'] }}</x-site.section-heading>
@else
    <h3 id="{{ $block['anchor'] }}" class="{{ $type === \App\Models\Cms\CmsContent::TYPE_REVIEW ? 'mr-sub-title' : 'vk-lr-h3 scroll-mt-6' }}">{{ $block['text'] }}</h3>
@endif
