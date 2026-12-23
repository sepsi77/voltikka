<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Song page of the music video "Vartti kerrallaan" (VOL-61), a bundled CMS article: the lyrics are visible page text
 * and JSON-LD, the YouTube player loads only after a click, and the page shares its own image.
 */
class VarttiKerrallaanPageTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/artikkeli/vartti-kerrallaan';

    private const DESCRIPTION = 'Vartti kerrallaan on Voltikan rakkauslaulu pörssisähkölle. Katso musiikkivideo, lue sanat ja mistä laulun hintapiikit, nollahinnat ja Estlink 2 kertovat.';

    public function test_the_page_has_the_song_heading_and_is_self_canonical(): void
    {
        $xpath = $this->page();

        $this->assertSame(['Vartti kerrallaan'], $this->texts($xpath, '//h1'));
        $this->assertStringContainsString('Vartti kerrallaan', $this->texts($xpath, '//title')[0]);
        $this->assertSame(
            config('app.url').self::PATH,
            $xpath->query('//link[@rel="canonical"]')->item(0)?->getAttribute('href'),
        );
    }

    public function test_the_lyrics_are_visible_text_in_the_approved_order(): void
    {
        $xpath = $this->page();

        $rendered = [];
        foreach ($xpath->query('//*[@data-song-lyrics]//p[contains(@class,"vk-song-stanza-lines")]') as $stanza) {
            $lines = preg_split('/<br\s*\/?>/', $stanza->ownerDocument->saveHTML($stanza));
            $lines = array_map(fn (string $line) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5))), $lines);
            $rendered[] = array_values(array_filter($lines, fn (string $line) => $line !== ''));
        }

        // Every line of the approved lyrics file, in order and with its stanza boundaries.
        $approved = $this->approvedStanzas();
        $this->assertCount(9, $approved);
        $this->assertSame($approved, $rendered);
    }

    public function test_the_page_has_music_recording_and_video_json_ld(): void
    {
        $schemas = $this->jsonLd();

        $recording = $schemas['MusicRecording'] ?? null;
        $this->assertNotNull($recording);
        $this->assertSame('Vartti kerrallaan', $recording['name']);
        $this->assertSame('fi', $recording['inLanguage']);
        $this->assertSame(
            [config('app.url').self::PATH, 'PT3M25S', '2026-12-07', self::DESCRIPTION],
            [$recording['url'], $recording['duration'], $recording['datePublished'], $recording['description']],
        );
        $this->assertArrayNotHasKey('byArtist', $recording);
        $this->assertSame(['@type' => 'Organization', 'name' => 'Voltikka', 'url' => config('app.url')], $recording['recordingOf']['lyrics']['author']);
        $this->assertSame(
            implode("\n\n", array_map(fn (array $lines) => implode("\n", $lines), $this->approvedStanzas())),
            $recording['recordingOf']['lyrics']['text'],
        );

        $video = $schemas['VideoObject'] ?? null;
        $this->assertNotNull($video);
        $this->assertSame('https://www.youtube-nocookie.com/embed/IGBJ1NcPGkI', $video['embedUrl']);
        $this->assertSame(
            ['2026-12-07', 'PT3M30S', 'Vartti kerrallaan – laulu pörssisähköstä (musiikkivideo)', self::DESCRIPTION],
            [$video['uploadDate'], $video['duration'], $video['name'], $video['description']],
        );
        $this->assertSame(config('app.url').'/images/songs/vartti-kerrallaan/video.webp', $video['thumbnailUrl']);
    }

    public function test_the_player_loads_only_after_a_click_from_a_local_poster(): void
    {
        $xpath = $this->page();

        $poster = $xpath->query('//section[contains(@class,"mr-video")]//a[contains(@class,"mr-video-poster")]');
        $this->assertSame(1, $poster->length);
        $this->assertSame('https://www.youtube.com/watch?v=IGBJ1NcPGkI', $poster->item(0)->getAttribute('href'));
        $this->assertSame('playing = true', $poster->item(0)->getAttribute('x-on:click.prevent'));
        $this->assertSame('Toista video: Vartti kerrallaan, 3:30', $poster->item(0)->getAttribute('aria-label'));

        $image = $xpath->query('.//img', $poster->item(0))->item(0);
        $this->assertSame('/images/songs/vartti-kerrallaan/video.webp', $image->getAttribute('src'));
        $this->assertStringContainsString('/images/songs/vartti-kerrallaan/video-960.webp 960w', $image->getAttribute('srcset'));
        $this->assertStringNotContainsString('ytimg', $image->getAttribute('srcset'));

        // No iframe outside the Alpine template, so the browser requests nothing from YouTube before a click.
        $this->assertSame(0, $xpath->query('//iframe[not(ancestor::template)]')->length);
        $player = $xpath->query('//template[@x-if="playing"]/iframe');
        $this->assertSame(1, $player->length);
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/IGBJ1NcPGkI?', $player->item(0)->getAttribute('src'));
        $this->assertSame('Vartti kerrallaan videona', $player->item(0)->getAttribute('title'));

        foreach (['video.webp', 'video-960.webp', 'og.jpg'] as $file) {
            $this->assertFileExists(public_path('images/songs/vartti-kerrallaan/'.$file));
        }
    }

    public function test_the_article_has_the_background_notes_links_and_feedback(): void
    {
        $xpath = $this->page();
        $article = '//article[contains(@class,"vk-lr-article")]';

        $lead = $this->texts($xpath, '//p[contains(@class,"vk-lr-lead")]');
        $this->assertCount(1, $lead);
        $this->assertStringStartsWith('Vartti kerrallaan kertoo ihmisestä, joka elää pörssisähkön tahdissa.', $lead[0]);
        $this->assertStringContainsString('Estlink 2:n katkeamiseen jouluna 2024', $lead[0]);

        $notes = $xpath->query('//*[@data-song-notes]/div[contains(@class,"vk-song-note")]');
        $this->assertSame(12, $notes->length);
        foreach ($notes as $note) {
            // Each quoted line has exactly one nonempty explanation.
            $this->assertSame(1, $xpath->query('./dt', $note)->length);
            $explanations = $xpath->query('./dd', $note);
            $this->assertSame(1, $explanations->length);
            $this->assertNotSame('', trim($explanations->item(0)->textContent));
        }
        $this->assertSame(['Sanat', 'Mistä laulu kertoo', 'Tekijät'], array_slice($this->texts($xpath, $article.'//h2'), 0, 3));

        // The notes link to the spot price page and the spot-or-fixed article, not only "Lue lisää".
        foreach (['/spot-price', '/sahkosopimus/kannattaako-porssisahko'] as $href) {
            $this->assertSame(1, $xpath->query('//*[@data-song-notes]//dd//a[@href="'.$href.'"]')->length, $href);
        }
        foreach (['/spot-price', '/sahkosopimus/porssisahko', '/sahkosopimus/kannattaako-porssisahko', '/markkinakatsaus'] as $href) {
            $this->assertSame(1, $xpath->query($article.'//section[contains(@class,"vk-lr-more")]//a[@href="'.$href.'"]')->length, $href);
        }

        $this->assertSame(1, $xpath->query($article.'//*[@data-page-feedback]')->length);
    }

    public function test_the_page_shares_its_own_image_and_alt_text(): void
    {
        $xpath = $this->page();
        $image = asset('images/songs/vartti-kerrallaan/og.jpg');
        $alt = 'Piirretty pörssisähkön hintapylväs ja villapaitainen laulaja, otsikkona Vartti kerrallaan';

        $this->assertSame($image, $this->meta($xpath, 'property', 'og:image'));
        $this->assertSame($image, $this->meta($xpath, 'name', 'twitter:image'));
        $this->assertSame($alt, $this->meta($xpath, 'property', 'og:image:alt'));
        $this->assertSame($alt, $this->meta($xpath, 'name', 'twitter:image:alt'));
    }

    public function test_other_pages_keep_the_seasonal_share_image_and_default_alt_text(): void
    {
        $xpath = $this->page('/tietoa');
        $default = 'Voltikka-logo ja piirretty suomalainen maisema';

        $this->assertStringContainsString('/images/og/', $this->meta($xpath, 'property', 'og:image'));
        $this->assertSame($default, $this->meta($xpath, 'property', 'og:image:alt'));
        $this->assertSame($default, $this->meta($xpath, 'name', 'twitter:image:alt'));
    }

    private function page(string $url = self::PATH): \DOMXPath
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$this->get($url)->assertOk()->getContent());

        return new \DOMXPath($document);
    }

    /** @return list<string> */
    private function texts(\DOMXPath $xpath, string $query): array
    {
        $texts = [];
        foreach ($xpath->query($query) as $node) {
            $texts[] = trim(preg_replace('/\s+/u', ' ', $node->textContent));
        }

        return $texts;
    }

    private function meta(\DOMXPath $xpath, string $attribute, string $name): ?string
    {
        return $xpath->query('//meta[@'.$attribute.'="'.$name.'"]')->item(0)?->getAttribute('content');
    }

    /**
     * Stanzas of the approved lyrics file (videos/vartti-kerrallaan/lyrics.txt), without the
     * section headers and empty sections such as [Intro].
     *
     * @return list<list<string>>
     */
    private function approvedStanzas(): array
    {
        $text = file_get_contents(base_path('../videos/vartti-kerrallaan/lyrics.txt'));
        $this->assertNotFalse($text);

        $stanzas = [];
        foreach (preg_split('/^\[[^\]]+\]\s*$/m', $text) as $section) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $section)), fn (string $line) => $line !== ''));
            if ($lines !== []) {
                $stanzas[] = $lines;
            }
        }

        return $stanzas;
    }

    /** @return array<string, array<string, mixed>> */
    private function jsonLd(): array
    {
        $schemas = [];
        foreach ($this->page()->query('//script[@type="application/ld+json"]') as $script) {
            $schema = json_decode($script->textContent, true);
            $schemas[$schema['@type']] = $schema;
        }

        return $schemas;
    }
}
