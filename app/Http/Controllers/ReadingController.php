<?php

namespace App\Http\Controllers;

use App\Config\ConfiguredFeedList;
use App\Config\ConfiguredFeedProvider;
use App\Reading\LibrarySelection;
use App\Reading\ReaderNavigation;
use App\Reading\ReadingState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReadingController
{
    public function article(Request $request, ConfiguredFeedProvider $provider, string $kind, string $id): JsonResponse
    {
        $save = null;
        if ($kind === 'saves') {
            $save = DB::table('reader_saves')->where('reader_id', $request->user('reader')->getKey())
                ->where('id', $id)->first(['post_id', 'excerpt']);
            abort_unless($save, 404);
        }
        $post = DB::table('posts as p')->leftJoin('post_content as c', 'c.post_id', '=', 'p.id')
            ->where('p.id', $save ? $save->post_id : $id)
            ->first(['p.feed_id', 'p.description', 'c.body_text', 'c.source_kind', 'c.truncated']);
        if (!$post || !$provider->getById($post->feed_id)) {
            abort_unless($save, 404);
            return response()->json(['text' => $save->excerpt, 'source' => 'snapshot', 'truncated' => false]);
        }

        return response()->json([
            'text' => $post->body_text ?? $save->excerpt ?? $post->description,
            'source' => $post->source_kind ?? ($save ? 'snapshot' : 'excerpt'),
            'truncated' => (bool) $post->truncated,
        ]);
    }

    public function version(Request $request): JsonResponse
    {
        return response()->json([
            'version' => $request->user('reader')->library_version,
            'day' => ReaderNavigation::day($request->user('reader'))[0],
        ]);
    }

    public function change(Request $request, ReadingState $state, string $id): JsonResponse
    {
        $flags = $request->only(['read', 'bookmarked', 'later']);
        abort_if(!$flags || array_diff(array_keys($request->except('_token')), array_keys($flags)), 422);
        foreach ($flags as $value) {
            abort_unless(is_bool($value), 422);
        }
        return response()->json($state->change($request->user('reader')->getKey(), (int) $id,
            $request->routeIs('reader.saved'), $flags));
    }

    public function bulk(Request $request, ConfiguredFeedProvider $provider): JsonResponse
    {
        $data = $request->validate(['selection' => 'required|string|max:16384', 'confirmed' => 'required|accepted']);
        $selection = LibrarySelection::decode($data['selection']);
        $feeds = isset($selection['filters']['folder'])
            ? (new ReaderNavigation($request->user('reader'), $provider->getAll()))->folder($selection['filters']['folder'])
            : self::feeds($provider, $selection['filters'], $selection['view']);
        $library = new LibrarySelection($request->user('reader'), $feeds,
            $selection['filters'], $selection['view'], $selection['search']);
        return response()->json(['marked' => $library->markRead($selection)]);
    }

    private static function feeds(ConfiguredFeedProvider $provider, array $filters, string $view): ConfiguredFeedList
    {
        if (isset($filters['feed'])) {
            $feed = $provider->getById((int) $filters['feed']);
            abort_unless($feed, 409);
            return new ConfiguredFeedList([$feed]);
        }
        if (isset($filters['tag'])) {
            return $provider->getForTag('#'.$filters['tag']);
        }
        $all = $provider->getAll();
        return in_array($view, ['bookmarks', 'later'], true) ? $all : $all->visible();
    }
}
