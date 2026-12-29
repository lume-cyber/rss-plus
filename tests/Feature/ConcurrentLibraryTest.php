<?php

namespace Tests\Feature;

use App\Models\Feed;
use App\Models\Post;
use App\Models\Reader;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ConcurrentLibraryTest extends TestCase
{
    public function test_concurrent_writers_keep_both_collections_and_one_read_per_post(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rss-library-race-');
        $workers = [];
        try {
            file_put_contents($file.'.feeds', "https://example.com/a A\n");
            DB::purge('sqlite');
            config(['database.connections.sqlite.database' => $file]);
            $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
            Reader::query()->forceCreate(['id' => 1, 'username' => 'test', 'password_hash' => 'invalid']);
            $feed = Feed::forSubscription('https://example.com/a');
            Post::factory(20)->sequence(fn ($sequence) => ['guid' => 'id-'.$sequence->index])
                ->create(['feed_id' => $feed->id]);
            foreach (['0', '1'] as $number) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/concurrent-library.php'), $file, $number]);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $this->assertSame('complete', $worker->getOutput());
            }
            $this->assertDatabaseCount('reader_reads', 20);
            $this->assertDatabaseCount('reader_saves', 20);
            $this->assertSame(20, DB::table('reader_saves')->whereNotNull('later_at')->whereNotNull('bookmarked_at')->count());
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
            DB::purge('sqlite');
            foreach ([$file, $file.'.0', $file.'.1', $file.'.feeds'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
