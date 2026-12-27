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
            'internal subset' => ['<!DOCTYPE rss [<!ELEMENT rss ANY>]><rss><channel/></rss>'],
            'comment before real DTD' => ['<!-- <!DOCTYPE html> --><!DOCTYPE rss><rss><channel/></rss>'],
            'nested entities' => ['<!DOCTYPE rss [<!ENTITY a "foo"><!ENTITY b "&a;&a;">]><rss><channel>&b;</channel></rss>'],
            'external parameter entity' => ['<!DOCTYPE rss [<!ENTITY % x SYSTEM "file:///nonexistent">%x;]><rss><channel/></rss>'],
            'network entity' => ['<!DOCTYPE rss [<!ENTITY x SYSTEM "https://example.invalid/data">]><rss><channel>&x;</channel></rss>'],
            'undefined entity' => ['<rss><channel>&unknown;</channel></rss>'],
            'unclosed CDATA' => ['<rss><channel><![CDATA[<!DOCTYPE html></channel></rss>'],
            'unclosed comment' => ['<rss><channel><!-- <!DOCTYPE html></channel></rss>'],
            'internal entity' => ['<!DOCTYPE rss [<!ENTITY a "test">]><rss><channel>&a;</channel></rss>'],
            'external entity' => ['<!DOCTYPE rss [<!ENTITY a SYSTEM "file:///nonexistent">]><rss><channel>&a;</channel></rss>'],
            'external DTD' => ['<!DOCTYPE rss SYSTEM "https://example.invalid/feed.dtd"><rss><channel/></rss>'],
            'unsupported encoding' => ['<?xml version="1.0" encoding="UTF-7"?><rss><channel/></rss>'],
            'unsupported legacy encoding' => ['<?xml version="1.0" encoding="KOI8-R"?><rss><channel/></rss>'],
            'repeated BOM' => ["\xef\xbb\xbf\xef\xbb\xbf<rss><channel/></rss>"],
            'empty BOM' => ["\xef\xbb\xbf"],
            'unsupported encoding with BOM' => ["\xef\xbb\xbf" . '<?xml version="1.0" encoding="KOI8-R"?><rss><channel/></rss>'],
            'unsupported wide encoding without a DTD' => [mb_convert_encoding('<rss><channel/></rss>', 'UTF-16BE', 'UTF-8')],
            'wide XML' => [mb_convert_encoding('<!DOCTYPE rss><rss><channel/></rss>', 'UTF-16LE', 'UTF-8')],
            'empty response' => [''],
            'malformed XML' => ['<rss><channel>'],
            'HTML website' => ['<html><body>Website</body></html>'],
            'unrelated XML' => ['<document>Data</document>'],
            'missing RSS channel' => ['<rss version="2.0"/>'],
        ];
    }

    public function test_html_doctype_in_cdata_preserves_the_article(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0"><channel><item>
                <title>Space &amp; science</title>
                <link>https://example.com/space</link>
                <pubDate>Fri, 24 Jun 2022 11:00:00 +0000</pubDate>
                <description><![CDATA[<!DOCTYPE html><p>Launch news</p>]]></description>
            </item></channel></rss>
            XML;

        $posts = (new RssParser())->parseRssDataToPosts($xml);
        $this->assertCount(1, $posts);
        $this->assertSame('Space & science', $posts[0]->title);
        $this->assertSame('Launch news', $posts[0]->description);
    }

    public function test_external_loader_is_never_used_and_parser_state_is_restored(): void
    {
        $previous = libxml_get_external_entity_loader();
        $mode = libxml_use_internal_errors(false);
        $calls = 0;
        $sentinel = static function () use (&$calls) {
            $calls++;
            return null;
        };
        libxml_set_external_entity_loader($sentinel);

        try {
            foreach (['external entity', 'external DTD', 'external parameter entity', 'network entity', 'malformed XML'] as $case) {
                $this->assertSame([], (new RssParser())->rssDataToPosts(self::invalidFeeds()[$case][0]));
                $this->assertSame($sentinel, libxml_get_external_entity_loader());
                $this->assertFalse(libxml_use_internal_errors());
            }
            $this->assertSame(0, $calls);
        } finally {
            libxml_set_external_entity_loader($previous);
            libxml_use_internal_errors($mode);
        }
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
            'UTF-8 with BOM' => ["\xef\xbb\xbf" . '<?xml version="1.0" encoding="UTF-8"?><rss><channel/></rss>'],
            'comment in prolog' => ['<!-- <!DOCTYPE html> --><rss><channel/></rss>'],
            'Atom comment' => ['<feed xmlns="http://www.w3.org/2005/Atom"><!-- <!DOCTYPE html> --></feed>'],
            'Atom CDATA' => ['<feed xmlns="http://www.w3.org/2005/Atom"><title><![CDATA[<!DOCTYPE html>]]></title></feed>'],
            'declaration text in content' => ['<rss><channel><![CDATA[<?xml version="1.0" encoding="UTF-7"?><!ENTITY a "b">]]></channel></rss>'],
            'allowed legacy encoding' => ['<?xml version="1.0" encoding="ISO-8859-1"?><rss><channel/></rss>'],
            'Atom' => ['<feed xmlns="http://www.w3.org/2005/Atom"/>'],
        ];
    }
}
