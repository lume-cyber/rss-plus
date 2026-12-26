<?php

namespace App\Config;

use App\Rss\FeedFetchException;
use App\Rss\Http\PublicDestination;
use App\Rss\SecureXml;
use DOMDocument;
use DOMElement;
use UnexpectedValueException;

final class Opml
{
    private const NS = 'https://github.com/lume-cyber/rss-plus/opml';
    public const LIMIT = 500;

    public function __construct(private PublicDestination $destination)
    {
    }

    public function parse(#[\SensitiveParameter] string $data): array
    {
        $root = SecureXml::parse($data)->documentElement;
        if ($root->tagName !== 'opml' || !in_array($root->getAttribute('version'), ['1.0', '2.0'], true)) {
            throw new UnexpectedValueException('Expected OPML 1.0 or 2.0.');
        }

        $body = null;
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMElement && $node->tagName === 'body') {
                if ($body) {
                    throw new UnexpectedValueException('Unexpected second OPML body.');
                }
                $body = $node;
            }
        }
        if (!$body || $root->getElementsByTagName('*')->length > 2000) {
            throw new UnexpectedValueException('Missing body or too many elements (maximum 2,000).');
        }

        $rows = [];
        $first = [];
        $this->walk($body, [], 1, $rows, $first);
        return $rows;
    }

    private function walk(DOMElement $parent, array $folders, int $depth, array &$rows, array &$first): void
    {
        foreach ($parent->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->tagName !== 'outline') {
                continue;
            }
            if ($depth > 12) {
                throw new UnexpectedValueException('Maximum outline depth is 12.');
            }

            $label = trim($node->getAttribute('text'));
            if ($label === '') {
                $label = trim($node->getAttribute('title'));
            }
            $nested = $folders;
            $type = strtolower($node->getAttribute('type'));
            $hasUrl = $node->hasAttribute('xmlUrl') || $node->hasAttribute('xmlurl');
            if ($hasUrl || in_array($type, ['rss', 'atom', 'feed'], true)) {
                $id = count($rows);
                if ($id >= self::LIMIT) {
                    throw new UnexpectedValueException('Maximum 500 subscriptions per file.');
                }

                $url = trim($node->getAttribute($node->hasAttribute('xmlUrl') ? 'xmlUrl' : 'xmlurl'));
                $row = $this->subscription($node, $label, $url, $folders);
                if ($row['status'] === 'ready') {
                    $key = self::key($row['url']);
                    if (isset($first[$key])) {
                        $index = $first[$key];
                        $rows[$index]['tags'] = $this->mergeTags($rows[$index]['tags'], $row['tags']);
                        $row['status'] = 'duplicate';
                    } else {
                        $first[$key] = $id;
                    }
                }
                $rows[] = ['id' => $id] + $row;
            } elseif ($label !== '') {
                $nested = $this->mergeTags($folders, [$this->tag($label)]);
            }
            $this->walk($node, $nested, $depth + 1, $rows, $first);
        }
    }

    private function subscription(DOMElement $node, string $label, #[\SensitiveParameter] string $url, array $folders): array
    {
        $invalid = ['status' => 'invalid', 'name' => 'Invalid or blocked feed URL', 'url' => '', 'tags' => []];
        if (strlen($url) > 2048 || str_contains($url, "\n") || str_contains($url, "\r")) {
            return $invalid;
        }
        try {
            $host = $this->destination->validatedHost($url);
        } catch (FeedFetchException) {
            return $invalid;
        }
        [$scheme, $rest] = explode(':', $url, 2);
        $url = strtolower($scheme) . ':' . $rest;
        $name = preg_replace('/[\s\x7f_]+/u', ' ', strtr($label, '[]', '()'));
        $name = trim(mb_substr($name, 0, 200));
        if ($name === '') {
            $name = substr($host, 0, 200);
        }

        $tags = $folders;
        $exact = json_decode($node->getAttributeNS(self::NS, 'tags'), true, 3);
        if (is_array($exact) && array_is_list($exact) && count($exact) <= 20
            && !array_filter($exact, fn ($tag) => !is_string($tag) || !preg_match('/^#[^\s#\p{C}]{1,79}$/uD', $tag))) {
            $tags = $this->mergeTags($tags, $exact);
        } else {
            foreach (preg_split('~[,/]~', $node->getAttribute('category'), 21) as $category) {
                $tags = $this->mergeTags($tags, [$this->tag($category)]);
            }
        }

        $color = $node->getAttributeNS(self::NS, 'color');
        if (!preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $color)) {
            $color = '';
        }
        $hidden = $node->getAttributeNS(self::NS, 'hidden') === 'true';
        return compact('name', 'url', 'tags', 'color', 'hidden') + ['status' => 'ready'];
    }

    private function tag(string $text): string
    {
        $tag = trim(preg_replace('/[\s#\p{C},]+/u', '-', $text), '-');
        return $tag === '' ? '' : '#' . mb_substr($tag, 0, 79);
    }

    private function mergeTags(array $a, array $b): array
    {
        return array_slice(array_values(array_unique(array_filter([...$a, ...$b]))), 0, 20);
    }

    // Ignore fragments and default ports only for comparison. Keep query bytes intact.
    public static function key(#[\SensitiveParameter] string $url): string
    {
        $parts = parse_url($url);
        if (!isset($parts['scheme'], $parts['host']) || isset($parts['user'])) {
            return $url;
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port . ($parts['path'] ?? '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public function export(RssConfig $config): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElement('opml'));
        $root->setAttribute('version', '2.0');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:rssplus', self::NS);
        $head = $root->appendChild($doc->createElement('head'));
        $head->appendChild($doc->createElement('title', 'RSS+ subscriptions'));
        $body = $root->appendChild($doc->createElement('body'));
        foreach ($config->getFeedUrls() as $url) {
            $outline = $body->appendChild($doc->createElement('outline'));
            $outline->setAttribute('type', 'rss');
            $outline->setAttribute('text', $config->getName($url));
            $outline->setAttribute('title', $config->getName($url));
            $outline->setAttribute('xmlUrl', $url);
            $tags = $config->getTags($url);
            if ($tags) {
                $outline->setAttribute('category', implode(',', array_map(fn ($t) => substr($t, 1), $tags)));
                $outline->setAttributeNS(self::NS, 'rssplus:tags', json_encode($tags, JSON_UNESCAPED_UNICODE));
            }
            if ($config->getHidden($url)) {
                $outline->setAttributeNS(self::NS, 'rssplus:hidden', 'true');
            }
            if ($color = $config->getColor($url)) {
                $outline->setAttributeNS(self::NS, 'rssplus:color', $color);
            }
        }
        return $doc->saveXML();
    }
}
