<?php

namespace App\Http\Controllers;

use App\Config\FeedConfigStore;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final class ThumbnailController
{
    public function __invoke(FeedConfigStore $store, string $feed, string $file): Response
    {
        $path = "thumbs/$feed/$file";
        $url = Post::query()->join('feeds', 'feeds.id', '=', 'posts.feed_id')
            ->where('posts.id', (int) $file)->where('feed_id', $feed)
            ->where('thumbnail', $path)->value('feeds.url');
        abort_unless($url && in_array($url, $store->read()->getFeedUrls(), true), 404);

        $disk = Storage::disk('public');
        if (!$disk instanceof \Illuminate\Filesystem\FilesystemAdapter || !$disk->exists($path)) {
            abort(404);
        }
        $type = $disk->mimeType($path);
        abort_unless(in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true), 404);
        return $disk->response($path, null, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
