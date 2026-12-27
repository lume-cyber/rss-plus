<?php

namespace App\Rss;

use App\Models\Feed;
use App\Models\Post;

final class FeedPostStore
{
    private const BATCH = 250;

    /**
     * Run inside the refresh transaction after acquiring the SQLite write lock.
     *
     * @param Post[] $items
     * @return \Generator<int, Post> Only newly inserted posts need thumbnails.
     */
    public function store(Feed $feed, array $items): \Generator
    {
        $content = new ReadingContentStore();
        $pending = [];
        foreach ($items as $item) {
            if ($item->published_at === null && isset($pending[$item->guid])) {
                $item->published_at = $pending[$item->guid]->published_at;
            }
            $pending[$item->guid] = $item;
        }

        // Apply known GUID edits first, independent of the publisher's item order.
        foreach (array_chunk(array_keys($pending), self::BATCH) as $guids) {
            /** @var Post $existing */
            foreach ($feed->posts()->whereIn('guid', $guids)->get() as $existing) {
                $item = $pending[$existing->guid];
                unset($pending[$existing->guid]);
                $content->add($existing->id, $item->readingContent);
                $existing->fill($item->only(['title', 'url']));
                if ($item->published_at !== null) {
                    $existing->published_at = $item->published_at;
                    $existing->published_at_is_estimated = false;
                }
                if ($item->description !== null && $item->description !== '') {
                    $existing->description = $item->description;
                }
                if ($existing->isDirty()) {
                    $existing->save();
                }
            }
        }

        $firstSeen = now()->getTimestamp();
        foreach (array_chunk($pending, self::BATCH) as $batch) {
            // Hold at most one batch of keys, even for feeds with many identical dates.
            $byKey = [];
            $times = [];
            foreach ($batch as $index => $item) {
                if ($item->published_at === null) {
                    continue;
                }
                $key = ArticleIdentity::key($item->url, $item->title, $item->published_at);
                if ($key === null) {
                    continue;
                }
                if (isset($byKey[$key])) {
                    unset($batch[$index]);
                    continue;
                }
                $byKey[$key] = $index;
                $times[$item->published_at] = true;
            }

            $candidates = $feed->posts()->getQuery()->toBase()->whereIn('published_at', array_keys($times))
                ->where('published_at_is_estimated', false)
                ->select(['url', 'title', 'published_at'])->cursor();
            foreach ($candidates as $candidate) {
                $key = ArticleIdentity::key($candidate->url, $candidate->title, $candidate->published_at);
                if ($key !== null && isset($byKey[$key])) {
                    unset($batch[$byKey[$key]]);
                }
            }

            foreach ($batch as $item) {
                $post = $feed->posts()->make($item->getAttributes());
                $post->first_seen_at = $firstSeen;
                $post->published_at_is_estimated = $item->published_at === null;
                $post->published_at = $item->published_at ?? $firstSeen;
                $post->save();
                $content->add($post->id, $item->readingContent);
                yield $post;
            }
        }
        $content->flush();
    }
}
