<?php

namespace App\Services\Cms\Markdown;

use Closure;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\InlinesOnly\InlinesOnlyExtension;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * The Markdown of CMS prose, in two forms: block (paragraphs, lists, quotes) and inline (one line).
 * `inspect()` is the validation, `block()` and `inline()` render. Rendering applies the same rules
 * again and never depends on an earlier validation.
 */
final class Markdown
{
    /** Everything else is refused: code, HTML, images, headings and rules have blocks or no use. */
    private const ALLOWED_NODES = [
        Document::class, Paragraph::class, ListBlock::class, ListItem::class, BlockQuote::class,
        Text::class, Newline::class, Strong::class, Emphasis::class, Link::class,
    ];

    private const LINK_CLASS = 'vk-text-link vk-focus';

    /** @var array<string, Environment> */
    private array $environments = [];

    /** @return array{problems: list<string>, managed_ids: list<string>} */
    public function inspect(string $markdown, bool $inline): array
    {
        $problems = [];
        $managed = [];
        foreach ($this->nodes($this->parse($markdown, $inline)) as $node) {
            if (! in_array($node::class, self::ALLOWED_NODES, true)) {
                $problems[] = match ($node::class) {
                    HtmlBlock::class, HtmlInline::class => 'HTML is not allowed.',
                    Image::class => 'Images are not allowed in Markdown; use an image block.',
                    Heading::class => 'Headings are not allowed in Markdown; use a heading block.',
                    default => 'Markdown element '.class_basename($node).' is not allowed.',
                };
            } elseif ($node instanceof Link) {
                $href = $node->getUrl();
                if (($problem = LinkPolicy::problem($href)) !== null) {
                    $problems[] = "Link \"{$href}\": {$problem}";
                } elseif (($id = LinkPolicy::managedId($href)) !== null) {
                    $managed[] = $id;
                }
            }
        }

        return ['problems' => array_values(array_unique($problems)), 'managed_ids' => array_values(array_unique($managed))];
    }

    /**
     * @param  (Closure(string): ?string)|null  $resolve  content id => current URL, or null when the
     *                                                    reader must not get a link; the text stays
     */
    public function block(string $markdown, ?Closure $resolve = null): string
    {
        return $this->render($markdown, false, $resolve);
    }

    /** @param  (Closure(string): ?string)|null  $resolve  as in block() */
    public function inline(string $markdown, ?Closure $resolve = null): string
    {
        return $this->render($markdown, true, $resolve);
    }

    private function render(string $markdown, bool $inline, ?Closure $resolve): string
    {
        $document = $this->parse($markdown, $inline);
        foreach ($this->nodes($document) as $node) {
            if ($node instanceof Image) {
                $this->unwrap($node);
            } elseif ($node instanceof Link) {
                $url = $this->url($node->getUrl(), $resolve);
                if ($url === null) {
                    $this->unwrap($node);
                } else {
                    $node->setUrl($url);
                    $node->data->set('attributes/class', self::LINK_CLASS);
                }
            }
        }

        return trim((new HtmlRenderer($this->environment($inline)))->renderDocument($document)->getContent());
    }

    private function url(string $href, ?Closure $resolve): ?string
    {
        if (LinkPolicy::problem($href) !== null) {
            return null;
        }
        if (($id = LinkPolicy::managedId($href)) === null) {
            return $href;
        }
        $url = $resolve === null ? null : $resolve($id);

        return $url === null ? null : $url.LinkPolicy::managedFragment($href);
    }

    private function unwrap(Node $node): void
    {
        foreach ([...$node->children()] as $child) {
            $node->insertBefore($child);
        }
        $node->detach();
    }

    /** @return list<Node> collected first, so that a caller can change the tree */
    private function nodes(Document $document): array
    {
        return iterator_to_array($document->iterator(), false);
    }

    private function parse(string $markdown, bool $inline): Document
    {
        return (new MarkdownParser($this->environment($inline)))->parse($markdown);
    }

    private function environment(bool $inline): Environment
    {
        return $this->environments[$inline ? 'inline' : 'block'] ??= (new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]))->addExtension($inline ? new InlinesOnlyExtension : new CommonMarkCoreExtension);
    }
}
