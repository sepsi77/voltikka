{{--
    The body of a market review from the CMS (App\Services\Cms\Rendering\ReviewPage), inside the
    shell livewire/market-review.blade.php. Reviews up to November 2026 have their own frozen views
    in resources/views/market-reviews/; the figures are shared partials.
--}}
@foreach ($body->opening as $block)
    @include('cms.partials.review-score')
@endforeach

<div class="vk-lr-layout vk-lr-layout--article">
    <x-market-review.contents :archive="$archive" :next-label="$review['next_label']" :items="$body->toc" />

    <article class="vk-lr-article vk-lr-article--wide cms-body cms-review">
        @if ($document['corrections'] !== [])
            <section class="cms-corrections" aria-labelledby="mr-corrections-title">
                <h2 id="mr-corrections-title" class="mr-caps mr-caps--fox">Korjaukset</h2>
                <ul class="mr-events">
                    @foreach ($document['corrections'] as $correction)
                        <li>
                            <time class="mr-event-date" datetime="{{ $correction['date'] }}">{{ \App\Services\Cms\Rendering\ContentPage::date($correction['date']) }}</time>
                            <span>{{ $context->inline($correction['text']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @include('cms.partials.parts')

        @if ($csv !== null && ! $csvInList)
            <p>@include('cms.partials.review-csv')</p>
        @endif

        @if ($body->closing)
            @include('cms.blocks.links', ['block' => $body->closing])
        @endif
    </article>
</div>

@push('scripts')
    @foreach (['chart-js', 'market-review-charts', 'contract-price-statistics'] as $script)
        {{ app(\App\Support\PageAssets::class)->load("resources/js/{$script}.js") }}
    @endforeach
@endpush
