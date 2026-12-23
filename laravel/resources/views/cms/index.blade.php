{{-- /artikkeli: the top categories and the articles without a primary category (ContentPage). --}}
@component('layouts.app', $layout)
<div>
    <x-site.longread-hero variant="article" tone="light" figure="article-fox-fireside" figure-width="560" figure-height="420" :drift="false">
        <div>
            <h1 class="vk-lr-title">Artikkelit</h1>
            <x-ink.wave width="360" stroke="5" class="vk-lr-title-wave" />
        </div>
        <p class="vk-lr-hero-lead">Kerromme, mitä sähkö maksaa, miksi hinta liikkuu ja mikä sopimustyyppi kannattaa valita.</p>
    </x-site.longread-hero>

    <x-page-action-strip />

    <div class="vk-wrap vk-lr-page">
        @include('cms.partials.crumbs', ['crumbs' => [], 'current' => 'Artikkelit'])

        <div class="cms-column">
            @include('cms.partials.listing', ['name' => 'categories', 'heading' => 'Aiheet', 'contents' => $lists['categories']])
            @include('cms.partials.listing', ['name' => 'articles', 'heading' => $lists['categories']->isEmpty() ? 'Kaikki artikkelit' : 'Muut artikkelit', 'contents' => $lists['articles']])

            <x-page-feedback page-type="article" />

            <section class="vk-lr-more">
                <h2 class="vk-lr-more-title">Lisää sähkön hinnasta</h2>
                <div class="vk-lr-more-links">
                    <a href="/markkinakatsaus" class="vk-focus">Sähkömarkkinakatsaus</a>
                    <a href="/spot-price" class="vk-focus">Pörssisähkön hinta tänään</a>
                    <a href="/sahkosopimus/tilastot" class="vk-focus">Sähkösopimusten hintatilastot</a>
                    <a href="/postinumerolotto" class="vk-focus">Sähkön postinumerolotto</a>
                </div>
            </section>
        </div>
    </div>
</div>
@endcomponent
