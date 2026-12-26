<?php

namespace Tests\Unit;

use App\Rss\ArticleIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleIdentityTest extends TestCase
{
    public function test_comparison_ignores_only_recognized_tracking_and_cosmetic_differences(): void
    {
        $key = ArticleIdentity::key('https://example.com/?id=9', 'Launch today', 1700000000);
        $this->assertNotNull($key);
        $this->assertSame($key, ArticleIdentity::key(
            'https://EXAMPLE.com:443?utm_source=x&id=9&fbclid=a&gclid=b&utm_campaign=z',
            " LAUNCH\t today ", '1700000000'
        ));
        $this->assertSame(
            ArticleIdentity::key('https://www.bbc.co.uk/news', 'News', 1700000000),
            ArticleIdentity::key('https://www.bbc.co.uk/news?at_medium=x&at_campaign=y', 'News', 1700000000)
        );
    }

    public static function differentLinks(): iterable
    {
        foreach ([
            '?id=10', '?id=9&ref=1', '?id=9&source=rss', '?id=9&utm_custom=a',
            '?id=9&id=9', '?id=9&at_medium=a', '?id=9&lang=', '?id=9#section',
            '?id=9&token=abc', '?id=9%26utm_medium=x', '?id=%39',
        ] as $suffix) {
            yield [$suffix];
        }
    }

    #[DataProvider('differentLinks')]
    public function test_meaningful_url_parts_are_preserved(string $suffix): void
    {
        $this->assertNotSame(
            ArticleIdentity::key('https://example.com/post?id=9', 'Title', 1700000000),
            ArticleIdentity::key('https://example.com/post' . $suffix, 'Title', 1700000000)
        );
    }

    public function test_incomplete_identity_is_not_a_match(): void
    {
        $this->assertNull(ArticleIdentity::key('', 'Title', 1700000000));
        $this->assertNull(ArticleIdentity::key('https://example.com', '  ', 1700000000));
        $this->assertNull(ArticleIdentity::key('https://example.com', 'Title', 0));
    }
}
