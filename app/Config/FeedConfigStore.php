<?php

namespace App\Config;

use RuntimeException;

class FeedConfigStore
{
    public function read(): RssConfig
    {
        $config = new RssConfig();
        $config->parseFromString($this->contents());

        return $config;
    }

    private function contents(): string
    {
        $path = (string) config('app.config_file');

        if (!file_exists($path)) {
            return '';
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Unable to read feed configuration.');
        }

        return $contents;
    }

    public function modify(callable $callback): void
    {
        $path = (string) config('app.config_file');
        $lock = fopen($path . '.lock', 'c');

        if (!$lock) {
            throw new RuntimeException('Unable to lock feed configuration.');
        }

        $temporary = null;

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire configuration lock.');
            }

            $current = $this->contents();
            $updated = $callback($current);
            if ($updated === $current) {
                return;
            }

            $temporary = tempnam(dirname($path), '.feeds-');

            if ($temporary === false) {
                throw new RuntimeException('Unable to create temporary file.');
            }

            if (file_put_contents($temporary, $updated) !== strlen($updated)) {
                throw new RuntimeException('Unable to write feed configuration.');
            }

            if (!rename($temporary, $path)) {
                throw new RuntimeException('Unable to replace feed configuration.');
            }

            $temporary = null;
        } finally {
            if ($temporary && file_exists($temporary)) {
                unlink($temporary);
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
