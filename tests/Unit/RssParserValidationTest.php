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
