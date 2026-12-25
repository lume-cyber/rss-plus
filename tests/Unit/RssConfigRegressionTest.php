<?php

namespace Tests\Unit;

use App\Config\RssConfig;
use PHPUnit\Framework\TestCase;

final class RssConfigRegressionTest extends TestCase
{
    public function test_tags_are_always_indexed_arrays(): void
    {
        $config = new RssConfig();

        $config->parseFromString(
            'https://example.com/rss Example Name #news #tech'
        );

        $tags = $config->getTags('https://example.com/rss');

        $this->assertSame(['#news', '#tech'], $tags);
        $this->assertSame('["#news","#tech"]', json_encode($tags));
    }

    public function test_multi_word_names_survive_round_trip(): void
    {
        $url = 'https://example.com/rss';
        $config = new RssConfig();

        $config->addFeed(
            $url,
            'Example News Feed',
            ['#news', '#tech'],
            '#2563eb',
            true
        );

        $restored = new RssConfig();
        $restored->parseFromString($config->toString());

        $this->assertSame('Example News Feed', $restored->getName($url));
        $this->assertSame(['#news', '#tech'], $restored->getTags($url));
        $this->assertSame('#2563eb', $restored->getColor($url));
        $this->assertTrue($restored->getHidden($url));
    }
}
