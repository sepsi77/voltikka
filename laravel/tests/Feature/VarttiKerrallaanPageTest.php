<?php

namespace Tests\Feature;

use App\Livewire\VarttiKerrallaanPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Song page of the music video "Vartti kerrallaan" (VOL-61): the lyrics are visible page text
 * and JSON-LD, the YouTube player loads only after a click, and the page shares its own image.
 */
class VarttiKerrallaanPageTest extends TestCase
{
    use RefreshDatabase;

    /** First and last line of each approved stanza (videos/vartti-kerrallaan/lyrics.txt). */
    private const APPROVED_STANZA_EDGES = [
        ['Mä nään sun käyrässä piikin taas,', 'Olkiluoto kolme, älä laukea nyt.'],
        ['Mä elän vartin kerrallaan,', '(paitsi siirto ja vero) – mä elän vartin kerrallaan.'],
        ['Meil oli leuto syksy ja vettä tekoaltaissa,', 'Tuuli, puhalla mulle vielä.'],
        ['Mä elän vartin kerrallaan,', 'mä elän vartin kerrallaan.'],
        ['Joulupäivänä yks tankkeri hukkas ankkurin,', 'Fingrid, pidä valot päällä.'],
        ['Mä elän vartin kerrallaan,', 'Mä elän vartin kerrallaan.'],
        ['Mä annoin sulle mun yöt ja mun saunavuorot,', 'koska keskimäärin, kulta, sä oot halvempi.'],
        ['Mä elän vartin kerrallaan,', '(paitsi siirto ja vero) – mä elän vartin kerrallaan.'],
        ['Mitä tammikuu maksaa? Sitä ei kukaan tiedä.', 'Futuurit kuiskaa jotain… mä elän vartin kerrallaan.'],
    ];

    public function test_the_page_has_the_song_heading_and_is_self_canonical(): void
    {
        $xpath = $this->page();

        $this->assertSame(['Vartti kerrallaan'], $this->texts($xpath, '//h1'));
        $this->assertStringContainsString('Vartti kerrallaan', $this->texts($xpath, '//title')[0]);
        $this->assertSame(
            config('app.url').'/vartti-kerrallaan',
            $xpath->query('//link[@rel="canonical"]')->item(0)?->getAttribute('href'),
        );
    }

    public function test_the_lyrics_are_visible_text_in_the_approved_order(): void
    {
        $xpath = $this->page();

        $stanzas = $xpath->query('//*[@data-song-lyrics]//p[contains(@class,"vk-song-stanza-lines")]');
        $this->assertSame(count(self::APPROVED_STANZA_EDGES), $stanzas->length);

        $visibleLines = [];
        foreach ($stanzas as $index => $stanza) {
            $lines = array_values(array_filter(array_map(
                fn (string $line) => trim(preg_replace('/\s+/u', ' ', $line)),
                preg_split('/<br\s*\/?>/', $stanza->ownerDocument->saveHTML($stanza)),
            ), fn (string $line) => $line !== ''));
            $lines = array_map(fn (string $line) => trim(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5)), $lines);

            [$first, $last] = self::APPROVED_STANZA_EDGES[$index];
            $this->assertSame($first, $lines[0], "Stanza {$index} starts with the approved line");
            $this->assertSame($last, end($lines), "Stanza {$index} ends with the approved line");
            $visibleLines = [...$visibleLines, ...$lines];
        }

        // The visible lines are exactly the lines that the JSON-LD carries.
        $this->assertSame(
            array_values(array_filter(explode("\n", VarttiKerrallaanPage::lyricsText()))),
            $visibleLines,
        );
    }

    public function test_the_page_has_music_recording_and_video_json_ld(): void
    {
        $schemas = $this->jsonLd();

        $recording = $schemas['MusicRecording'] ?? null;
        $this->assertNotNull($recording);
        $this->assertSame('Vartti kerrallaan', $recording['name']);
        $this->assertSame('fi', $recording['inLanguage']);
        $this->assertArrayNotHasKey('byArtist', $recording);
        $this->assertSame(['@type' => 'Organization', 'name' => 'Voltikka', 'url' => config('app.url')], $recording['recordingOf']['lyrics']['author']);
        $this->assertSame(VarttiKerrallaanPage::lyricsText(), $recording['recordingOf']['lyrics']['text']);

        $video = $schemas['VideoObject'] ?? null;
        $this->assertNotNull($video);
        $this->assertSame('https://www.youtube-nocookie.com/embed/IGBJ1NcPGkI', $video['embedUrl']);
        $this->assertSame('2026-12-07', $video['uploadDate']);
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

        $this->assertSame(12, $xpath->query('//*[@data-song-notes]/div[contains(@class,"vk-song-note")]/dt')->length);
        $this->assertSame(['Sanat', 'Mistä laulu kertoo', 'Tekijät'], array_slice($this->texts($xpath, $article.'//h2'), 0, 3));

        foreach (['/spot-price', '/sahkosopimus/porssisahko', '/sahkosopimus/kannattaako-porssisahko'] as $href) {
            $this->assertGreaterThan(0, $xpath->query($article.'//a[@href="'.$href.'"]')->length, $href);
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

    private function page(string $url = '/vartti-kerrallaan'): \DOMXPath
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
