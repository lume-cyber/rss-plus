<?php

namespace Tests\Feature;

use App\Config\FeedConfigEditor;
use App\Config\FeedConfigStore;
use InvalidArgumentException;
use Tests\TestCase;

final class FeedConfigEditorTest extends TestCase
{
    private string $path;
    private FeedConfigStore $store;
    private FeedConfigEditor $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'rssplus-');

        file_put_contents(
            $this->path,
            "# Existing subscriptions\nhttps://example.org/rss Original #news\n"
        );

        config(['app.config_file' => $this->path]);

        $this->store = new FeedConfigStore();
        $this->editor = new FeedConfigEditor($this->store);
    }

    protected function tearDown(): void
    {
        foreach ([$this->path, $this->path . '.lock'] as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_add_edit_and_remove_feed(): void
    {
        $url = 'https://example.com/feed';

        $this->editor->save($url, 'New Feed', ['#tech']);

        $this->assertSame('New Feed', $this->store->read()->getName($url));

        $this->editor->save(
            $url, 'Updated Feed', ['#science'], '#2563eb', true, $url
        );

        $config = $this->store->read();

        $this->assertSame('Updated Feed', $config->getName($url));
        $this->assertSame(['#science'], $config->getTags($url));
        $this->assertSame('#2563eb', $config->getColor($url));
        $this->assertTrue($config->getHidden($url));

        $this->editor->remove($url);

        $this->assertNotContains($url, $this->store->read()->getFeedUrls());
        $this->assertSame(
            "# Existing subscriptions\nhttps://example.org/rss Original #news\n",
            file_get_contents($this->path)
        );
    }

    public function test_duplicate_feed_is_rejected(): void
    {
        $before = file_get_contents($this->path);

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->editor->save('https://example.org/rss', 'Duplicate');
        } finally {
            $this->assertSame($before, file_get_contents($this->path));
        }
    }

    public function test_invalid_feed_url_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->editor->save('file:///etc/passwd', 'Invalid Feed');
    }
}
