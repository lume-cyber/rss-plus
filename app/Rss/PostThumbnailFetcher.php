<?php

namespace App\Rss;

use App\Models\Post;
use App\Rss\Http\PublicHttpClient;
use Illuminate\Support\Facades\Storage;

class PostThumbnailFetcher
{
    private const int MAX_BYTES = 1_000_000;

    public function __construct(private PublicHttpClient $client)
    {
    }

    public function fetchAndStoreForPost(Post $post): bool
    {
        try {
            $imageUrl = $this->getThumbLinkFromUrl($post->url);
            if ($imageUrl === '') {
                return false;
            }

            $imageInfo = $this->downloadImageFromUrl($imageUrl);
        } catch (FeedFetchException) {
            // Optional metadata must never change the feed's refresh outcome.
            return false;
        }
        if (!$imageInfo) {
            return false;
        }

        $path = "thumbs/{$post->feed_id}/{$post->id}.{$imageInfo['extension']}";
        $complete = Storage::disk('public')->put($path, $imageInfo['data']);
        if (!$complete) {
            return false;
        }

        $post->thumbnail = $path;
        $post->save();

        return true;
    }

    /** @return null|array{extension: string, data: string} */
    private function downloadImageFromUrl(string $url): ?array
    {
        $response = $this->client->get($url, self::MAX_BYTES);
        if (!$response->successful()) {
            return null;
        }

        $data = $response->body();
        $info = @getimagesizefromstring($data);
        if (!$info || !$info[0] || !$info[1] || $info[0] > 8192 || $info[1] > 8192
            || $info[0] * $info[1] > 16_000_000) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($data);
        if ($mime !== $info['mime']) {
            return null;
        }

        $extension = match ($mime) {
            'image/png' => str_ends_with($data, "\0\0\0\0IEND\xaeB\x60\x82") ? 'png' : null,
            'image/jpeg' => str_ends_with($data, "\xff\xd9") ? 'jpg' : null,
            'image/gif' => str_ends_with($data, ';') ? 'gif' : null,
            'image/webp' => unpack('V', substr($data, 4, 4))[1] === strlen($data) - 8 ? 'webp' : null,
            default => null,
        };

        return $extension ? ['data' => $data, 'extension' => $extension] : null;
    }

    protected function getThumbLinkFromUrl(string $url): string
    {
        $pageResponse = $this->client->get($url, self::MAX_BYTES);
        if (!$pageResponse->successful()) {
            return '';
        }

        $postHead = $pageResponse->body();
        $metaMatches = [];
        $metaPattern = '/<meta [^<>]*property=["\']og:image["\'][^<>]*>/i';
        if (!preg_match($metaPattern, $postHead, $metaMatches)) {
            return '';
        }

        $linkMatches = [];
        $linkPattern = '/content=["\'](.*?)["\']/';
        if (!preg_match($linkPattern, $metaMatches[0], $linkMatches)) {
            return '';
        }

        $link = html_entity_decode($linkMatches[1]);

        if (!str_starts_with($link, 'https://') && !str_starts_with($link, 'http://')) {
            return '';
        }

        return $link;
    }
}
