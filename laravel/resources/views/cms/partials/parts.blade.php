{{-- The article body of a ComposedBody. --}}
@foreach ($body->parts as $part)
    @if ($part['anchor'] !== null)
        <section class="vk-lr-section" aria-labelledby="{{ $part['anchor'] }}">
            @foreach ($part['blocks'] as $block)
                @include('cms.blocks.'.$block['type'])
            @endforeach
        </section>
    @elseif (count($part['blocks']) > 1)
        <div class="flex flex-col gap-6">
            @foreach ($part['blocks'] as $block)
                @include('cms.blocks.'.$block['type'])
            @endforeach
        </div>
    @else
        @include('cms.blocks.'.$part['blocks'][0]['type'], ['block' => $part['blocks'][0]])
    @endif
@endforeach
