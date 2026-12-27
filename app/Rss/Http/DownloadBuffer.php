<?php

namespace App\Rss\Http;

use App\Rss\FeedFetchException;
use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

final class DownloadBuffer implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;
    public bool $overflow = false;

    public function __construct(StreamInterface $stream, private int $limit)
    {
        $this->stream = $stream;
    }

    public function write($string): int
    {
        if (strlen($string) > $this->limit - $this->tell()) {
            $this->overflow = true;
            throw new FeedFetchException('too_large', 'Feed exceeds the configured byte limit.');
        }

        return $this->stream->write($string);
    }
}
