<?php

namespace App\Http\Controllers;

use App\Config\FeedConfigEditor;
use App\Config\FeedConfigStore;
use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class FeedManagementController extends Controller
{
    public function __construct(
        private FeedConfigStore $store,
        private FeedConfigEditor $editor
    ) {
    }

    public function refresh(Request $request): JsonResponse
    {
        $url = $request->validate(['url' => 'required|string|max:2048'])['url'];
        abort_unless(in_array($url, $this->store->read()->getFeedUrls(), true), 404);

        $feed = Feed::forSubscription($url);
        $job = new RefreshFeedJob($feed);
        if ($state = $job->state()) {
            return response()->json(['state' => $state], 409);
        }

        $key = 'manual-refresh:' . $feed->id;
        if (!Cache::add($key, true, 30)) {
            return response()->json(['message' => 'Please wait 30 seconds before trying again.'], 429);
        }

        try {
            // Never use a synchronous default connection for an HTTP request.
            dispatch($job)->onConnection('database');
        } catch (\Throwable $error) {
            Cache::forget($key);
            throw $error;
        }

        return response()->json(['state' => $job->state()], 202);
    }

    public function index(Request $request): Response|JsonResponse
    {
        $config = $this->store->read();
        $urls = $config->getFeedUrls();

        // Read locks first so a completed job cannot leave the UI with stale health.
        $states = Feed::query()->whereIn('url', $urls)->get(['id', 'url'])
            ->mapWithKeys(fn (Feed $feed) => [$feed->url => (new RefreshFeedJob($feed))->state()]);

        $records = Feed::query()
            ->whereIn('url', $urls)
            ->get()
            ->keyBy('url');

        $feeds = array_map(function ($url) use ($config, $records, $states) {
            $record = $records->get($url);

            return [
                'url' => $url,
                'refresh_state' => $states->get($url),
                'name' => $config->getName($url),
                'tags' => $config->getTags($url),
                'color' => $config->getColor($url),
                'hidden' => $config->getHidden($url),
                'last_fetched_at' => (int) ($record?->last_fetched_at ?? 0),
                'last_fetch_status' => $record?->last_fetch_status,
                'last_fetch_error' => $record?->last_fetch_error,
                'consecutive_failures' => (int) ($record?->consecutive_failures ?? 0),
                'next_retry_at' => $record?->next_retry_at,
            ];
        }, $urls);

        if ($request->wantsJson()) {
            return response()->json(['feeds' => $feeds]);
        }

        return Inertia::render('ManageFeeds', [
            'feeds' => $feeds,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => 'required|string|max:2048',
            'name' => 'required|string|max:200',
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'required|string|max:80',
            'color' => 'nullable|string|max:7',
            'hidden' => 'nullable|boolean',
            'original_url' => 'nullable|string|max:2048',
        ]);

        try {
            $this->editor->save(
                $data['url'],
                $data['name'],
                $data['tags'] ?? [],
                $data['color'] ?? '',
                $data['hidden'] ?? false,
                $data['original_url'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'url' => $e->getMessage(),
            ]);
        }

        return redirect()->route('rssplus.feeds.index');
    }

    public function remove(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => 'required|string|max:2048',
        ]);

        try {
            $this->editor->remove($data['url']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'url' => $e->getMessage(),
            ]);
        }

        return redirect()->route('rssplus.feeds.index');
    }
}
