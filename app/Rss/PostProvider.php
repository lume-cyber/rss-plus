<?php

namespace App\Rss;

use App\Config\ConfiguredFeedList;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PostProvider
{
    /** @return array{posts: Collection<int, Post>, previous: ?string, next: ?string} */
    public function paginate(ConfiguredFeedList $feeds, array $filters, string $search, int $page, string $token, int $size = 100): array
    {
        $ids = $feeds->getFeedIds();
        $scope = hash('sha256', serialize([$filters, $ids, $search, $size]));
        $cursor = PostCursor::decode($token, $scope);
        $backward = $cursor?->backward ?? false;
        $direction = $backward ? 'asc' : 'desc';
        $query = Post::query()->select('posts.*');

        // The broad home timeline benefits from scanning the publication index
        // in order. Let SQLite choose for searches and narrower feed/tag views.
        if ($filters === [] && $search === '' && count($ids) > 1) {
            $bindings = implode(',', array_fill(0, count($ids), '?'));
            $query->whereRaw("likely(feed_id in ($bindings))", $ids);
        } else {
            $query->whereIn('feed_id', $ids);
        }

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $match) use ($pattern) {
                $match->whereRaw("title like ? escape '!'", [$pattern])
                    ->orWhereRaw("description like ? escape '!'", [$pattern]);
            });
        }

        if ($cursor) {
            $operator = $backward ? '>' : '<';
            $query->where('id', '<=', $cursor->snapshot)
                ->whereRaw("(published_at, id) $operator (?, ?)", [$cursor->publishedAt, $cursor->id]);
        } else {
            // An uncorrelated scalar subquery captures the high-water ID in
            // the same SQLite read snapshot, even on a legacy numbered page.
            $query->selectRaw('(select max(id) from posts) as snapshot_id')
                ->offset(($page - 1) * $size);
        }

        /** @var Collection<int, Post> $posts */
        $posts = $query->orderBy('published_at', $direction)->orderBy('id', $direction)
            ->limit($size + 1)->get();
        $more = $posts->count() > $size;
        if ($more) {
            $posts->pop();
        }
        if ($backward) {
            $posts = $posts->reverse()->values();
        }

        $snapshot = $cursor?->snapshot ?? (int) $posts->first()?->getAttribute('snapshot_id');
        $byId = $feeds->getMappedById();
        foreach ($posts as $post) {
            $post->makeHidden('snapshot_id')->makeVisible('id');
            $post->setAttribute('feed', $byId[$post->feed_id]);
        }

        return [
            'posts' => $posts,
            'previous' => $posts->isNotEmpty() && ($backward ? $more : $page > 1)
                ? PostCursor::encode($posts->first(), $snapshot, true, $scope) : null,
            'next' => $posts->isNotEmpty() && ($backward || $more)
                ? PostCursor::encode($posts->last(), $snapshot, false, $scope) : null,
        ];
    }
}
