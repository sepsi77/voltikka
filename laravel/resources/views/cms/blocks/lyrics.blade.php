<div class="vk-song-lyrics" data-song-lyrics>
    @foreach ($block['stanzas'] as $stanza)
        <div class="vk-song-stanza">
            <p class="vk-song-stanza-label">{{ $stanza['label'] }}</p>
            <p class="vk-song-stanza-lines">
                @foreach ($stanza['lines'] as $line)
                    {{ $line }}@unless ($loop->last)<br>@endunless
                @endforeach
            </p>
        </div>
    @endforeach
</div>
