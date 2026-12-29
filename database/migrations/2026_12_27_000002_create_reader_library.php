<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE readers ADD COLUMN library_version INTEGER NOT NULL DEFAULT 0');
        DB::statement('CREATE TABLE reader_reads (
            reader_id INTEGER NOT NULL REFERENCES readers(id) ON DELETE CASCADE,
            post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
            read_at INTEGER NOT NULL,
            PRIMARY KEY (reader_id, post_id)
        ) WITHOUT ROWID');
        DB::statement('CREATE INDEX reads_post ON reader_reads(post_id)');
        DB::statement('CREATE INDEX reads_recent ON reader_reads(reader_id, read_at DESC, post_id DESC)');
        DB::statement('CREATE TABLE reader_saves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reader_id INTEGER NOT NULL REFERENCES readers(id) ON DELETE CASCADE,
            post_id INTEGER REFERENCES posts(id) ON DELETE SET NULL,
            source_feed_id INTEGER NOT NULL,
            source_name TEXT NOT NULL,
            title TEXT NOT NULL,
            excerpt TEXT NOT NULL,
            url TEXT,
            published_at INTEGER NOT NULL,
            published_at_is_estimated INTEGER NOT NULL,
            bookmarked_at INTEGER,
            later_at INTEGER,
            CHECK (bookmarked_at IS NOT NULL OR later_at IS NOT NULL),
            UNIQUE(reader_id, post_id)
        )');
        DB::statement('CREATE INDEX saves_post ON reader_saves(post_id)');
        foreach (['bookmarked_at', 'later_at'] as $column) {
            DB::statement("CREATE INDEX saves_$column ON reader_saves(reader_id, $column DESC, id DESC)
                WHERE $column IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reader_saves');
        Schema::dropIfExists('reader_reads');
        Schema::table('readers', fn ($table) => $table->dropColumn('library_version'));
    }
};
