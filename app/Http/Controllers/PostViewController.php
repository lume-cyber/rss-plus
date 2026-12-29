<?php

namespace App\Http\Controllers;

use App\Config\ConfiguredFeedList;
use App\Config\ConfiguredFeedProvider;
use App\Models\Reader;
use App\Rss\PostProvider;
use App\Reading\LibrarySelection;
use App\Reading\ReaderNavigation;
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

    public function folder(Request $request, string $folder)
    {
        $nav = new ReaderNavigation($request->user('reader'), $this->feedProvider->getAll());
        if (!$nav->includes($folder) && $request->header('X-Inertia')) {
            // Another device may have deleted this folder during a sync.
            return Inertia::location(route('reader.home'));
        }
        $feeds = $nav->folder($folder);
        $feeds->reloadOutdatedFeeds();
        return $this->renderPostsView($request, $feeds, $feeds, ['folder' => $folder], $nav);
    }

    protected function renderPostsView(Request $request, ConfiguredFeedList $displayFeeds, ConfiguredFeedList $postFeeds, array $additionalData = [], ?ReaderNavigation $nav = null)
    {
        $page = min(1000000000, max(1, $request->integer('page', 1)));
        $query = $request->query('query', '');
        $query = is_string($query) ? $query : '';
        $token = $request->query('cursor', '');
        $token = is_string($token) ? $token : '';
        $workspace = $request->routeIs('reader.*');
        if ($workspace) {
            $view = $request->query('view', 'all');
            abort_unless(in_array($view, LibrarySelection::VIEWS, true) && strlen($query) <= 2048, 422);
            $scope = in_array($view, ['bookmarks', 'later'], true) ? $displayFeeds : $postFeeds;
            $result = (new LibrarySelection($request->user('reader'), $scope, $additionalData, $view, $query))
                ->page($page, $token);
        } else {
            $result = $this->postProvider->paginate($postFeeds, $additionalData, $query, $page, $token);
        }

        $coreData = [
            "manageFeedsEnabled" => (bool) config("rssplus.admin.enabled"),
            'feeds' => $displayFeeds,
            ...$result,
            'page' => $page,
            'search' => $query,
            'tag' => '',
            'feed' => '',
        ];

        if ($workspace) {
            $nav ??= new ReaderNavigation($request->user('reader'), $this->feedProvider->getAll());
            $coreData['navigation'] = $nav->props($postFeeds, $additionalData, $query);
            // The workspace already listens for refresh revisions. Include
            // health here instead of polling one status URL per stale feed.
            $coreData['feeds'] = array_map(static fn ($item) => $item->jsonSerialize() + [
                'failed' => $item->feed->last_fetch_status === 'failed',
                'retry' => $item->feed->next_retry_at,
            ], $displayFeeds->jsonSerialize());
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
