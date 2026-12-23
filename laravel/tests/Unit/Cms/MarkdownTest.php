<?php

namespace Tests\Unit\Cms;

use App\Services\Cms\Markdown\LinkPolicy;
use App\Services\Cms\Markdown\Markdown;
use App\Services\Cms\Rendering\LinkTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MarkdownTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function refusedDestinations(): array
    {
        return array_map(fn (string $href) => [$href], [
            'script' => 'javascript:alert(1)',
            'script in capitals' => 'JaVaScRiPt:alert(1)',
            'script with a tab' => "java\tscript:alert(1)",
            'data' => 'data:text/html,<script>alert(1)</script>',
            'vbscript' => 'vbscript:x',
            'file' => 'file:///etc/passwd',
            'another host without scheme' => '//evil.example',
            'another host with a backslash' => '/\\evil.example',
            'user name before the host' => 'https://voltikka.fi@evil.example/',
            'password before the host' => 'https://voltikka.fi:443@evil.example/',
            'no host' => 'https:///path',
            'relative path' => 'spot-price',
            'managed link in capitals' => 'cms:ARTICLE',
            'managed link without id' => 'cms:',
            'empty' => '',
        ]);
    }

    #[DataProvider('refusedDestinations')]
    public function test_it_refuses_a_link_destination(string $href): void
    {
        $this->assertNotNull(LinkPolicy::problem($href));
    }

    /** @return array<string, array{string}> */
    public static function acceptedDestinations(): array
    {
        return array_map(fn (string $href) => [$href], array_combine($links = [
            '/', '/spot-price?x=1#y', '#video', 'https://www.youtube.com/watch?v=IGBJ1NcPGkI', 'http://localhost:8000/x',
            'mailto:info@voltikka.fi', 'cms:article-guide', 'cms:01kd5v0e6m#sanat',
        ], $links));
    }

    #[DataProvider('acceptedDestinations')]
    public function test_it_accepts_a_link_destination(string $href): void
    {
        $this->assertNull(LinkPolicy::problem($href));
    }

    public function test_inspection_names_each_refused_element(): void
    {
        $problems = fn (string $markdown, bool $inline = false) => (new Markdown)->inspect($markdown, $inline)['problems'];

        $this->assertSame([], $problems("Teksti **lihavoituna** ja [linkki](/x).\n\n- yksi\n- kaksi\n\n> Lainaus\n\n1\u{00A0}600 &nbsp; < 5 & 6"));
        $this->assertSame(['HTML is not allowed.'], $problems('<script>alert(1)</script>'));
        $this->assertSame(['HTML is not allowed.'], $problems('Teksti <b onclick="x()">x</b>'));
        $this->assertSame(['HTML is not allowed.'], $problems('Teksti <br> x', inline: true));
        $this->assertStringContainsString('image block', $problems('![kuva](/x.png)')[0]);
        $this->assertStringContainsString('heading block', $problems('## Otsikko')[0]);
        $this->assertCount(1, $problems("```\nkoodi\n```"));
        $this->assertStringContainsString('javascript:alert(1)', $problems('[x](javascript&colon;alert(1))')[0]);
        $this->assertStringContainsString('javascript:alert(1)', $problems('<javascript:alert(1)>', inline: true)[0]);
        $this->assertStringContainsString('javascript:alert(1)', $problems("[x][1]\n\n[1]: javascript:alert(1)")[0]);
    }

    public function test_rendering_resolves_managed_links_and_keeps_the_text_of_a_link_without_target(): void
    {
        $markdown = new Markdown;
        $text = 'Katso [**opas**](cms:article-guide#hinta) ja [luonnos](cms:draft) tai [hinnat](/spot-price "Nyt").';
        $resolve = fn (string $id) => $id === 'article-guide' ? new LinkTarget('/artikkeli/opas') : null;

        $this->assertSame(
            'Katso <a class="vk-text-link vk-focus" href="/artikkeli/opas#hinta"><strong>opas</strong></a> ja luonnos tai <a class="vk-text-link vk-focus" href="/spot-price" title="Nyt">hinnat</a>.',
            $markdown->inline($text, $resolve),
        );
        $this->assertStringNotContainsString('cms:', $markdown->block($text));
        $this->assertSame(['article-guide', 'draft'], $markdown->inspect($text, true)['managed_ids']);
    }

    public function test_rendering_is_safe_without_an_earlier_validation(): void
    {
        $html = (new Markdown)->block("<script>x</script>\n\n[a](javascript:alert(1)) ![b](https://evil.example/x.png) <i>c</i>");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringContainsString('a b', $html);
    }

    public function test_inline_text_has_no_block_elements(): void
    {
        $this->assertSame('1. Ei lista', (new Markdown)->inline('1. Ei lista'));
        $this->assertSame("<ol>\n<li>Lista</li>\n</ol>", (new Markdown)->block('1. Lista'));
    }

    /** The lists of the site draw their own numbers with a CSS counter, which ignores `start`. */
    public function test_a_numbered_list_starts_at_the_number_of_the_text(): void
    {
        $html = (new Markdown)->block("3. Kolmas\n4. Neljäs\n\nTeksti.\n\n1. Ensimmäinen\n\nTeksti.\n\n- Merkki");

        $this->assertSame(1, substr_count($html, 'counter-reset'));
        $this->assertStringContainsString('<ol style="counter-reset: lr-num 2" start="3">', $html);
    }

    /** @return array<string, array{string, string}> */
    public static function refusedElements(): array
    {
        $link = '<a class="vk-text-link vk-focus" href="/x">linkki</a>';

        return [
            'heading' => ["## Otsikko [linkki](/x)\n\nTeksti", "<p>Otsikko {$link}</p>\n<p>Teksti</p>"],
            'underlined heading' => ["Otsikko\n===", '<p>Otsikko</p>'],
            'fenced code' => ["```php\n<b>koodi</b>\n```", "<p>&lt;b&gt;koodi&lt;/b&gt;\n</p>"],
            'indented code' => ['    koodi', "<p>koodi\n</p>"],
            'inline code' => ['A `<b>` ja *b*', '<p>A &lt;b&gt; ja <em>b</em></p>'],
            'rule' => ["A\n\n***\n\nB", "<p>A</p>\n<p>B</p>"],
            'block of HTML' => ['<div onclick="x()">a</div>', '<p>&lt;div onclick=&quot;x()&quot;&gt;a&lt;/div&gt;</p>'],
            'inside a quote and a list' => ["> # Otsikko [linkki](/x)\n\n- # Kohta", "<blockquote>\n<p>Otsikko {$link}</p>\n</blockquote>\n<ul>\n<li>Kohta</li>\n</ul>"],
            'bad link in a heading' => ['# [teksti](javascript:x)', '<p>teksti</p>'],
            'picture with a link' => ['[![kuva](/x.png) lisää](/x)', '<p><a class="vk-text-link vk-focus" href="/x">kuva lisää</a></p>'],
        ];
    }

    #[DataProvider('refusedElements')]
    public function test_rendering_keeps_only_the_text_and_links_of_a_refused_element(string $markdown, string $html): void
    {
        $this->assertNotSame([], (new Markdown)->inspect($markdown, false)['problems']);
        $this->assertSame($html, (new Markdown)->block($markdown));
    }
}
