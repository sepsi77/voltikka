<?php

namespace App\Services\Cms\Rendering;

use App\Livewire\AboutPage;
use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentListing;
use App\Services\Cms\Documents\Widgets;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * The page of a content, from its published document or, in a preview, from any revision. The views
 * are resources/views/cms/: article, category and index. A review comes here only for its preview.
 */
final class ContentPage
{
    public function __construct(
        private readonly WidgetViews $widgets,
        private readonly ContentListing $listing,
        private readonly ReviewPage $review,
    ) {}

    /** @param  array<string, mixed>  $document */
    public function view(CmsContent $content, array $document, RenderContext $context): View
    {
        if ($content->type === CmsContent::TYPE_REVIEW) {
            return $this->review->preview($content, $document, $context);
        }

        $body = ComposedBody::of($content->type, $document['blocks'], $context, $this->widgets);
        $ancestors = $context->ancestors($content->type, $document);
        $path = $content->currentPath();
        $data = [
            'context' => $context,
            'widgets' => $this->widgets,
            'type' => $content->type,
            'document' => $document,
            'body' => $body,
            'crumbs' => match (true) {
                Str::startsWith((string) $content->fixed_path, '/sahkosopimus/') => [['title' => 'Sähkösopimukset', 'url' => '/sahkosopimus']],
                $ancestors !== [] || $path === null || Str::startsWith($path, '/artikkeli/') => [['title' => 'Artikkelit', 'url' => '/artikkeli'], ...$ancestors],
                default => [],
            },
        ];
        $title = $document['seo_title'] ?? $document['title'].' | Voltikka';
        $layout = ['title' => $title, 'metaDescription' => $document['seo_description'], 'canonical' => config('app.url').$path];

        if ($content->type === CmsContent::TYPE_CATEGORY) {
            return view('cms.category', $data + ['layout' => $layout, 'lists' => $this->listing->category($content->id, $document)]);
        }

        if (isset($document['social_image']) && ! $context->preview) {
            $layout['ogImageUrl'] = url($context->asset($document['social_image']['asset_id'])->social()->url());
            $layout['ogImageAlt'] = $document['social_image']['alt'];
        }

        return view('cms.article', $data + [
            'layout' => $layout,
            'lead' => (isset($document['lead_widget']) ? $this->widgets->lead($document['lead_widget']).' ' : '').$document['lead'],
            'dates' => $this->dates($document),
            // The page of a song reads as in its own page before the CMS: a narrower column, no byline.
            'song' => $this->blocks($document, 'lyrics') !== [],
            'schemas' => $context->preview ? [] : $this->schemas($content, $document, $context),
        ]);
    }

    public function index(RenderContext $context): View
    {
        return view('cms.index', ['context' => $context, 'lists' => $this->listing->index(), 'layout' => [
            'title' => 'Artikkelit sähkön hinnasta ja sähkösopimuksista | Voltikka',
            'metaDescription' => 'Voltikan artikkelit kertovat, mitä sähkö maksaa, miksi hinta liikkuu ja milloin sähkösopimus kannattaa vaihtaa.',
            'canonical' => config('app.url').'/artikkeli',
        ]]);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<array{string, string}> label and date for the hero
     */
    private function dates(array $document): array
    {
        $market = $this->widgets->marketDate($document);

        return array_values(array_filter([
            $market === null ? null : ['Markkina- ja ennustetiedot päivitetty', self::date($market)],
            isset($document['published_on']) ? ['Julkaistu', self::date($document['published_on'])] : null,
            isset($document['reviewed_on']) && $market !== null ? ['Artikkeli tarkistettu', self::date($document['reviewed_on'])] : null,
        ]));
    }

    public static function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j.n.Y');
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<array<string, mixed>>
     */
    private function schemas(CmsContent $content, array $document, RenderContext $context): array
    {
        $url = config('app.url').$content->currentPath();
        $voltikka = ['@type' => 'Organization', 'name' => 'Voltikka', 'url' => config('app.url')];
        $videos = array_map(fn (array $video) => [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => $video['title'],
            'description' => $document['seo_description'],
            'thumbnailUrl' => url($context->picture($video['poster_asset_id'])['src']),
            'uploadDate' => $video['uploaded_on'],
            'duration' => $video['duration'],
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$video['youtube_id'],
            'publisher' => $voltikka,
        ], $this->blocks($document, 'video'));

        $song = array_find($this->blocks($document, 'lyrics'), fn (array $lyrics) => isset($lyrics['recording']));
        if ($song !== null && $videos !== []) {
            return [$this->recording($song, $document, $url, $voltikka), ...$videos];
        }

        // A page with live figures says how fresh they are: their date, or else the day of reading.
        $marketDate = $this->widgets->marketDate($document);
        $modified = $marketDate === null && Widgets::live($document) !== []
            ? now('Europe/Helsinki')->toDateString()
            : $document['reviewed_on'] ?? self::helsinkiDate($content->published_at);

        return [array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $document['title'],
            'description' => $document['seo_description'],
            'image' => isset($document['social_image']) ? url($context->asset($document['social_image']['asset_id'])->social()->url()) : null,
            'author' => AboutPage::maintainerSchema(),
            'publisher' => $voltikka,
            'datePublished' => $document['published_on'] ?? self::helsinkiDate($content->first_published_at),
            'dateModified' => $modified,
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
            'temporalCoverage' => $marketDate,
        ]), ...$videos];
    }

    /**
     * @param  array<string, mixed>  $song
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $voltikka
     * @return array<string, mixed>
     */
    private function recording(array $song, array $document, string $url, array $voltikka): array
    {
        $recording = $song['recording'];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'MusicRecording',
            'name' => $recording['name'],
            'url' => $url,
            'description' => $document['seo_description'],
            'duration' => $recording['duration'],
            'inLanguage' => 'fi',
            'datePublished' => $recording['published_on'],
            'recordingOf' => [
                '@type' => 'MusicComposition',
                'name' => $recording['name'],
                'inLanguage' => 'fi',
                // The lyrics' author takes an Organization; schema.org's lyricist and byArtist would
                // name a person, and the vocals of our song are AI-generated.
                'lyrics' => [
                    '@type' => 'CreativeWork',
                    'inLanguage' => 'fi',
                    'author' => $voltikka,
                    'text' => implode("\n\n", array_map(fn (array $stanza) => implode("\n", $stanza['lines']), $song['stanzas'])),
                ],
            ],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
        ];
    }

    private static function helsinkiDate(\DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->setTimezone('Europe/Helsinki')->toDateString();
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<array<string, mixed>>
     */
    private function blocks(array $document, string $type): array
    {
        return array_values(array_filter($document['blocks'], fn (array $block) => $block['type'] === $type));
    }
}
