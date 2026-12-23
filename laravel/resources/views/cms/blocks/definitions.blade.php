@if (($block['style'] ?? 'notes') === 'rows')
    <dl class="vk-lr-rows max-w-[760px]">
        @foreach ($block['items'] as $item)
            <div class="grid gap-2 py-5 md:grid-cols-[12rem_minmax(0,1fr)]">
                <dt class="vk-lr-row-title">{{ $item['term'] }}</dt>
                <dd class="vk-lr-text vk-lr-text--small cms-flow">{{ $context->flow($item['markdown']) }}</dd>
            </div>
        @endforeach
    </dl>
@else
    <dl class="vk-song-notes" data-song-notes>
        @foreach ($block['items'] as $item)
            <div class="vk-song-note">
                <dt>{{ $item['term'] }}</dt>
                <dd class="cms-flow">{{ $context->flow($item['markdown']) }}</dd>
            </div>
        @endforeach
    </dl>
@endif
