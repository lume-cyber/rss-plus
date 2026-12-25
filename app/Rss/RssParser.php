<?php

namespace App\Rss;

use App\Models\Post;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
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
        // Reject declarations before libxml sees them, including NUL-padded encodings.
        if (str_contains($rssData, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $rssData)
            || str_starts_with($rssData, "\x4c\x6f\xa7\x94")
            || (preg_match('/<\?xml\s+[^?]*\bencoding\s*=\s*["\']([^"\']+)/i', $rssData, $encoding)
                && !in_array(strtolower($encoding[1]), ['utf-8', 'utf8', 'us-ascii', 'iso-8859-1', 'windows-1252'], true))) {
            throw new UnexpectedValueException('Unsafe XML declaration or encoding.');
        }
        $rssData = trim($rssData);

        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $rssXml = simplexml_load_string(
                $rssData,
                SimpleXMLElement::class,
                LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0)
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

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

            if (!$this->isValidPostData($postData)) {
                continue;
            }

            $posts[] = (new Post())->forceFill($postData);
        }

        return $posts;
    }

    protected function getPostDataForRssItem(SimpleXMLElement $rssItem): array
    {
        $publishedDate = $this->getPublishedDateFromItem($rssItem);

        $item = [
            'title' => mb_substr(strval($rssItem->title ?? ''), 0, 250),
            'description' => $this->formatDescription(strval($rssItem->description) ?: ''),
            'url' => strval($rssItem->link ?? ''),
            'guid' => strval($rssItem->guid ?? ''),
            'published_at' =>  $publishedDate ? $publishedDate->getTimestamp() : 0,
        ];

        if (empty($item['guid'])) {
            $item['guid'] = $item['url'];
        }

        return $item;
    }

    protected function getPublishedDateFromItem(SimpleXMLElement $item): ?DateTimeImmutable
    {
        // Try to parse from standard RSS format
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::RSS, $item->pubDate ?? '');
        if ($date) {
            return $date;
        }

        // Try to parse via the old RSS 1.0 Dublin Core format
        $dcDate = strval($item->children('dc', true)->date ?? '');
        if ($dcDate) {
            if (!str_contains($dcDate, 'T')) {
                $dcDate .= 'T00:00:00Z';
            }
            return DateTimeImmutable::createFromFormat(DateTime::ATOM, $dcDate) ?: null;
        }

        // Otherwise, if it still looks like some kind of date, try to parse whatever we have
        $pubDate = strval($item->pubDate ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $pubDate)) {
            try {
                return new DateTimeImmutable($item->pubDate ?? '', new DateTimeZone('UTC'));
            } catch (Exception $exception) {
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
        try {
            $date = new DateTime(strval($item->published ?? $item->updated ?? ''));
        } catch (Exception) {
            $date = null;
        }

        return [
            'title' => html_entity_decode(mb_substr(strval($item->title ?? ''), 0, 250)),
            'description' => $this->formatDescription(strval($item->summary) ?: strval($item->content) ?: ''),
            'url' => $item->link ? strval($item->link->attributes()['href']) : '',
            'guid' => strval($item->id ?? ''),
            'published_at' => $date ? $date->getTimestamp() : 0,
        ];
    }

    /**
     * @param array{title: string, description: string, url: string, published_at: int} $item
     */
    protected function isValidPostData(array $item): bool
    {
        if (empty($item['title']) || empty($item['url']) || empty($item['guid'])) {
            return false;
        }

        if (!str_starts_with($item['url'], 'https://') && !str_starts_with($item['url'], 'http://')) {
            return false;
        }

        if ($item['published_at'] <= 1000) {
            return false;
        }

        return true;
    }
}
