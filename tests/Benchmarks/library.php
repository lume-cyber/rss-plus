<?php

use App\Config\ConfiguredFeedProvider;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

// Uses the freshly migrated, file-backed Phase 0 fixture only.
if (!isset($db, $kernel, $app, $now) || !$app->environment('testing')
    || DB::selectOne('PRAGMA database_list')->file !== realpath($db)) {
    exit("Run reader.php with --library.\n");
}
config(['rssplus.reader.enabled' => true]);
$pi = in_array('--pi', $argv, true);
$iterations = $pi ? 100 : 20;
$saveEvery = $pi ? 50 : 100;
$password = bin2hex(random_bytes(24));
DB::table('readers')->insert(['id' => 1, 'username' => 'bench', 'password_hash' => Hash::make($password)]);
DB::statement('INSERT INTO reader_reads SELECT 1,id,? - id FROM posts WHERE id % 2 = 0', [$now]);
DB::statement("INSERT INTO reader_saves (reader_id, post_id, source_feed_id, source_name, title, excerpt, url,
    published_at, published_at_is_estimated, bookmarked_at, later_at)
    SELECT 1, id, feed_id, 'Fixture', title, description, url, published_at, 0, ?, ? FROM posts WHERE id % $saveEvery = 0", [$now, $now]);
echo DB::table('reader_reads')->count()." read, ".DB::table('reader_saves')->count()." saved\n";

$folders = in_array('--folders', $argv, true);
if ($folders) {
    DB::transaction(static function () use ($count) {
        foreach (array_chunk(range(1, $count), 25) as $i => $feeds) {
            $id = DB::table('reader_folders')->insertGetId([
                'reader_id' => 1, 'name' => "Folder $i", 'position' => $i,
            ]);
            DB::table('reader_folder_feeds')->insert(array_map(fn ($feed) => [
                'folder_id' => $id, 'feed_id' => $feed,
            ], $feeds));
        }
    });
}
printf("With personal data %.2f MiB\n", DB::scalar('PRAGMA page_count') * DB::scalar('PRAGMA page_size') / 1048576);
if ($pi || in_array('--file-cache', $argv, true)) {
    $path = dirname($db).'/cache';
    config(['cache.default' => 'file', 'cache.stores.file.path' => $path, 'cache.stores.file.lock_path' => $path]);
    app('cache')->forgetDriver('file');
}

$cookies = [];
$call = static function (string $method, string $path, array $body = []) use ($app, $kernel, &$cookies, &$ms, &$heap) {
    Auth::forgetGuards();
    $app->forgetInstance(ConfiguredFeedProvider::class);
    foreach ($app['router']->getRoutes() as $route) {
        $route->flushController();
    }
    gc_collect_cycles();
    memory_reset_peak_usage();
    $request = Request::create('https://localhost/reader'.$path, $method, $body, $cookies, [],
        ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'application/json']);
    $start = hrtime(true);
    $response = $kernel->handle($request);
    $ms = (hrtime(true) - $start) / 1e6;
    $heap = memory_get_peak_usage() / 1048576;
    $kernel->terminate($request, $response);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    if ($path === '/login' && $response->getStatusCode() === 303) {
        return [];
    }
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException("Unexpected HTTP ".$response->getStatusCode());
    }
    return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
};
$call('POST', '/login', ['username' => 'bench', 'password' => $password]);
DB::listen(static function (QueryExecuted $query) use (&$queries, &$select, &$aggregate) {
    ++$queries;
    if (str_contains($query->sql, 'as today')) {
        $aggregate = $query;
    }
    if (str_contains($query->sql, 'sort_time')) {
        $select = $query;
    }
});

$deep = 1 + (int) ($count * 0.8);
$cursor = $call('GET', '?page='.($deep - 1))['props']['next'];
if (in_array('--plans', $argv, true)) {
    $plan = DB::select('EXPLAIN QUERY PLAN '.$aggregate->sql, $aggregate->bindings);
    fwrite(STDERR, 'counts '.implode(' / ', array_column($plan, 'detail')).PHP_EOL);
}
echo "case queries median_ms p95_ms peak_MiB\n";
foreach (['cold' => '', 'all' => '', ...($folders ? ['folder' => '/folder/1'] : []), 'deep' => "?page=$deep&cursor=".urlencode($cursor), 'today' => '?view=today',
    'unread' => '?view=unread', 'recent' => '?view=recent', 'bookmarks' => '?view=bookmarks',
    'later' => '?view=later', 'search' => '?query=needle', 'toggle' => '/posts/1/state'] as $case => $path) {
    $times = [];
    $countTimes = [];
    $peak = 0;
    for ($i = 0; $i <= $iterations; $i++) {
        if ($case === 'cold') {
            Illuminate\Support\Facades\Cache::forget('reader:counts:v1:1');
        }
        $queries = 0;
        $data = $case === 'toggle' ? $call('PATCH', $path, ['read' => $i % 2 === 1]) : $call('GET', $path);
        if ($case === 'toggle' ? $data['read'] !== ($i % 2 === 1) :
            ($data['component'] !== 'Reader' || ($case !== 'today' && count($data['props']['posts']) !== 100))) {
            throw new RuntimeException("Unexpected result for $case");
        }
        if ($case === 'folder' && ($data['props']['navigation']['counts']['unread'] !== 1250
            || count($data['props']['navigation']['folders']) !== $count / 25)) {
            throw new RuntimeException('Incorrect folder counters');
        }
        if ($i) {
            $times[] = $ms;
            if ($case === 'cold') {
                $countTimes[] = $aggregate->time;
            }
            $peak = max($peak, $heap);
        } elseif ($case !== 'toggle' && in_array('--plans', $argv, true)) {
            $plan = DB::select('EXPLAIN QUERY PLAN '.$select->sql, $select->bindings);
            fwrite(STDERR, $case.' '.implode(' / ', array_column($plan, 'detail')).PHP_EOL);
        }
    }
    sort($times);
    $mid = intdiv($iterations, 2);
    $p95 = (int) ceil(.95 * $iterations) - 1;
    printf("%s %d %.2f %.2f %.2f\n", $case, $queries, ($times[$mid - 1] + $times[$mid]) / 2, $times[$p95], $peak);
    if ($countTimes) {
        sort($countTimes);
        printf("Grouped count SQL p95 %.2f ms\n", $countTimes[$p95]);
    }
}
$selection = $call('GET', '?view=unread')['props']['library']['selection'];
foreach (['bulk', 'repeat'] as $case) {
    $queries = 0;
    $result = $call('POST', '/mark-read', ['confirmed' => true, 'selection' => $selection]);
    if ($result['marked'] !== ($case === 'bulk' ? $count * 50 : 0)) {
        throw new RuntimeException('Unexpected bulk count');
    }
    printf("%s %d queries, %d marked in %.2f ms, %.2f MiB\n", $case, $queries, $result['marked'], $ms, $heap);
}
Queue::assertNothingPushed();
