{{-- A CMS category: its introduction, the categories below it and its articles (ContentPage). --}}
@php
    $long = mb_strlen($document['title']) > 32;
    $wave = $long ? 520 : (int) max(240, min(560, 460 + (mb_strlen($document['title']) - 17) * 100 / 7));
    $empty = collect($lists)->every->isEmpty();
@endphp
@component($context->preview ? 'cms.preview-layout' : 'layouts.app', $layout)
<div>
    <x-site.longread-hero variant="article" tone="light" figure="article-fox-fireside" figure-width="560" figure-height="420" :drift="false">
        <div>
            <h1 @class(['vk-lr-title', 'cms-title', 'vk-lr-title--long' => $long])>{{ $document['title'] }}</h1>
            <x-ink.wave :width="$wave" stroke="5" class="vk-lr-title-wave" />
        </div>
        @if ($body->lead)
            <p class="vk-lr-hero-lead">{{ $body->lead }}</p>
        @endif
    </x-site.longread-hero>

    @unless ($context->preview)
        <x-page-action-strip />
    @endunless

    <div class="vk-wrap vk-lr-page">
        @include('cms.partials.crumbs', ['current' => $document['title']])

        @foreach ($body->opening as $block)
            @include('cms.blocks.'.$block['type'])
        @endforeach

        <div class="cms-column">
            @if ($body->parts !== [])
                <div class="vk-lr-article cms-body">
                    @include('cms.partials.parts')
                </div>
            @endif

            @include('cms.partials.listing', ['name' => 'featured', 'heading' => 'Aloita näistä', 'contents' => $lists['featured']])
            @include('cms.partials.listing', ['name' => 'categories', 'heading' => 'Tarkemmat aiheet', 'contents' => $lists['categories']])
            @include('cms.partials.listing', ['name' => 'articles', 'heading' => $lists['featured']->isEmpty() ? 'Kaikki artikkelit' : 'Muut artikkelit', 'contents' => $lists['articles']])
            @if ($empty)
                <p class="vk-lr-text">Tässä aiheessa ei ole vielä artikkeleita. <a href="/artikkeli" class="vk-text-link vk-focus">Katso muut artikkelit</a>.</p>
            @endif

            @unless ($context->preview)
                <x-page-feedback page-type="article" />
            @endunless

            @if ($body->closing)
                @include('cms.blocks.links', ['block' => $body->closing])
            @endif
        </div>
    </div>
</div>
@endcomponent
