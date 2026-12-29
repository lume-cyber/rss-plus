<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use App\Config\ConfiguredFeedProvider;
use Illuminate\Http\Request;

final class FeedController
{
    public function __construct(
        protected ConfiguredFeedProvider $feedProvider,
    ) {
    }

    public function get(Request $request, ?string $id = null): JsonResponse
    {
        $url = $request->input('url', '');
        $feed = $id === null ? $this->feedProvider->get(is_string($url) ? $url : '')
            : $this->feedProvider->getById((int) $id);
        if (is_null($feed)) {
            return response()->json(null, 404);
        }

        return response()->json([
            ...$feed->jsonSerialize(),
            'last_fetch_status' => $feed->feed->last_fetch_status,
            'next_retry_at' => $feed->feed->next_retry_at,
        ]);
    }
}
