@if (($block['style'] ?? 'row') === 'actions')
    <div class="vk-lr-actions pt-2">
        @foreach ($block['items'] as $item)
            @php($target = $context->link($item['href']))
            @if ($target)
                <a href="{{ $target->url }}" class="vk-action vk-focus" @if ($target->private) data-private-preview="true" @endif><span>{{ $item['label'] }} →</span><x-ink.wave width="full" stroke="2.6" /></a>
            @else
                <span>{{ $item['label'] }}</span>
            @endif
        @endforeach
    </div>
@else
    <section class="vk-lr-more">
        <h2 class="vk-lr-more-title">{{ $block['title'] }}</h2>
        <div class="vk-lr-more-links">
            @foreach ($block['items'] as $item)
                @php($target = $context->link($item['href']))
                @if ($target)
                    <a href="{{ $target->url }}" class="vk-focus" @if ($target->private) data-private-preview="true" @endif>{{ $item['label'] }}</a>
                @else
                    <span>{{ $item['label'] }}</span>
                @endif
            @endforeach
        </div>
        {{ $slot ?? '' }}
    </section>
@endif
