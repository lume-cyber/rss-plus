<?php

namespace App\Rss;

use App\Models\Post;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final readonly class PostCursor
{
    private function __construct(
        public int $publishedAt,
        public int $id,
        public int $snapshot,
        public bool $backward,
    ) {
    }

    public static function encode(Post $edge, int $snapshot, bool $backward, string $scope): string
    {
        return self::encodeKey((int) $edge->published_at, $edge->id, $snapshot, $backward, $scope);
    }

    public static function encodeKey(int $time, int $id, int $snapshot, bool $backward, string $scope): string
    {
        return Crypt::encryptString(json_encode([
            $scope, $time, $id, $snapshot, $backward,
        ], JSON_THROW_ON_ERROR));
    }

    public static function decode(string $token, string $scope): ?self
    {
        if ($token === '' || strlen($token) > 1024) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (!is_array($data) || !array_is_list($data) || count($data) !== 5 ||
            $data[0] !== $scope || !is_int($data[1]) || !is_int($data[2]) ||
            !is_int($data[3]) || !is_bool($data[4])) {
            return null;
        }

        return new self($data[1], $data[2], $data[3], $data[4]);
    }
}
