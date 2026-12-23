{{-- Only the first video of the document has the address #video. --}}
@php($first = $block['first'] ?? false)
<x-market-review.video
    :video="$context->video($block)"
    :draft="$context->preview"
    draft-note="Esikatselu: video toistuu vain julkisella sivulla"
    :anchor="$first ? 'video' : 'video-'.$block['id']"
    :heading-id="$first ? 'mr-video-title' : 'mr-video-title-'.$block['id']"
/>
