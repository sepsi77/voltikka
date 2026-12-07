<?php

namespace Tests\Feature;

use App\Livewire\VarttiKerrallaanPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Song page of the music video "Vartti kerrallaan" (VOL-61): the lyrics are page text and
 * JSON-LD, the YouTube player loads only after a click, and the page shares its own image.
 */
class VarttiKerrallaanPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_shows_the_song_lyrics_and_is_self_canonical(): void
    {
        $response = $this->get('/vartti-kerrallaan')->assertOk();

        $response->assertSee('<h1 class="vk-lr-title">Vartti kerrallaan</h1>', false);
        $response->assertSee('<title>Vartti kerrallaan – laulu pörssisähköstä: video ja sanat | Voltikka</title>', false);
        $response->assertSee('<link rel="canonical" href="'.config('app.url').'/vartti-kerrallaan">', false);

        foreach (VarttiKerrallaanPage::LYRICS as $stanza) {
            foreach ($stanza['lines'] as $line) {
                $response->assertSee($line);
            }
        }
    }

    public function test_the_page_has_music_recording_and_video_json_ld(): void
    {
        $content = $this->get('/vartti-kerrallaan')->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">\s*(.+?)\s*</script>#s', $content, $matches);
        $schemas = collect($matches[1])->map(fn (string $json) => json_decode($json, true))->keyBy('@type');

        $recording = $schemas->get('MusicRecording');
        $this->assertNotNull($recording);
        $this->assertSame('Vartti kerrallaan', $recording['name']);
        $this->assertSame('fi', $recording['inLanguage']);
        $this->assertSame(VarttiKerrallaanPage::lyricsText(), $recording['recordingOf']['lyrics']['text']);
        $this->assertStringContainsString('Mä elän vartin kerrallaan,', $recording['recordingOf']['lyrics']['text']);

        $video = $schemas->get('VideoObject');
        $this->assertNotNull($video);
        $this->assertSame('https://www.youtube-nocookie.com/embed/IGBJ1NcPGkI', $video['embedUrl']);
        $this->assertSame('2026-12-07', $video['uploadDate']);
        $this->assertSame(config('app.url').'/images/songs/vartti-kerrallaan/video.webp', $video['thumbnailUrl']);
    }

    public function test_the_player_loads_only_after_a_click_and_the_poster_exists(): void
    {
        $content = $this->get('/vartti-kerrallaan')->assertOk()->getContent();

        $this->assertStringContainsString('href="https://www.youtube.com/watch?v=IGBJ1NcPGkI"', $content);
        $this->assertStringContainsString('aria-label="Toista video: Vartti kerrallaan -musiikkivideo, 3:30"', $content);
        // The iframe exists only inside the Alpine template, so the browser loads it after a click.
        $this->assertMatchesRegularExpression('#<template x-if="playing">\s*<iframe[^>]+youtube-nocookie\.com/embed/IGBJ1NcPGkI#', $content);

        foreach (['video.webp', 'video-960.webp', 'og.jpg'] as $file) {
            $this->assertFileExists(public_path('images/songs/vartti-kerrallaan/'.$file));
        }
    }

    public function test_the_page_shares_its_own_image(): void
    {
        $response = $this->get('/vartti-kerrallaan')->assertOk();

        $image = asset('images/songs/vartti-kerrallaan/og.jpg');
        $response->assertSee('<meta property="og:image" content="'.$image.'">', false);
        $response->assertSee('<meta name="twitter:image" content="'.$image.'">', false);
        $response->assertDontSee('Voltikka-logo ja piirretty suomalainen maisema');
    }

    public function test_other_pages_keep_the_seasonal_share_image(): void
    {
        $this->get('/tietoa')
            ->assertOk()
            ->assertSee('Voltikka-logo ja piirretty suomalainen maisema')
            ->assertDontSee('images/songs/vartti-kerrallaan/og.jpg');
    }
}
