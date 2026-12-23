@php
    $asset = $context->asset($block['poster_asset_id']);
    $poster = $context->picture($block['poster_asset_id'])['src'];
    // Only the first video of the document has the address #video.
    $first = $block['first'] ?? false;
@endphp
<x-market-review.video
    :video="[
        // A preview asks YouTube for nothing, so it shows only the poster.
        'youtube_id' => $context->preview ? null : $block['youtube_id'],
        'duration_label' => $block['duration_label'],
        'poster' => $poster,
        'poster_960' => $context->preview ? $poster : ($asset->variant('960')?->url() ?? $poster),
        'caption' => $block['caption'],
        'player_label' => $block['player_label'] ?? $block['title'],
    ]"
    :draft="$context->preview"
    draft-note="Esikatselu: video toistuu vain julkisella sivulla"
    :anchor="$first ? 'video' : 'video-'.$block['id']"
    :heading-id="$first ? 'mr-video-title' : 'mr-video-title-'.$block['id']"
/>
