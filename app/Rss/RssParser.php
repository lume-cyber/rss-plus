<?php

namespace App\Rss;

use App\Models\Post;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DOMDocument;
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
        $rssXml = $this->loadFeedXml($rssData);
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

    private function loadFeedXml(string $data): SimpleXMLElement
    {
        $data = trim($data, " \t\r\n");
        // Some libxml versions report the BOM's encoding instead of the declared one.
        if (str_starts_with($data, "\xef\xbb\xbf")) {
            $data = substr($data, 3);
        }
        if (str_contains($data, "\0") || str_starts_with($data, "\x4c\x6f\xa7\x94")
            || str_starts_with($data, "\xef\xbb\xbf")) {
            throw new UnexpectedValueException('Unsafe XML declaration or encoding.');
        }
        if ($data === '') {
            throw new UnexpectedValueException('Invalid feed XML.');
        }

        $document = new DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $document->validateOnParse = false;
        $options = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0);

        // NONET alone does not cover local files. Scope the deny-all loader to this parse.
        $previousLoader = libxml_get_external_entity_loader();
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            libxml_set_external_entity_loader(static fn () => null);
            if (!$document->loadXML($data, $options)) {
                throw new UnexpectedValueException('Invalid feed XML.');
            }

            $encoding = strtolower($document->encoding ?? 'utf-8');
            if ($document->doctype !== null
                || !in_array($encoding, ['utf-8', 'utf8', 'us-ascii', 'iso-8859-1', 'windows-1252'], true)) {
                throw new UnexpectedValueException('Unsafe XML declaration or encoding.');
            }

            // Share the checked tree with SimpleXML without serializing or parsing it again.
            $xml = simplexml_import_dom($document);
            if ($xml === false) {
                throw new UnexpectedValueException('Invalid feed XML.');
            }

            return $xml;
        } finally {
            libxml_set_external_entity_loader($previousLoader);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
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
            $timestamp = trim(strval($item->published ?? $item->updated ?? ''));
            $date = $timestamp === '' ? null : new DateTime($timestamp);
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
