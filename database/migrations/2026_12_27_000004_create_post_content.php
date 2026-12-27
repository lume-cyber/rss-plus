<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE TABLE post_content (
            post_id INTEGER PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
            body_text TEXT NOT NULL CHECK(length(CAST(body_text AS BLOB)) BETWEEN 1 AND 32768),
            source_kind TEXT NOT NULL,
            truncated INTEGER NOT NULL,
            updated_at INTEGER NOT NULL
        )');
        // Byte accounting follows cascading pruning in the same transaction.
        DB::statement('CREATE TABLE reading_storage (id INTEGER PRIMARY KEY CHECK(id = 1), bytes INTEGER NOT NULL)');
        DB::statement('INSERT INTO reading_storage VALUES (1, 0)');
        foreach ([
            'insert' => 'length(CAST(new.body_text AS BLOB))',
            'delete' => '-length(CAST(old.body_text AS BLOB))',
            'update' => 'length(CAST(new.body_text AS BLOB)) - length(CAST(old.body_text AS BLOB))',
        ] as $event => $delta) {
            DB::statement("CREATE TRIGGER reading_$event AFTER $event ON post_content
                BEGIN UPDATE reading_storage SET bytes = bytes + ($delta); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_content');
        Schema::dropIfExists('reading_storage');
    }
};
