<?php

use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use App\Rss\FeedPostFetcher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $database, $number] = $argv;
config([
    'database.connections.sqlite.database' => $database,
    'app.load_post_thumbnails' => false,
]);
Http::preventStrayRequests();
$feed = Feed::where('url', 'https://example.com/concurrent')->sole();

// Both workers finish fetching before either is allowed to store its own GUID.
$fetcher = new class ($database, $number) extends FeedPostFetcher {
    public function __construct(private string $path, private int $number)
    {
    }

    public function fetchForFeed(Feed $feed): array
    {
        touch($this->path . '.' . $this->number);
        $until = microtime(true) + 10;
        while (!is_file($this->path . '.' . (1 - $this->number))) {
            if (microtime(true) > $until) {
                throw new RuntimeException('Second refresh worker never arrived.');
            }
            usleep(10000);
        }

        return [new Post([
            'guid' => 'worker-' . $this->number,
            'url' => 'https://example.com/post?utm_medium=' . $this->number,
            'title' => 'Shared article',
            'published_at' => 1700000000,
            'description' => 'Test article',
        ])];
    }
};

// Exercise the transaction even if both queue locks were bypassed.
(new RefreshFeedJob($feed))->handle($fetcher);
