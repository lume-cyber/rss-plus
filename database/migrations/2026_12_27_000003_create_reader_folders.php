<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('readers', fn (Blueprint $t) => $t->text('preferences')->nullable());
        Schema::create('reader_folders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reader_id')->constrained('readers')->cascadeOnDelete();
            $t->string('name');
            $t->integer('position');
            $t->boolean('collapsed')->default(false);
            $t->string('layout')->nullable();
            $t->unique(['reader_id', 'name']);
        });
        Schema::create('reader_folder_feeds', function (Blueprint $t) {
            $t->foreignId('folder_id')->constrained('reader_folders')->cascadeOnDelete();
            $t->foreignId('feed_id')->constrained('feeds')->cascadeOnDelete();
            $t->primary(['folder_id', 'feed_id']);
            $t->index('feed_id');
        });
        // One invalidation per completed refresh, including edits without new IDs.
        DB::statement('CREATE TRIGGER reader_refresh AFTER UPDATE OF last_fetched_at, last_attempted_at ON feeds
            BEGIN UPDATE readers SET library_version = library_version + 1; END');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS reader_refresh');
        Schema::dropIfExists('reader_folder_feeds');
        Schema::dropIfExists('reader_folders');
        Schema::table('readers', fn (Blueprint $t) => $t->dropColumn('preferences'));
    }
};
