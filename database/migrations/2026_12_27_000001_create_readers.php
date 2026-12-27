<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // SQLite enforces the single profile even for simultaneous setup commands.
        DB::statement('CREATE TABLE readers (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            auth_version INTEGER NOT NULL DEFAULT 1,
            disabled_at INTEGER NULL,
            created_at DATETIME,
            updated_at DATETIME
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('readers');
    }
};
