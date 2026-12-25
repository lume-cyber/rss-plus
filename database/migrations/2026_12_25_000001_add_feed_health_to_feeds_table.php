<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->unsignedBigInteger('last_attempted_at')->nullable();
            $table->string('last_fetch_status', 20)->nullable();
            $table->string('last_fetch_error_type', 32)->nullable();
            $table->string('last_fetch_error', 255)->nullable();
            $table->unsignedSmallInteger('last_fetch_error_http_status')->nullable();
            $table->unsignedInteger('last_fetch_duration_ms')->nullable();
            $table->unsignedInteger('last_fetch_article_count')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedBigInteger('next_retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->dropColumn([
                'last_attempted_at',
                'last_fetch_status',
                'last_fetch_error_type',
                'last_fetch_error',
                'last_fetch_error_http_status',
                'last_fetch_duration_ms',
                'last_fetch_article_count',
                'consecutive_failures',
                'next_retry_at',
            ]);
        });
    }
};
