{{-- Two pricing categories side by side. The anchor is the address of the first title. --}}
<div class="vk-lr-duo">
    @foreach ($block['columns'] as $column)
        @php($color = 'var(--color-cat-'.['porssisahko' => 'spot', 'paivittyva' => 'periodic', 'kulutusvaikutus' => 'usage', 'kiintea' => 'fixed'][$column['bucket']].')')
        <section class="vk-lr-duo-col">
            <x-ink.glyph :bucket="$column['bucket']" size="56" />
            <div class="flex flex-col gap-0.5">
                <h2 @if ($loop->first && isset($block['anchor'])) id="{{ $block['anchor'] }}" @endif class="vk-lr-duo-title scroll-mt-6">{{ $column['title'] }}</h2>
                <x-ink.wave width="200" stroke="3" :color="$color" />
            </div>
            <p class="vk-lr-text vk-lr-text--small">{{ $context->inline($column['text']) }}</p>
            <ul class="vk-lr-list" style="--lr-bullet: {{ $color }}">
                @foreach ($column['items'] as $item)
                    <li>{{ $context->inline($item) }}</li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
