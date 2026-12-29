<?php

namespace App\Config;

use App\Models\Feed;

class ConfiguredFeedProvider
{
    protected RssConfig $config;

    /** @var ConfiguredFeed[]  */
    protected array $feeds = [];

    public function loadFromConfig(): void
    {
        $this->config = new RssConfig();

        $configFilePath = config('app.config_file');
        if ($configFilePath && file_exists($configFilePath)) {
            $contents = file_get_contents($configFilePath);
            $this->config->parseFromString($contents);
            $this->feeds = $this->getConfiguredFeeds();
        }
    }

    public function loadFromString(string $config): void
    {
        $this->config = new RssConfig();
        $this->config->parseFromString($config);
        $this->feeds = $this->getConfiguredFeeds();
    }

    /**
     * @return ConfiguredFeed[]
     */
    protected function getConfiguredFeeds(): array
    {
        $configuredFeeds = [];
        $feedUrls = $this->config->getFeedUrls();
        $feeds = Feed::query()->whereIn('url', $feedUrls)->get()->keyBy('url');

        // Materialize new subscriptions in bounded batches, including the
        // first request after a bulk import. A concurrent creator may win.
        $missing = array_diff($feedUrls, $feeds->keys()->all());
        foreach (array_chunk($missing, 150) as $urls) {
            $now = now();
            Feed::query()->insertOrIgnore(array_map(fn ($url) => [
                'url' => $url, 'last_fetched_at' => 0, 'last_accessed_at' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ], $urls));
            foreach (Feed::query()->whereIn('url', $urls)->get() as $feed) {
                $feeds->put($feed->url, $feed);
            }
        }

        foreach ($feedUrls as $feedUrl) {
            $feed = $feeds->get($feedUrl);

            $configured = new ConfiguredFeed(
                $feed,
                $this->config->getName($feedUrl),
                $feedUrl,
                $this->config->getColor($feedUrl),
                $this->config->getTags($feedUrl),
                $this->config->getHidden($feedUrl),
            );

            $configuredFeeds[] = $configured;
        }

        return $configuredFeeds;
    }

    protected function updateLastAccessedForFeeds(array $feeds): void
    {
        $cutoff = time() - 60;
        $ids = [];
        foreach ($feeds as $configured) {
            // Older installs also contain Laravel-formatted datetime strings.
            $last = $configured->feed->last_accessed_at;
            if (!is_numeric($last) || $last <= $cutoff) {
                $ids[] = $configured->feed->id;
            }
        }

        if (empty($ids)) {
            return;
        }

        Feed::query()->whereIn('id', $ids)->update([
            'last_accessed_at' => time()
        ]);
    }

    public function getAll(): ConfiguredFeedList
    {
        $this->updateLastAccessedForFeeds($this->feeds);
        return new ConfiguredFeedList($this->feeds);
    }

    public function getVisible(): ConfiguredFeedList
    {
        $feeds = array_filter($this->feeds, function (ConfiguredFeed $feed) {
            return !$feed->hidden;
        });

        $this->updateLastAccessedForFeeds($feeds);
        return new ConfiguredFeedList($feeds);
    }

    public function get(string $feedUrl): ?ConfiguredFeed
    {
        foreach ($this->feeds as $feed) {
            if ($feed->url === $feedUrl) {
                $this->updateLastAccessedForFeeds([$feed]);
                return $feed;
            }
        }

        return null;
    }

    public function getById(int $id): ?ConfiguredFeed
    {
        foreach ($this->feeds as $feed) {
            if ($feed->feed->id === $id) {
                $this->updateLastAccessedForFeeds([$feed]);
                return $feed;
            }
        }

        return null;
    }

    public function getAsList(string $feedUrl): ConfiguredFeedList
    {
        $feed = $this->get($feedUrl);
        $feeds = $feed ? [$feed] : [];
        return new ConfiguredFeedList($feeds);
    }

    public function getForTag(string $tag): ConfiguredFeedList
    {
        $feeds = array_filter($this->feeds, function (ConfiguredFeed $feed) use ($tag) {
            return in_array($tag, $feed->tags);
        });

        $this->updateLastAccessedForFeeds($feeds);
        return new ConfiguredFeedList($feeds);
    }
}
