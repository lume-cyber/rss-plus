<?php

// Run from a clean test checkout with the frontend built. One process per size.
use App\Config\ConfiguredFeedProvider;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../vendor/autoload.php';

$count = (int) ($argv[1] ?? 0);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || !in_array($count, [100, 500, 1000], true)) {
    exit("Use APP_ENV=testing php tests/Benchmarks/reader.php 100|500|1000\n");
}

$dir = sys_get_temp_dir().'/rssplus-'.bin2hex(random_bytes(10));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir) {
    if (is_dir($dir.'/cache')) {
        (new Illuminate\Filesystem\Filesystem())->deleteDirectory($dir.'/cache');
    }
    foreach (glob($dir.'/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
});
$db = $dir.'/test.sqlite';
touch($db);
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (!$app->environment('testing') || $app->configurationIsCached()) {
    throw new RuntimeException('Requires an uncached testing environment');
}
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $db,
    'database.connections.sqlite.url' => null,
    'app.config_file' => $dir.'/feeds.txt',
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'session.driver' => 'array',
    'cache.default' => 'array',
]);
DB::purge('sqlite');
Queue::fake();
Http::preventStrayRequests();
if (DB::selectOne('PRAGMA database_list')->file !== realpath($db) || Artisan::call('migrate') !== 0) {
    throw new RuntimeException('Isolated migration failed');
}

$now = time();
DB::transaction(static function () use ($count, $now) {
    for ($id = 1; $id <= $count; ++$id) {
        $url = "https://example.invalid/$id";
        file_put_contents(config('app.config_file'), "$url Source_$id #Group".intdiv($id - 1, 25)."\n", FILE_APPEND);
        DB::table('feeds')->insert([
            'id' => $id, 'url' => $url, 'last_accessed_at' => 0, 'last_fetched_at' => $now,
        ]);
        $posts = [];
        for ($i = 0; $i < 100; ++$i) {
            $posts[] = [
                'feed_id' => $id, 'url' => "$url/$i", 'guid' => "post-$i",
                'title' => "Story $id $i".($i === 50 ? ' needle' : ''),
                'description' => str_repeat('Reading. ', 20),
                'published_at' => $now - intdiv($i * $count + $id - 1, 10),
            ];
        }
        DB::table('posts')->insert($posts);
    }
});
printf("%d feeds, %d posts, %.2f MiB, PHP %s, SQLite %s\n", $count, DB::table('posts')->count(),
    filesize($db) / 1048576, PHP_VERSION, DB::selectOne('select sqlite_version() as v')->v);
if (in_array('--library', $argv, true)) {
    require __DIR__.'/library.php';
    return;
}
DB::listen(static function (QueryExecuted $event) use (&$queries, &$postMs, &$sqlMs, &$select) {
    ++$queries;
    $sqlMs += $event->time;
    if (str_contains($event->sql, 'from "posts"')) {
        $select = $event;
        $postMs += $event->time;
    }
});

$deep = 1 + (int) ($count * 0.8);
$feed = urlencode(urlencode('https://example.invalid/1'));
echo "case rows queries posts_ms sql_ms app_ms p95_ms peak_MiB response_KiB\n";
foreach ([
    'home' => ['/', 100],
    'second' => ['/?page=2', 100],
    'deep' => ["/?page=$deep", 100],
    'past' => ['/?page='.($count + 1), 0],
    'hit' => ['/?query=needle', 100],
    'miss' => ['/?query=absent', 0],
    'feed' => ["/f/$feed", 100],
    'tag' => ['/t/Group0', 100],
    'cursor' => ['', 100],
] as $name => [$path, $expected]) {
    if ($name === 'cursor') {
        // Obtain a real next link outside the timed section.
        $request = Request::create('/?page='.($deep - 1), 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true']);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $token = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['props']['next'];
        if (!$token) {
            throw new RuntimeException('Missing deep cursor');
        }
        $path = '/?'.http_build_query(['page' => $deep, 'cursor' => $token]);
        unset($request, $response, $token);
    }
    $samples = [];
    for ($i = 0; $i <= 20; ++$i) {
        $app->forgetInstance(ConfiguredFeedProvider::class);
        foreach ($app['router']->getRoutes() as $route) {
            $route->flushController();
        }
        gc_collect_cycles();
        memory_reset_peak_usage();
        $queries = $postMs = $sqlMs = 0;
        $request = Request::create($path, 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true']);
        $start = hrtime(true);
        $response = $kernel->handle($request);
        $elapsed = (hrtime(true) - $start) / 1e6;
        $peak = memory_get_peak_usage() / 1048576;
        $kernel->terminate($request, $response);
        $body = $response->getContent();
        if ($response->getStatusCode() !== 200 || !$queries) {
            throw new RuntimeException("$name HTTP ".$response->getStatusCode().' '.substr($body, 0, 300));
        }
        $page = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $posts = $page['props']['posts'];
        if ($page['component'] !== 'Posts' || count($posts) !== $expected ||
            count(array_unique(array_column($posts, 'url'))) !== $expected ||
            ($name === 'hit' && count(array_filter($posts, fn ($p) => str_contains($p['title'], 'needle'))) !== $expected)) {
            throw new RuntimeException("$name unexpected response");
        }
        if ($name === 'deep') {
            $deepIds = array_column($posts, 'id');
        }
        if ($name === 'cursor' && array_column($posts, 'id') !== $deepIds) {
            throw new RuntimeException('Cursor page differs from numbered page');
        }
        if (!$i && in_array('--plans', $argv, true)) {
            $plan = DB::select('EXPLAIN QUERY PLAN '.$select->sql, $select->bindings);
            fwrite(STDERR, $name.' '.implode(' / ', array_column($plan, 'detail')).PHP_EOL);
        }
        if ($i) {
            $samples[] = [$postMs, $sqlMs, $elapsed, $peak];
        }
        $bytes = strlen($body);
        unset($request, $response, $page, $posts, $body);
    }
    $median = static function (int $column) use ($samples) {
        $values = array_column($samples, $column);
        sort($values);
        return ($values[9] + $values[10]) / 2;
    };
    $times = array_column($samples, 2);
    sort($times);
    printf("%s %d %d %.2f %.2f %.2f %.2f %.2f %.1f\n", $name, $expected, $queries,
        $median(0), $median(1), $median(2), $times[18], max(array_column($samples, 3)),
        $bytes / 1024);
}
Queue::assertNothingPushed();
