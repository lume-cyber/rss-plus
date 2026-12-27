<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User;

/**
 * @property string $username
 * @property string $password_hash
 * @property array|null $preferences
 * @property int $library_version
 * @property int $auth_version
 * @property int|null $disabled_at
 */
final class Reader extends User
{
    protected $authPasswordName = 'password_hash';
    protected $rememberTokenName = null;
    protected $hidden = ['preferences', 'password_hash', 'auth_version', 'library_version'];
    protected $casts = ['preferences' => 'array', 'auth_version' => 'integer'];

    public static function enabled(): bool
    {
        return config('rssplus.reader.enabled') || !config('rssplus.reader.public');
    }
}
