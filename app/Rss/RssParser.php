<?php

namespace App\Rss;

use App\Models\Post;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use SimpleXMLElement;
use UnexpectedValueException;

class RssParser
{
    /**
     * @return Post[]
     */
    public function rssDataToPosts(string $rssData): array
    {
        try {
            return $this->parseRssDataToPosts($rssData);
        } catch (Exception $exception) {
            return [];
        }
    }

    /**
     * @return Post[]
     * @throws Exception
     */
    public function parseRssDataToPosts(string $rssData): array
    {
        $rssXml = simplexml_import_dom(SecureXml::parse($rssData));
        if ($rssXml === false) {
            throw new UnexpectedValueException('Invalid feed XML.');
        }
        $root = $rssXml->getName();
        $isAtom = $root === 'feed';

        if ($root === 'rss' && isset($rssXml->channel)) {
            $entries = $rssXml->channel->item;
        } elseif ($root === 'RDF' && isset($rssXml->channel)) {
            $entries = $rssXml->item;
        } elseif ($isAtom) {
            $entries = $rssXml->entry;
        } else {
            throw new UnexpectedValueException('Unsupported feed format.');
        }

        $items = iterator_to_array($entries, false);

        $posts = [];

        foreach ($items as $item) {
            $postData = $isAtom ? $this->getPostDataForAtomItem($item) : $this->getPostDataForRssItem($item);

            // A missing publisher identifier must not change on each refresh or title edit.
            if (trim($postData['guid']) === '') {
                $postData['guid'] = $postData['url'];
            }

            if (!$this->isValidPostData($postData)) {
                continue;
            }

            $post = (new Post())->forceFill($postData);
            $body = ReadingContent::extract($item, $isAtom);
            if ($body && ($body->text !== $post->description || $body->truncated)) {
                $post->readingContent = $body;
            }
            $posts[] = $post;
        }

        return $posts;
    }

    protected function getPostDataForRssItem(SimpleXMLElement $rssItem): array
    {
        return [
            'title' => mb_substr(strval($rssItem->title ?? ''), 0, 250),
            'description' => $this->formatDescription(strval($rssItem->description) ?: ''),
            'url' => strval($rssItem->link ?? ''),
            'guid' => strval($rssItem->guid ?? ''),
            'published_at' => $this->publisherTime(
                (string) $rssItem->pubDate,
                (string) ($rssItem->children('dc', true)->date ?? ''),
            ),
        ];
    }

    private function publisherTime(string ...$values): ?int
    {
        foreach ($values as $value) {
            $value = trim($value);
            if ($value === '') {
                continue;
            }

            // A weekday alone, relative expression or incomplete date can depend on "now".
            $value = preg_replace('/^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),?\s+/i', '', $value);
            $parts = date_parse($value);
            if ($parts['error_count'] || $parts['warning_count'] || isset($parts['relative'])
                || !$parts['year'] || !$parts['month'] || !$parts['day']) {
                continue;
            }

            try {
                $timestamp = (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp();
                if ($timestamp > 1000) {
                    return $timestamp;
                }
            } catch (Exception) {
                // Try the next publisher field before falling back to first seen.
            }
        }

        return null;
    }

    protected function formatDescription(string $description): string
    {
        $decoded = trim(html_entity_decode(strip_tags($description)));
        $decoded = preg_replace('/\s+/', ' ', $decoded);

        if (strlen($decoded) > 200) {
            return mb_substr($decoded, 0, 200) . '...';
        }

        return $decoded;
    }

    protected function getPostDataForAtomItem(SimpleXMLElement $item): array
    {
        return [
            'title' => html_entity_decode(mb_substr(strval($item->title ?? ''), 0, 250)),
            'description' => $this->formatDescription(strval($item->summary) ?: strval($item->content) ?: ''),
            'url' => $item->link ? strval($item->link->attributes()['href']) : '',
            'guid' => strval($item->id ?? ''),
            'published_at' => $this->publisherTime((string) $item->published, (string) $item->updated),
        ];
    }

    /**
     * @param array{title: string, description: string, url: string, published_at: ?int, guid: string} $item
     */
    protected function isValidPostData(array $item): bool
    {
        if (trim($item['title']) === '' || $item['url'] === '') {
            return false;
        }

        if (!str_starts_with($item['url'], 'https://') && !str_starts_with($item['url'], 'http://')) {
            return false;
        }

        return true;
    }
}
