<dl class="vk-song-notes" data-song-notes>
    @foreach ($block['items'] as $item)
        <div class="vk-song-note">
            <dt>{{ $item['term'] }}</dt>
            <dd class="cms-flow">{{ $context->flow($item['markdown']) }}</dd>
        </div>
    @endforeach
</dl>
