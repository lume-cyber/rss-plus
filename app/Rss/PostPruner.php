<?php

namespace App\Rss;

use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class PostPruner
{
    /**
     * Prune all posts older than the given number of days.
     * Returns the number of posts deleted.
     */
    public function prune(int $retentionDays): int
    {
        $day = 86400;
        $oldestAcceptable = time() - ($retentionDays * $day);
        $deleted = 0;

        Post::query()
            ->where('published_at', '<', $oldestAcceptable)
            ->select(['id', 'thumbnail'])
            ->chunkById(250, function (Collection $posts) use (&$deleted) {
                $this->deletePostsThumbnails($posts);
                $deleted += Post::query()->whereKey($posts->modelKeys())->delete();
            });

        if ($deleted) {
            \App\Models\Reader::query()->increment('library_version');
        }
        return $deleted;
    }

    /**
     * @param Collection<Post> $posts
     */
    protected function deletePostsThumbnails(Collection $posts): void
    {
        $storage = Storage::disk('public');

        foreach ($posts as $post) {
            if ($post->thumbnail && $storage->exists($post->thumbnail)) {
                $storage->delete($post->thumbnail);
            }
        }
    }
}
