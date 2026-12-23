@php($tones = ['high' => 'text-price-high', 'saving' => 'text-saving', 'spot' => 'text-cat-spot', 'fixed' => 'text-cat-fixed'])
<div class="cms-figures">
    @isset($block['title'])
        <div class="mr-sub-head mb-4">
            <h3 class="mr-sub-title">{{ $block['title'] }}</h3>
            @if (($block['csv'] ?? false) && $csv !== null)
                @include('cms.partials.review-csv')
            @endif
        </div>
    @endisset
    <dl class="mr-figures">
        @foreach ($block['items'] as $item)
            <div>
                <dt>{{ $item['label'] }}</dt>
                <dd class="mr-figure-values"><span class="mr-big {{ $tones[$item['tone'] ?? ''] ?? '' }}">{{ $item['value'] }}</span></dd>
                @isset($item['note'])
                    <dd class="mr-figure-note">{{ $context->inline($item['note']) }}</dd>
                @endisset
            </div>
        @endforeach
    </dl>
</div>
