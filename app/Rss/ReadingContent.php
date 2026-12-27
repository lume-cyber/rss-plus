<?php

namespace App\Rss;

use Dom\HTMLDocument;
use Dom\Node;
use SimpleXMLElement;

final readonly class ReadingContent
{
    public const LIMIT = 32768;
    private const INPUT_LIMIT = 131072;
    private const DROP = ['script', 'style', 'template', 'noscript', 'iframe', 'frame', 'object', 'embed',
        'form', 'input', 'select', 'textarea', 'button', 'svg', 'math', 'audio', 'video', 'canvas', 'picture'];
    private const BLOCK = ['div', 'section', 'article', 'p', 'blockquote', 'li', 'br', 'pre', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr', 'td'];

    private function __construct(public string $text, public string $kind, public bool $truncated)
    {
    }

    public static function extract(SimpleXMLElement $entry, bool $atom): ?self
    {
        if ($atom) {
            foreach (['content', 'summary'] as $field) {
                $element = $entry->{$field};
                if (!isset($entry->{$field}) || isset($element['src'])) {
                    continue;
                }
                $type = strtolower(trim(explode(';', (string) ($element['type'] ?? 'text'))[0]));
                $result = match ($type) {
                    'text', 'text/plain' => self::clean((string) $element, "atom-$field", false),
                    'html', 'text/html' => self::clean((string) $element, "atom-$field", true),
                    'xhtml', 'application/xhtml+xml' => self::xhtml($element, "atom-$field"),
                    default => null,
                };
                if ($result) {
                    return $result;
                }
            }
            return null;
        }
        $encoded = $entry->children('http://purl.org/rss/1.0/modules/content/')->encoded ?? '';
        return self::clean((string) $encoded, 'rss-content', true)
            ?? self::clean((string) $entry->description, 'rss-description', true);
    }

    private static function xhtml(SimpleXMLElement $element, string $kind): ?self
    {
        // Walk the already validated XML by local name, including prefixed XHTML.
        $text = '';
        self::append(dom_import_simplexml($element), $text, 0);
        return self::clean($text, $kind, false);
    }

    private static function clean(string $input, string $kind, bool $html): ?self
    {
        if (trim($input) === '') {
            return null;
        }
        $cut = strlen($input) > self::INPUT_LIMIT;
        $text = mb_strcut($input, 0, self::INPUT_LIMIT, 'UTF-8');
        if ($html && strpbrk($text, '<&') !== false) {
            // PHP's offline HTML5 parser never loads resources. Keep only text
            // nodes, never attributes, links, markup or serialized DOM output.
            try {
                $doc = HTMLDocument::createFromString($text, LIBXML_NOERROR, 'UTF-8');
                $text = '';
                if ($doc->body) {
                    self::append($doc->body, $text, 0);
                }
            } catch (\ValueError|\DOMException) {
                return null;
            }
        }
        $text = trim((string) preg_replace(['/[^\S\n]+/u', '/ *\n[ \n]*/'], [' ', "\n\n"], $text));
        if ($text === '') {
            return null;
        }
        return new self(mb_strcut($text, 0, self::LIMIT, 'UTF-8'), $kind, $cut || strlen($text) > self::LIMIT);
    }

    private static function append(Node|\DOMNode $node, string &$text, int $depth): void
    {
        if ($depth > 64) {
            return;
        }
        foreach ($node->childNodes as $child) {
            if (strlen($text) > self::INPUT_LIMIT) {
                return;
            }
            if ($child instanceof \Dom\Text || $child instanceof \DOMText) {
                $text .= str_replace(["\r", "\n"], ' ', $child->data);
            } elseif ($child instanceof \Dom\Element || $child instanceof \DOMElement) {
                $tag = strtolower($child->localName);
                if (in_array($tag, self::DROP, true) || $child->hasAttribute('hidden')) {
                    continue;
                }
                $break = in_array($tag, self::BLOCK, true) ? "\n" : '';
                $text .= $break;
                self::append($child, $text, $depth + 1);
                $text .= $break;
            }
        }
    }
}
