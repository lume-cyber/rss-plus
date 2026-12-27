<?php

namespace App\Http\Controllers;

use App\Config\ConfiguredFeedList;
use App\Config\ConfiguredFeedProvider;
use App\Models\Reader;
use App\Rss\PostProvider;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class PostViewController
{
    public function __construct(
        protected PostProvider $postProvider,
        protected ConfiguredFeedProvider $feedProvider,
    ) {
    }

    public function home(Request $request)
    {
        $displayFeeds = $this->feedProvider->getAll();
        $displayFeeds->reloadOutdatedFeeds();

        $postFeeds = $displayFeeds->visible();

        return $this->renderPostsView($request, $displayFeeds, $postFeeds);
    }

    public function tag(Request $request, string $tag)
    {
        $feeds = $this->feedProvider->getForTag('#' . $tag);
        $feeds->reloadOutdatedFeeds();

        return $this->renderPostsView($request, $feeds, $feeds, ['tag' => $tag]);
    }

    public function feed(Request $request, string $feed)
    {
        if ($request->routeIs('reader.feed')) {
            $configured = $this->feedProvider->getById((int) $feed);
            abort_unless($configured, 404);
            $feeds = new ConfiguredFeedList([$configured]);
        } else {
            $feed = urldecode($feed);
            $feeds = $this->feedProvider->getAsList($feed);
        }
        $feeds->reloadOutdatedFeeds();

        return $this->renderPostsView($request, $feeds, $feeds, ['feed' => $feed]);
    }

    protected function renderPostsView(Request $request, ConfiguredFeedList $displayFeeds, ConfiguredFeedList $postFeeds, array $additionalData = [])
    {
        $page = min(1000000000, max(1, $request->integer('page', 1)));
        $query = $request->query('query', '');
        $query = is_string($query) ? $query : '';
        $token = $request->query('cursor', '');
        $result = $this->postProvider->paginate(
            $postFeeds,
            $additionalData,
            $query,
            $page,
            is_string($token) ? $token : '',
        );

        $coreData = [
            "manageFeedsEnabled" => (bool) config("rssplus.admin.enabled"),
            'feeds' => $displayFeeds,
            ...$result,
            'page' => $page,
            'search' => $query,
            'tag' => '',
            'feed' => '',
        ];

        $workspace = $request->routeIs('reader.*');
        if ($workspace) {
            $coreData['reader'] = [
                'username' => $request->user('reader')->username,
                'csrf' => $request->session()->token(),
                'feedIds' => array_values($displayFeeds->getFeedIds()),
                'public' => config('rssplus.reader.public'),
            ];
        } elseif (Reader::enabled()) {
            $coreData['loginEnabled'] = true;
        }

        return Inertia::render($workspace ? 'Reader' : 'Posts', array_merge($coreData, $additionalData));
    }
}
