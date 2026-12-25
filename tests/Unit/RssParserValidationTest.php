<?php

namespace Tests\Unit;

use App\Rss\RssParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class RssParserValidationTest extends TestCase
{
    #[DataProvider('invalidFeeds')]
    public function test_invalid_feeds_are_rejected(string $xml): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new RssParser())->parseRssDataToPosts($xml);
    }

    public static function invalidFeeds(): array
    {
        return [
            'doctype' => ['<!DOCTYPE rss><rss><channel/></rss>'],
            'internal entity' => ['<!DOCTYPE rss [<!ENTITY a "test">]><rss><channel>&a;</channel></rss>'],
            'external entity' => ['<!DOCTYPE rss [<!ENTITY a SYSTEM "file:///nonexistent">]><rss><channel>&a;</channel></rss>'],
            'external DTD' => ['<!DOCTYPE rss SYSTEM "https://example.invalid/feed.dtd"><rss><channel/></rss>'],
            'unsupported encoding' => ['<?xml version="1.0" encoding="UTF-7"?><rss><channel/></rss>'],
            'wide XML' => [mb_convert_encoding('<!DOCTYPE rss><rss><channel/></rss>', 'UTF-16LE', 'UTF-8')],
            'empty response' => [''],
            'malformed XML' => ['<rss><channel>'],
            'HTML website' => ['<html><body>Website</body></html>'],
            'unrelated XML' => ['<document>Data</document>'],
            'missing RSS channel' => ['<rss version="2.0"/>'],
        ];
    }

    #[DataProvider('emptyFeeds')]
    public function test_valid_empty_feeds_are_accepted(string $xml): void
    {
        $this->assertSame(
            [],
            (new RssParser())->parseRssDataToPosts($xml)
        );
    }

    public static function emptyFeeds(): array
    {
        return [
            'RSS' => ['<rss version="2.0"><channel/></rss>'],
            'Atom' => ['<feed xmlns="http://www.w3.org/2005/Atom"/>'],
        ];
    }
}
