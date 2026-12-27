<?php

namespace App\Rss;

use Illuminate\Support\Facades\DB;

// One instance per feed transaction. Compare bodies in bounded batches so
// unchanged items do not consume the write allowance on subsequent imports.
final class ReadingContentStore
{
    private int $remaining = 1048576;
    private ?int $free = null;
    private array $batch = [];

    public function add(int $id, ?ReadingContent $content): void
    {
        if (!$content || !$this->remaining || !config('rssplus.reader.storage_bytes')) {
            return;
        }
        $this->batch[$id] = $content;
        if (count($this->batch) >= 32) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if (!$this->batch) {
            return;
        }
        $this->free ??= (int) config('rssplus.reader.storage_bytes') - (int) DB::table('reading_storage')->value('bytes');
        $old = DB::table('post_content')->whereIntegerInRaw('post_id', array_keys($this->batch))->get()->keyBy('post_id');
        $writes = [];
        foreach ($this->batch as $id => $body) {
            $previous = $old[$id] ?? null;
            if ($previous) {
                $sameKind = $previous->source_kind === $body->kind;
                $fallback = in_array($body->kind, ['rss-description', 'atom-summary'], true);
                if (!$sameKind && $fallback) {
                    continue; // A summary-only refresh must not displace longer content.
                }
                if ($sameKind && $previous->body_text === $body->text && (bool) $previous->truncated === $body->truncated) {
                    continue;
                }
            }
            $size = strlen($body->text);
            $delta = $size - strlen($previous->body_text ?? '');
            if ($size > $this->remaining || $delta > $this->free) {
                continue;
            }
            $this->remaining -= $size;
            $this->free -= $delta;
            $writes[] = ['post_id' => $id, 'body_text' => $body->text, 'source_kind' => $body->kind,
                'truncated' => $body->truncated, 'updated_at' => time()];
        }
        if ($writes) {
            DB::table('post_content')->upsert($writes, ['post_id']);
        }
        $this->batch = [];
    }
}
