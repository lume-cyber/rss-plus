<?php

namespace App\Reading;

use App\Config\ConfiguredFeedList;
use App\Models\Reader;
use App\Rss\PostCursor;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class LibrarySelection
{
    public const VIEWS = ['all', 'today', 'unread', 'recent', 'bookmarks', 'later'];
    private const PAGE_SIZE = 100;

    private array $feeds;
    private bool $saved;
    private string $time;
    private string $key;
    private string $scope;

    public function __construct(
        private Reader $reader,
        ConfiguredFeedList $feeds,
        private array $filters,
        private string $view,
        private string $search,
    ) {
        $this->feeds = $feeds->getMappedById();
        $this->saved = in_array($view, ['bookmarks', 'later'], true);
        $this->time = match ($view) {
            'recent' => 'r.read_at',
            'bookmarks' => 's.bookmarked_at',
            'later' => 's.later_at',
            default => 'p.published_at',
        };
        $this->key = $this->saved ? 's.id' : ($view === 'recent' ? 'r.post_id' : 'p.id');
        $this->scope = hash('sha256', serialize([
            $reader->getKey(), $reader->auth_version, array_keys($this->feeds), $filters, $view, $search,
            $view === 'today' ? today()->timestamp : null,
        ]));
    }

    public function page(int $page, string $token): array
    {
        $cursor = PostCursor::decode($token, $this->scope);
        $backward = $cursor?->backward ?? false;
        $direction = $backward ? 'asc' : 'desc';
        $query = $this->query();
        if ($this->saved) {
            $query->select(['s.id', 's.title', 's.excerpt as description', 's.url', 's.source_name',
                's.source_feed_id as feed_id', 's.post_id', 's.published_at', 's.published_at_is_estimated']);
        } else {
            $query->select(['p.id', 'p.title', 'p.description', 'p.url', 'p.thumbnail', 'p.feed_id',
                'p.id as post_id', 'p.published_at', 'p.published_at_is_estimated']);
        }
        $query->addSelect(['r.read_at', 's.id as save_id', 's.bookmarked_at', 's.later_at', "$this->time as sort_time"]);
        if ($cursor) {
            $operator = $backward ? '>' : '<';
            $query->where($this->key, '<=', $cursor->snapshot)
                ->whereRaw("($this->time, $this->key) $operator (?, ?)", [$cursor->publishedAt, $cursor->id]);
        } else {
            $query->selectSub(DB::table($this->saved ? 'reader_saves' : 'posts')->selectRaw('max(id)'), 'boundary')
                ->offset(($page - 1) * self::PAGE_SIZE);
        }
        $rows = $query->orderBy($this->time, $direction)->orderBy($this->key, $direction)
            ->limit(self::PAGE_SIZE + 1)->get();
        $more = $rows->count() > self::PAGE_SIZE;
        if ($more) {
            $rows->pop();
        }
        if ($backward) {
            $rows = $rows->reverse()->values();
        }

        $boundary = $cursor?->snapshot ?? (int) $rows->first()?->boundary;
        $edge = fn ($row, $reverse) => PostCursor::encodeKey($row->sort_time, $row->id, $boundary, $reverse, $this->scope);
        return [
            'posts' => $rows->map(fn ($row) => $this->present($row)),
            'previous' => $rows->isNotEmpty() && ($backward ? $more : $page > 1) ? $edge($rows->first(), true) : null,
            'next' => $rows->isNotEmpty() && ($backward || $more) ? $edge($rows->last(), false) : null,
            'library' => [
                'view' => $this->view,
                'version' => $this->reader->library_version,
                'selection' => $rows->isEmpty() || $this->view === 'recent' ? null : Crypt::encryptString(json_encode([
                    'kind' => 'reader-bulk-v1', 'scope' => $this->scope, 'boundary' => $boundary,
                    'at' => now()->timestamp, 'view' => $this->view, 'filters' => $this->filters, 'search' => $this->search,
                ], JSON_THROW_ON_ERROR)),
            ],
        ];
    }

    /** Only accept the server-issued selection. Never trust a client-supplied maximum ID. */
    public static function decode(string $token): array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(422);
        }
        abort_unless(($data['kind'] ?? null) === 'reader-bulk-v1', 422);
        abort_if($data['at'] < now()->timestamp - 900, 409);
        return $data;
    }

    public function markRead(array $selection): int
    {
        abort_unless(hash_equals($this->scope, $selection['scope']), 409);
        $query = $this->query(true)->where($this->key, '<=', $selection['boundary'])
            ->whereNull('r.post_id');
        $postId = 'p.id';
        if ($this->saved) {
            $query->whereIn('s.source_feed_id', array_keys($this->feeds))
                ->whereNotNull('s.post_id')->where('s.published_at', '<=', $selection['at']);
            $postId = 's.post_id';
        } else {
            $query->where('p.published_at', '<=', $selection['at']);
        }
        $query->selectRaw("?, $postId, ?", [$this->reader->getKey(), now()->timestamp]);

        return DB::transaction(function () use ($query) {
            $count = DB::table('reader_reads')->insertOrIgnoreUsing(['reader_id', 'post_id', 'read_at'], $query);
            if ($count) {
                DB::table('readers')->where('id', $this->reader->getKey())->increment('library_version');
            }
            return $count;
        }, 5);
    }

    // Listing and bulk operations share the same feed, date and text predicates.
    private function query(bool $bulk = false): Builder
    {
        $owner = $this->reader->getKey();
        $ids = array_keys($this->feeds);
        if ($this->saved) {
            $query = DB::table('reader_saves as s')->where('s.reader_id', $owner)->whereNotNull($this->time)
                ->leftJoin('reader_reads as r', fn ($join) => $join->on('r.post_id', '=', 's.post_id')->where('r.reader_id', $owner));
            if ($this->filters) {
                $query->whereIn('s.source_feed_id', $ids);
            }
        } else {
            $query = DB::table('posts as p');
            if ($this->view === 'recent') {
                $query->join('reader_reads as r', 'r.post_id', '=', 'p.id')->where('r.reader_id', $owner);
            } else {
                $query->leftJoin('reader_reads as r', fn ($join) => $join->on('r.post_id', '=', 'p.id')->where('r.reader_id', $owner));
            }
            if (!$bulk) {
                $query->leftJoin('reader_saves as s', fn ($join) => $join->on('s.post_id', '=', 'p.id')->where('s.reader_id', $owner));
                // With both state joins SQLite otherwise sorts every matching
                // row before LIMIT, even with likely() on broad membership.
                if (!$this->filters && $this->search === '' && count($ids) > 1 && $this->view !== 'recent') {
                    $query->fromRaw('posts as p INDEXED BY posts_published_at_index');
                }
            }
            $query->whereIn('p.feed_id', $ids);
            if ($this->view === 'unread') {
                $query->whereNull('r.post_id');
            }
            if ($this->view === 'today') {
                $start = today();
                $query->where('p.published_at', '>=', $start->timestamp)
                    ->where('p.published_at', '<', $start->addDay()->timestamp);
            }
        }
        if ($this->search !== '') {
            $pattern = '%'.strtr($this->search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $columns = $this->saved ? ['s.title', 's.excerpt'] : ['p.title', 'p.description'];
            $query->whereRaw("($columns[0] like ? escape '!' or $columns[1] like ? escape '!')", [$pattern, $pattern]);
        }
        return $query;
    }

    private function present(object $row): array
    {
        $feed = $row->post_id ? ($this->feeds[$row->feed_id] ?? null) : null;
        return [
            'id' => $row->id, 'title' => $row->title, 'description' => $row->description,
            'url' => $row->url, 'thumbnail' => $row->thumbnail ?? '',
            'published_at' => $row->published_at, 'published_at_is_estimated' => (bool) $row->published_at_is_estimated,
            'feed' => $feed ?? ['name' => $row->source_name, 'tags' => [], 'color' => ''],
            'archived' => !$feed, 'savedCopy' => $this->saved,
            'state' => [
                'read' => $feed && $row->read_at !== null, 'saveId' => $row->save_id,
                'bookmarked' => $row->bookmarked_at !== null, 'later' => $row->later_at !== null,
            ],
        ];
    }
}
