{{-- A key_figures block that starts a review: the price of the month, then what is expected. --}}
<section class="mr-score" @isset($block['title']) aria-labelledby="mr-score-title" @endisset>
    @isset($block['title'])
        <h2 id="mr-score-title" class="mr-caps mr-caps--fox">{{ $block['title'] }}</h2>
    @endisset
    <div class="mr-score-row">
        @foreach ($block['items'] as $item)
            @php($tone = $item['tone'] ?? null)
            <div class="mr-score-item">
                @if ($loop->first)
                    @include('market-reviews.figures.score-glyph')
                @endif
                <div>
                    <p @class(['mr-score-label', 'mr-score-label--high' => $tone === 'high'])>{{ $item['label'] }}</p>
                    <p @class(['mr-score-value', "mr-score-value--{$tone}" => in_array($tone, ['high', 'spot'], true)])>{{ $item['value'] }}</p>
                    @isset($item['note'])
                        <p @class(['mr-score-sub', 'mr-score-sub--saving' => $tone === 'saving'])>{{ $context->inline($item['note']) }}</p>
                    @endisset
                </div>
            </div>
            @if ($loop->first && ! $loop->last)
                <span class="mr-score-arrow" aria-hidden="true">→</span>
            @endif
        @endforeach
    </div>
</section>
