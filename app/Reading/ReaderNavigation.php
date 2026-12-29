<?php

namespace App\Reading;

use App\Config\ConfiguredFeedList;
use App\Models\Reader;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ReaderNavigation
{
    private array $folders = [];
    private array $unfiled;
    private array $feeds;

    public function __construct(private Reader $reader, ConfiguredFeedList $catalog)
    {
        $this->feeds = $catalog->getMappedById();
        $this->unfiled = $this->feeds;
        $rows = DB::table('reader_folders as f')
            ->leftJoin('reader_folder_feeds as m', 'm.folder_id', '=', 'f.id')
            ->where('f.reader_id', $reader->getKey())->orderBy('f.position')->orderBy('f.id')
            ->get(['f.id', 'f.name', 'f.collapsed', 'f.layout', 'm.feed_id']);
        foreach ($rows as $row) {
            $this->folders[$row->id] ??= [
                'id' => $row->id, 'name' => $row->name, 'collapsed' => (bool) $row->collapsed,
                'layout' => $row->layout, 'feeds' => [],
            ];
            if (isset($this->feeds[$row->feed_id])) {
                $this->folders[$row->id]['feeds'][] = $row->feed_id;
                unset($this->unfiled[$row->feed_id]);
            }
        }
    }

    public function includes(string $id): bool
    {
        return $id === 'unfiled' || isset($this->folders[$id]);
    }

    public function folder(string $id): ConfiguredFeedList
    {
        if ($id === 'unfiled') {
            return new ConfiguredFeedList(array_values($this->unfiled));
        }
        abort_unless(isset($this->folders[$id]), 404);
        return new ConfiguredFeedList(array_map(fn ($key) => $this->feeds[$key], $this->folders[$id]['feeds']));
    }

    public static function day(Reader $reader): array
    {
        $date = now($reader->preferences['timezone'] ?? 'UTC')->toImmutable();
        return [$date->startOfDay()->timestamp, $date->addDay()->startOfDay()->timestamp];
    }

    public static function search(Builder $query, string $search, bool $saved): void
    {
        if ($search === '') {
            return;
        }
        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $columns = $saved ? ['s.title', 's.excerpt'] : ['p.title', 'p.description'];
        $query->whereRaw("($columns[0] like ? escape '!' or $columns[1] like ? escape '!')", [$pattern, $pattern]);
    }

    // One replaceable slot per profile. Cache only the expensive live
    // aggregate. Scope totals, folders and saved counts are derived afresh.
    private function unread(string $search, int $start, int $end): array
    {
        $owner = $this->reader->getKey();
        $key = 'reader:counts:v1:'.$owner;
        $stamp = hash_hmac('sha256', serialize([
            DB::connection()->getDatabaseName(), $owner, $this->reader->auth_version,
            $this->reader->library_version, $start, $end, array_keys($this->feeds), $search,
        ]), (string) config('app.key'));
        $cached = Cache::get($key);
        if (($cached['stamp'] ?? null) === $stamp) {
            return $cached['totals'];
        }

        $unread = DB::table('posts as p')
            ->leftJoin('reader_reads as r', fn ($j) => $j->on('r.post_id', '=', 'p.id')->where('r.reader_id', $owner))
            ->whereNull('r.post_id')->whereIntegerInRaw('p.feed_id', array_keys($this->feeds));
        self::search($unread, $search, false);
        $rows = $unread->groupBy('p.feed_id')
            ->selectRaw('p.feed_id, count(*) as total, sum(p.published_at >= ? AND p.published_at < ?) as today', [$start, $end])
            ->get();
        $totals = [$rows->pluck('total', 'feed_id')->all(), $rows->pluck('today', 'feed_id')->all()];
        Cache::put($key, compact('stamp', 'totals'), 120);
        return $totals;
    }


    public function props(ConfiguredFeedList $scope, array $filters, string $search): array
    {
        $owner = $this->reader->getKey();
        [$start, $end] = self::day($this->reader);
        [$counts, $today] = $this->unread($search, $start, $end);
        $sum = static fn ($ids) => array_sum(array_map(fn ($id) => $counts[$id] ?? 0, $ids));
        $ids = $scope->getFeedIds();
        // Archived snapshots have no live unread state. On the library root,
        // saved views also include subscriptions hidden from All Articles.
        $saved = DB::table('reader_saves as s')->where('s.reader_id', $owner)
            ->whereIntegerInRaw('s.source_feed_id', $filters ? $ids : array_keys($this->feeds))
            ->whereNotNull('s.post_id')
            ->leftJoin('reader_reads as r', fn ($j) => $j->on('r.post_id', '=', 's.post_id')->where('r.reader_id', $owner))
            ->whereNull('r.post_id');
        self::search($saved, $search, true);
        $totals = $saved->selectRaw('count(s.bookmarked_at) as bookmarks, count(s.later_at) as later')->first();
        $prefs = $this->reader->preferences ?? [];
        $feed = $filters['feed'] ?? null;
        $folder = $filters['folder'] ?? null;
        $layout = $prefs['layouts'][$feed] ?? $this->folders[$folder]['layout'] ?? null;
        foreach ($this->folders as &$item) {
            $item['count'] = $sum($item['feeds']);
        }
        unset($item);
        $catalog = [];
        foreach ($this->feeds as $id => $configured) {
            $catalog[] = ['id' => $id, 'name' => $configured->name, 'count' => $counts[$id] ?? 0,
                'hidden' => $configured->hidden];
        }
        return [
            'catalog' => $catalog, 'folders' => array_values($this->folders),
            'unfiled' => $sum(array_keys($this->unfiled)),
            'counts' => [
                'all' => $sum($ids), 'unread' => $sum($ids), 'recent' => 0,
                'today' => array_sum(array_map(fn ($id) => $today[$id] ?? 0, $ids)),
                'bookmarks' => $totals->bookmarks, 'later' => $totals->later,
            ],
            'layout' => $layout ?? $prefs['layout'] ?? null,
            'preferences' => $prefs + ['theme' => 'system', 'size' => 'normal', 'density' => 'comfortable',
                'readingWidth' => 'standard', 'readingFont' => 'sans', 'markOnOpen' => false, 'shortcuts' => true,
                'order' => 'newest', 'timezone' => 'UTC', 'thumbnails' => true, 'sidebar' => true],
            'day' => $start,
        ];
    }
}
