<?php

namespace App\Http\Controllers;

use App\Config\FeedConfigEditor;
use App\Config\FeedConfigStore;
use App\Models\Feed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(): Response
    {
        $config = $this->store->read();
        $urls = $config->getFeedUrls();

        $records = Feed::query()
            ->whereIn('url', $urls)
            ->get()
            ->keyBy('url');

        $feeds = array_map(function ($url) use ($config, $records) {
            $record = $records->get($url);

            return [
                'url' => $url,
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
