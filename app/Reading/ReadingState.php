<?php

namespace App\Reading;

use App\Config\FeedConfigStore;
use Illuminate\Support\Facades\DB;

final class ReadingState
{
    public function __construct(private FeedConfigStore $store)
    {
    }

    public function change(int $owner, int $id, bool $saved, array $flags): array
    {
        $config = $this->store->read();

        return DB::transaction(function () use ($owner, $id, $saved, $flags, $config) {
            // Reserve the SQLite writer before taking a read snapshot. A
            // zero-row UPDATE acquires the lock without dirtying a page or
            // changing the revision on retries. This also works in savepoints.
            DB::statement('UPDATE readers SET library_version = library_version WHERE 0');
            $saves = DB::table('reader_saves')->where('reader_id', $owner);
            $save = $saves->where($saved ? 'id' : 'post_id', $id)->first();
            abort_if($saved && !$save, 404);
            $postId = $saved ? $save->post_id : $id;
            $post = $postId ? DB::table('posts')->join('feeds', 'feeds.id', '=', 'posts.feed_id')
                ->where('posts.id', $postId)->first(['posts.*', 'feeds.url as feed_url']) : null;
            $live = $post && in_array($post->feed_url, $config->getFeedUrls(), true);
            abort_if(!$live && (!$saved || isset($flags['read'])), 404);

            $now = now()->timestamp;
            $changed = false;
            $reads = DB::table('reader_reads')->where('reader_id', $owner)->where('post_id', $postId);
            if (isset($flags['read'])) {
                $changed = $flags['read']
                    ? DB::table('reader_reads')->insertOrIgnore(['reader_id' => $owner, 'post_id' => $postId, 'read_at' => $now])
                    : $reads->delete();
            }
            $times = ['bookmarked_at' => $save?->bookmarked_at, 'later_at' => $save?->later_at];
            $updates = [];
            foreach (['bookmarked' => 'bookmarked_at', 'later' => 'later_at'] as $flag => $column) {
                if (isset($flags[$flag]) && $flags[$flag] !== ($times[$column] !== null)) {
                    $updates[$column] = $times[$column] = $flags[$flag] ? $now : null;
                }
            }
            $saveId = $save?->id;
            if ($updates) {
                if (!$save) {
                    $saveId = DB::table('reader_saves')->insertGetId($times + [
                        'reader_id' => $owner, 'post_id' => $postId, 'source_feed_id' => $post->feed_id,
                        'source_name' => mb_strcut($config->getName($post->feed_url), 0, 256),
                        'title' => mb_strcut($post->title, 0, 1024),
                        'excerpt' => mb_strcut($post->description, 0, 4096),
                        'url' => $this->safeLink($post->url),
                        'published_at' => $post->published_at,
                        'published_at_is_estimated' => $post->published_at_is_estimated,
                    ]);
                } elseif (!array_filter($times)) {
                    $saves->delete();
                    $saveId = null;
                } else {
                    $saves->update($updates);
                }
            }
            if ($changed || $updates) {
                DB::table('readers')->where('id', $owner)->increment('library_version');
            }

            return [
                'read' => $live && $reads->exists(),
                'bookmarked' => $times['bookmarked_at'] !== null,
                'later' => $times['later_at'] !== null,
                'saveId' => $saveId,
            ];
        }, 5);
    }

    private function safeLink(string $url): ?string
    {
        if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null || str_contains($url, '\\')) {
            return null;
        }
        return $url;
    }
}
