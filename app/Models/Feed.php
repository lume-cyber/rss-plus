<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $url
 * @property int|null $last_attempted_at
 * @property string|null $last_fetch_status
 * @property string|null $last_fetch_error_type
 * @property string|null $last_fetch_error
 * @property int|null $last_fetch_error_http_status
 * @property int|null $last_fetch_duration_ms
 * @property int|null $last_fetch_article_count
 * @property int $consecutive_failures
 * @property int|null $next_retry_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int $last_accessed_at
 * @property int $last_fetched_at
 */
class Feed extends Model
{
    use HasFactory;

    protected $hidden = ['id', 'created_at', 'updated_at', 'last_accessed_at'];

    public static function forSubscription(string $url): self
    {
        return self::unguarded(fn () => self::query()->firstOrCreate(
            ['url' => $url],
            ['last_fetched_at' => 0, 'last_accessed_at' => 0],
        ));
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
