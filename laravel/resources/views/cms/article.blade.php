{{--
    A CMS article (App\Services\Cms\Rendering\ContentPage). The blocks are views in cms/blocks/, the
    same for the public page, the admin preview and cms:preview; only $context and the layout differ.
    A preview has no strip, feedback or structured data. @component renders the layout after this
    content, so the scripts that the widgets push reach its stack.
--}}
@php
    $long = mb_strlen($document['title']) > 32;
    $wave = $long ? 520 : (int) max(240, min(560, 460 + (mb_strlen($document['title']) - 17) * 100 / 7));
@endphp
@component($context->preview ? 'cms.preview-layout' : 'layouts.app', $layout)
<div>
    <x-schema-markup :schemas="$schemas" />

    <x-site.longread-hero variant="article" tone="light" figure="article-fox-fireside" figure-width="560" figure-height="420" :drift="false">
        @isset($document['kicker'])
            <p class="vk-lr-kicker">{{ $document['kicker'] }}</p>
        @endisset
        <div>
            <h1 @class(['vk-lr-title', 'cms-title', 'vk-lr-title--long' => $long])>{{ $document['title'] }}</h1>
            <x-ink.wave :width="$wave" stroke="5" class="vk-lr-title-wave" />
        </div>
        <p class="vk-lr-hero-lead">
            {{ $lead }}
        </p>
        @if ($dates !== [])
            <dl class="vk-lr-dates">
                @foreach ($dates as [$label, $date])
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ $date }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </x-site.longread-hero>

    @unless ($context->preview)
        <x-page-action-strip />
    @endunless

    <div class="vk-wrap vk-lr-page">
        @include('cms.partials.crumbs', ['current' => $document['breadcrumb'] ?? $document['title']])

        @foreach ($body->opening as $block)
            @include('cms.blocks.'.$block['type'])
        @endforeach

        @php($hasToc = count($body->toc) > 1)
        <div @class(['vk-lr-layout vk-lr-layout--article' => $hasToc, 'cms-column' => ! $hasToc])>
            @if ($body->leadIsWidget)
                {{ $widgets->render('spot-market-conclusion') }}
            @elseif ($body->lead)
                <p class="vk-lr-dropcap vk-lr-lead">
                    {{ $body->lead }}
                </p>
            @endif

            @if ($hasToc)
                <x-site.longread-toc
                    :title="$song ? 'Tällä sivulla' : 'Tässä artikkelissa'"
                    :label="$song ? 'Sivun sisältö' : 'Artikkelin sisältö'"
                    :items="$body->toc"
                />
            @endif

            <article @class(['vk-lr-article cms-body', 'vk-lr-article--wide' => ! $song])>
                @include('cms.partials.parts')

                @unless ($context->preview)
                    <x-page-feedback page-type="article" />
                @endunless

                @php($reviewed = isset($document['reviewed_on']) ? \App\Services\Cms\Rendering\ContentPage::date($document['reviewed_on']) : null)
                @if ($body->closing)
                    @component('cms.blocks.links', ['block' => $body->closing, 'context' => $context])
                        @unless ($song)
                            <x-methodology-byline :updated="$reviewed" date-label="Sisältö tarkistettu" :inked="true" class="pt-2" />
                        @endunless
                    @endcomponent
                @elseif (! $song)
                    <x-methodology-byline :updated="$reviewed" date-label="Sisältö tarkistettu" :inked="true" class="border-t-[1.5px] border-edge pt-6" />
                @endif
            </article>
        </div>
    </div>
</div>
@endcomponent
