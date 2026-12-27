<?php

use App\Models\Feed;
use App\Rss\FeedPostStore;
use App\Rss\RssParser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') {
    exit("Use APP_ENV=testing php tests/Benchmarks/content.php\n");
}
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing') || $app->configurationIsCached()) {
    throw new RuntimeException('Use an uncached test checkout');
}
$file = tempnam(sys_get_temp_dir(), 'rss-content-');
register_shutdown_function(static fn () => unlink($file));
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $file,
    'database.connections.sqlite.url' => null, 'rssplus.reader.storage_bytes' => 134217728]);
DB::purge('sqlite');
Http::preventStrayRequests();
if (DB::selectOne('PRAGMA database_list')->file !== realpath($file) || Artisan::call('migrate') !== 0) {
    throw new RuntimeException('Isolated migration failed');
}

$feed = Feed::forSubscription('https://example.invalid/rss');
$xml = '<rss xmlns:c="http://purl.org/rss/1.0/modules/content/"><channel>';
for ($i = 1; $i <= 100; ++$i) {
    $xml .= "<item><guid>$i</guid><title>Story $i</title><link>https://example.invalid/$i</link>"
        .'<description>Excerpt</description><c:encoded><![CDATA[<p>'.str_repeat('article ', 4096)
        .'</p><script>discard()</script>!]]></c:encoded></item>';
}
$xml .= '</channel></rss>';
$bytes = static fn () => DB::scalar('PRAGMA page_count') * DB::scalar('PRAGMA page_size');
$initial = $bytes();
for ($run = 1; $run <= 5; ++$run) {
    gc_collect_cycles();
    memory_reset_peak_usage();
    $start = hrtime(true);
    DB::transaction(static function () use ($xml, $feed) {
        $posts = (new RssParser())->parseRssDataToPosts($xml);
        foreach ((new FeedPostStore())->store($feed, $posts) as $post) {
            // No thumbnail downloads.
        }
    });
    $elapsed = (hrtime(true) - $start) / 1e6;
    $stored = DB::table('reading_storage')->value('bytes');
    if ($stored !== min(100, 32 * $run) * 32768 || $feed->posts()->count() !== 100) {
        throw new RuntimeException('Unexpected content total');
    }
    printf("Run %d, XML %d, text %d, SQLite growth %d bytes, peak heap %.2f MiB, %.2f ms\n",
        $run, strlen($xml), $stored, $bytes() - $initial, memory_get_peak_usage() / 1048576, $elapsed);
}
