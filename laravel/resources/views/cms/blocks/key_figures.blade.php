@php($tones = ['high' => 'text-price-high', 'saving' => 'text-saving', 'spot' => 'text-cat-spot', 'fixed' => 'text-cat-fixed'])
<div class="cms-figures">
    @isset($block['title'])
        <h3 class="mr-sub-title mb-4">{{ $block['title'] }}</h3>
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
