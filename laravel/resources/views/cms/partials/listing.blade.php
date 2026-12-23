{{--
    One listing of public contents: $name (categories, featured, articles), $heading and $contents.
    Each row has one link; its area covers the row. An empty listing shows nothing.
--}}
@if ($contents->isNotEmpty())
    <section class="cms-listing" aria-labelledby="{{ $name }}-otsikko">
        <x-site.section-heading :id="$name.'-otsikko'" :wave="max(120, min(320, 60 + 11 * mb_strlen($heading)))">{{ $heading }}</x-site.section-heading>
        <ul class="cms-rows" data-list="{{ $name }}">
            @foreach ($contents as $content)
                @php
                    $listed = $content->publishedRevision->document;
                    $picture = \App\Services\Cms\Rendering\ListingPicture::of($listed);
                    $picture = $picture === null ? null : $context->picture($picture);
                @endphp
                <li class="cms-row">
                    <div class="cms-row-text">
                        <h3 class="cms-row-title"><a href="{{ $content->currentPath() }}" class="vk-focus">{{ $listed['title'] }}</a></h3>
                        <p class="cms-row-lead">{{ $listed['lead'] ?? $listed['seo_description'] }}</p>
                        @isset($listed['published_on'])
                            <p class="cms-row-date">Julkaistu {{ \App\Services\Cms\Rendering\ContentPage::date($listed['published_on']) }}</p>
                        @endisset
                    </div>
                    @if ($picture)
                        <img
                            class="cms-row-picture"
                            src="{{ $picture['src'] }}"
                            @if ($picture['srcset']) srcset="{{ $picture['srcset'] }}" sizes="(min-width: 768px) 320px, calc(100vw - 32px)" @endif
                            alt=""
                            width="{{ $picture['width'] }}"
                            height="{{ $picture['height'] }}"
                            loading="lazy"
                            decoding="async"
                        >
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
