<?php

namespace Tests\Feature;

use App\Models\Feed;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ConcurrentRefreshTest extends TestCase
{
    public function test_simultaneous_different_guids_produce_one_article_in_sqlite(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'rssplus-race-');
        $workers = [];
        try {
            DB::purge('sqlite');
            config(['database.connections.sqlite.database' => $database]);
            $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
            Feed::forSubscription('https://example.com/concurrent');

            foreach ([0, 1] as $number) {
                $worker = new Process([
                    PHP_BINARY, base_path('tests/Support/concurrent-refresh.php'), $database, (string) $number,
                ]);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput() . $worker->getOutput());
            }
            $this->assertDatabaseCount('posts', 1);
            $this->assertSame('success', Feed::sole()->last_fetch_status);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
            DB::purge('sqlite');
            foreach ([$database, $database . '.0', $database . '.1'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
