<?php

namespace App\Console\Commands;

use App\Models\Feed;
use App\Rss\FeedFetchException;
use App\Rss\FeedPostFetcher;
use Illuminate\Console\Command;

class TestFeedCommand extends Command
{
    protected $signature = 'rss:test-feed {url}';

    protected $description = 'Validate a feed and preview its articles';

    public function handle(FeedPostFetcher $postFetcher): int
    {
        $url = $this->argument('url');

        try {
            $posts = $postFetcher->fetchForFeed(
                (new Feed())->forceFill(['url' => $url])
            );
        } catch (FeedFetchException $e) {
            $this->error(
                '[' . $e->reason . '] ' . $e->getMessage()
            );

            return Command::FAILURE;
        }

        $count = count($posts);

        $this->info("Valid feed. Found {$count} usable articles.");

        foreach ($posts as $post) {
            $this->line("[{$post->url}] {$post->title}");
        }

        return Command::SUCCESS;
    }
}
