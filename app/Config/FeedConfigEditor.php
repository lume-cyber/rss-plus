<?php

namespace App\Config;

use InvalidArgumentException;

class FeedConfigEditor
{
    public function __construct(
        private FeedConfigStore $store
    ) {
    }

    public function save(
        string $url,
        string $name,
        array $tags = [],
        string $color = '',
        bool $hidden = false,
        ?string $originalUrl = null
    ): void {
        $url = trim($url);
        $name = trim($name);

        if (
            !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null
        ) {
            throw new InvalidArgumentException('Invalid feed URL.');
        }

        if ($name === '' || preg_match('/[\x00-\x1f\x7f\[\]]/', $name)) {
            throw new InvalidArgumentException('Invalid feed name.');
        }

        foreach ($tags as $tag) {
            if (!is_string($tag) || !preg_match('/^#[^\s#]+$/uD', $tag)) {
                throw new InvalidArgumentException('Invalid feed tag.');
            }
        }

        if ($color !== '' && !preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $color)) {
            throw new InvalidArgumentException('Invalid feed color.');
        }

        $config = new RssConfig();
        $config->addFeed($url, $name, $tags, $color, $hidden);
        $replacement = $config->toString();

        $this->store->modify(function (string $contents) use (
            $url, $originalUrl, $replacement
        ): string {
            $config = new RssConfig();
            $config->parseFromString($contents);

            if (
                $url !== $originalUrl
                && in_array($url, $config->getFeedUrls(), true)
            ) {
                throw new InvalidArgumentException('Feed already exists.');
            }

            if ($originalUrl === null) {
                $contents = rtrim($contents, "\r\n");
                return ($contents === '' ? '' : $contents . "\n")
                    . $replacement . "\n";
            }

            return $this->replaceLine($contents, $originalUrl, $replacement);
        });
    }

    public function remove(string $url): void
    {
        $this->store->modify(
            fn (string $contents) => $this->replaceLine($contents, $url, null)
        );
    }

    private function replaceLine(
        string $contents,
        string $url,
        ?string $replacement
    ): string {
        $result = [];
        $found = false;

        foreach (explode("\n", $contents) as $line) {
            $config = new RssConfig();
            $config->parseFromString($line);

            if (in_array($url, $config->getFeedUrls(), true)) {
                if (!$found && $replacement !== null) {
                    $result[] = $replacement;
                }

                $found = true;
                continue;
            }

            $result[] = $line;
        }

        if (!$found) {
            throw new InvalidArgumentException('Feed not found.');
        }

        return implode("\n", $result);
    }
}
