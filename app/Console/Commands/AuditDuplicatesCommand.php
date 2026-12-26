<?php

namespace App\Console\Commands;

use App\Rss\ArticleIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AuditDuplicatesCommand extends Command
{
    protected $signature = 'rss:audit-duplicates {--feed= : Restrict to a numeric subscription ID}';
    protected $description = 'Report potential duplicate post IDs without changing any data';

    public function handle(): int
    {
        $feed = $this->option('feed');
        if ($feed !== null && (!ctype_digit($feed) || (int) $feed < 1)) {
            $this->error('Supply a positive feed ID.');
            return self::INVALID;
        }

        $rows = DB::table('posts')->select(['id', 'feed_id', 'published_at', 'title', 'url'])
            ->where('published_at_is_estimated', false)
            ->when($feed !== null, fn ($query) => $query->where('feed_id', $feed))
            ->orderBy('feed_id')->orderBy('published_at')->orderBy('id')->cursor();

        $count = 0;
        $bucket = null;
        foreach ($rows as $row) {
            if ($bucket !== [$row->feed_id, $row->published_at]) {
                $bucket = [$row->feed_id, $row->published_at];
                $first = [];
            }
            $key = ArticleIdentity::key($row->url, $row->title, $row->published_at);
            if ($key === null) {
                continue;
            }
            if (isset($first[$key])) {
                $this->line("Feed {$row->feed_id} | posts {$first[$key]} and {$row->id}");
                $count++;
            } else {
                $first[$key] = $row->id;
            }
        }
        $this->line("Potential duplicate posts: {$count}");
        return self::SUCCESS;
    }
}
