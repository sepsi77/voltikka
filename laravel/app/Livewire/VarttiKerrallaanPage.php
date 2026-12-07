<?php

namespace App\Livewire;

use Livewire\Component;

/**
 * The song page of Voltikka's music video "Vartti kerrallaan" (VOL-61): the YouTube video,
 * the lyrics as text and what the lines refer to, so the site ranks for the song's name.
 *
 * The root-level URL is temporary (user, 2026-12-07); a shared article path comes with
 * content management (VOL-62). The lyrics live once in LYRICS and feed both the page and the
 * MusicRecording JSON-LD. The video facts match the YouTube upload of 2026-12-07 (VOL-60).
 */
class VarttiKerrallaanPage extends Component
{
    public const URL_PATH = '/vartti-kerrallaan';

    public const VIDEO = [
        'youtube_id' => 'IGBJ1NcPGkI',
        'short_id' => 'Sgte0-MDJAY',
        'uploaded_on' => '2026-12-07',
        'title' => 'Vartti kerrallaan – laulu pörssisähköstä (musiikkivideo)',
        'player_label' => 'Vartti kerrallaan',
        'duration' => 'PT3M30S',
        'duration_label' => '3:30',
        'poster' => '/images/songs/vartti-kerrallaan/video.webp',
        'poster_960' => '/images/songs/vartti-kerrallaan/video-960.webp',
        'caption' => 'Musiikkivideo, 3 min 30 s. Video toistuu YouTubesta, kun painat sitä.',
    ];

    /** Length of the song itself (Suno take, 204.76 s); the video adds about 5 s of credits. */
    public const SONG_DURATION = 'PT3M25S';

    public const DESCRIPTION = 'Vartti kerrallaan on Voltikan rakkauslaulu pörssisähkölle. Katso musiikkivideo, lue sanat ja mistä laulun hintapiikit, nollahinnat ja Estlink 2 kertovat.';

    /**
     * @var list<array{label: string, lines: list<string>}>
     */
    public const LYRICS = [
        ['label' => 'Säkeistö 1', 'lines' => [
            'Mä nään sun käyrässä piikin taas,',
            'pakkasta kolmekymmentä ja tyyntä koko maas.',
            'Huomisen hinnat tuli vähän ennen kahta,',
            'mä päivitän sivua, en sille mitään mahda.',
            'Lattialämmitys pois ja villasukat jalkaan,',
            'sä päätät, milloin mä syön ja milloin meen saunaan.',
            'Olkiluoto kolme, älä laukea nyt.',
        ]],
        ['label' => 'Kertosäe', 'lines' => [
            'Mä elän vartin kerrallaan,',
            'pyykit pyörii kolmelta, kun muut nukkuu vaan.',
            'Varaaja kuumaksi, kun hinta painuu nollaan,',
            'Home Assistant valvoo, kun mä nukahdan.',
            'Kun hinta menee miinukselle, mulle maksetaan',
            '(paitsi siirto ja vero) – mä elän vartin kerrallaan.',
        ]],
        ['label' => 'Säkeistö 2', 'lines' => [
            'Meil oli leuto syksy ja vettä tekoaltaissa,',
            'mut hydrologinen tase kääntyi, ja nyt ollaan pulassa.',
            'Forsmark on huollossa ja Fenno-Skan on poikki,',
            'mä luen tuuliennustetta kuin horoskooppii.',
            'Mä katson tuulivoiman tuotantoa Fingridin sivulta.',
            'Tuuli, puhalla mulle vielä.',
        ]],
        ['label' => 'Kertosäe', 'lines' => [
            'Mä elän vartin kerrallaan,',
            'sähköauto latautuu, kun Suomi nukkuu vaan.',
            'Viides tammikuuta, kello seitsemän illalla,',
            'kaks euroo kolkytviis, ja mä istuin pimeällä.',
            'Se on kilowattitunti, ei kilowatti, muistakaa –',
            'mä elän vartin kerrallaan.',
        ]],
        ['label' => 'Säkeistö 3', 'lines' => [
            'Joulupäivänä yks tankkeri hukkas ankkurin,',
            'se raahas Suomenlahden pohjaa, ja Estlink kakkonen katkes.',
            'Tallinnassa neljätoista senttiä, Helsingissä nolla,',
            'mä lämmitin saunan kolme kertaa päivässä.',
            'Ihan vahingossa, tietty – niinhän ne aina sanoo.',
            'Fingrid, pidä valot päällä.',
        ]],
        ['label' => 'Kertosäe', 'lines' => [
            'Mä elän vartin kerrallaan,',
            'naapuri lukitsi kiinteän ja nukkuu rauhassaan.',
            'Vuoden yli mä maksan vähemmän kuin se,',
            'mut pakkasyönä naapuri nauraa, ja mä palelen.',
            'Mä elän vartin kerrallaan.',
        ]],
        ['label' => 'Väliosa', 'lines' => [
            'Mä annoin sulle mun yöt ja mun saunavuorot,',
            'sä annoit mulle nollat, miinukset ja huiput.',
            'Mä en vaihda kiinteään, vaikka sä satutat,',
            'koska keskimäärin, kulta, sä oot halvempi.',
        ]],
        ['label' => 'Viimeinen kertosäe', 'lines' => [
            'Mä elän vartin kerrallaan,',
            'pyykit pyörii kolmelta, kun muut nukkuu vaan.',
            'Varaaja kuumaksi, kun hinta painuu nollaan,',
            'Home Assistant valvoo, kun mä nukahdan.',
            'Kun hinta menee miinukselle, mulle maksetaan',
            '(paitsi siirto ja vero) – mä elän vartin kerrallaan.',
        ]],
        ['label' => 'Loppu', 'lines' => [
            'Mitä tammikuu maksaa? Sitä ei kukaan tiedä.',
            'Futuurit kuiskaa jotain… mä elän vartin kerrallaan.',
        ]],
    ];

    public static function lyricsText(): string
    {
        return implode("\n\n", array_map(
            fn (array $stanza) => implode("\n", $stanza['lines']),
            self::LYRICS,
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function jsonLdSchemas(): array
    {
        $url = config('app.url').self::URL_PATH;
        $voltikka = ['@type' => 'Organization', 'name' => 'Voltikka', 'url' => config('app.url')];
        $video = self::VIDEO;

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'MusicRecording',
                'name' => 'Vartti kerrallaan',
                'url' => $url,
                'description' => self::DESCRIPTION,
                'duration' => self::SONG_DURATION,
                'inLanguage' => 'fi',
                'datePublished' => $video['uploaded_on'],
                'recordingOf' => [
                    '@type' => 'MusicComposition',
                    'name' => 'Vartti kerrallaan',
                    'inLanguage' => 'fi',
                    // schema.org's lyricist takes only a Person; the lyrics' author takes an
                    // Organization. No byArtist: the vocals are AI-generated (Suno).
                    'lyrics' => ['@type' => 'CreativeWork', 'inLanguage' => 'fi', 'author' => $voltikka, 'text' => self::lyricsText()],
                ],
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'VideoObject',
                'name' => $video['title'],
                'description' => self::DESCRIPTION,
                'thumbnailUrl' => config('app.url').$video['poster'],
                'uploadDate' => $video['uploaded_on'],
                'duration' => $video['duration'],
                'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$video['youtube_id'],
                'publisher' => $voltikka,
            ],
        ];
    }

    public function render()
    {
        return view('livewire.vartti-kerrallaan-page', [
            'video' => self::VIDEO,
            'lyrics' => self::LYRICS,
            'jsonLdSchemas' => $this->jsonLdSchemas(),
        ])->layout('layouts.app', [
            'title' => 'Vartti kerrallaan – laulu pörssisähköstä: video ja sanat | Voltikka',
            'metaDescription' => self::DESCRIPTION,
            'canonical' => config('app.url').self::URL_PATH,
            'ogImageUrl' => asset('images/songs/vartti-kerrallaan/og.jpg'),
            'ogImageAlt' => 'Piirretty pörssisähkön hintapylväs ja villapaitainen laulaja, otsikkona Vartti kerrallaan',
        ]);
    }
}
