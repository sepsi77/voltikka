<?php

namespace Tests\Feature\Cms;

use DOMDocument;
use DOMXPath;

/** A page as a browser parses it. */
final class LoadedPage
{
    private DOMXPath $xpath;

    public function __construct(public readonly string $html)
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
        $this->xpath = new DOMXPath($document);
    }

    /** @return list<\DOMNode> */
    public function all(string $query): array
    {
        return iterator_to_array($this->xpath->query($query), false);
    }

    public function text(\DOMNode $node): string
    {
        return trim(preg_replace('~\s+~', ' ', $node->textContent));
    }

    /** @return list<string> */
    public function texts(string $query): array
    {
        return array_map($this->text(...), $this->all($query));
    }

    /** @return list<string> */
    public function values(string $query): array
    {
        return array_map(fn (\DOMNode $attribute) => $attribute->nodeValue, $this->all($query));
    }

    /** @return list<array<string, mixed>> */
    public function schemas(): array
    {
        return array_merge(...array_map(function (string $json) {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

            return array_is_list($data) ? $data : [$data];
        }, $this->values("//script[@type='application/ld+json']")));
    }

    /** The section of a heading, without the request ids of Livewire. */
    public function section(string $heading): string
    {
        $section = $this->all("//section[.//*[@id='{$heading}']][last()]")[0];

        return preg_replace('~ wire:[a-z.:-]+=("[^"]*"|\'[^\']*\')~', '', $section->ownerDocument->saveHTML($section));
    }

    /** @return list<string> the scripts with chart data, in a fixed order */
    public function chartScripts(): array
    {
        $scripts = array_values(array_filter($this->values('//script[not(@src) and not(@type="application/ld+json")]'), fn (string $script) => str_contains($script, 'new Chart(')));
        sort($scripts);

        return $scripts;
    }
}
