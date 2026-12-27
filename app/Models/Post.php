<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $feed_id
 * @property string $url
 * @property string $title
 * @property string $description
 * @property string $thumbnail
 * @property int|null $published_at
 * @property int|null $first_seen_at
 * @property bool $published_at_is_estimated
 * @property string $guid
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Post extends Model
{
    use HasFactory;

    // Transient parser output, never an Eloquent attribute or timeline field.
    public ?\App\Rss\ReadingContent $readingContent = null;

    protected $casts = ['published_at_is_estimated' => 'boolean'];

    protected $fillable = ['url', 'title', 'description', 'published_at', 'guid'];
    protected $hidden = ['id', 'feed_id', 'guid', 'created_at', 'updated_at'];
}
