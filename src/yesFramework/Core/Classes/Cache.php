<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * Simple file cache, e.g. for answers from other websites
 *
 *   $cache = new Cache(CACHE_PATH);
 *   $weather = $cache->remember('metar.EPWA', 300, fn() => $this->fetchMetar('EPWA'));
 *
 * Values are stored as JSON, never with serialize(): a changed cache file cannot create PHP objects.
 * So only store what JSON can hold (scalars, null and arrays); objects come back as arrays.
 * A cache that cannot be written only makes the site slower: it never throws because of the disk.
 */
class Cache
{
    private string $directory;

    public function __construct(string $directory)
    {
        if (trim($directory) === '') {
            throw new \InvalidArgumentException('Cache directory is not set');
        }
        $this->directory = rtrim($directory, '/\\');
    }

    /**
     * Stored value, or $default when there is none or it has expired
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);
        return $entry === null ? $default : $entry['value'];
    }

    /**
     * @param int $seconds How long the value stays valid
     * @return bool Whether the value was stored
     *
     * @throws \InvalidArgumentException When the time is not positive
     */
    public function set(string $key, mixed $value, int $seconds): bool
    {
        if ($seconds < 1) {
            throw new \InvalidArgumentException('Cache time must be at least 1 second');
        }
        $json = json_encode(
            ['key' => $key, 'expires' => time() + $seconds, 'value' => $value],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($json === false || !$this->prepareDirectory()) {
            return false;
        }

        // Write to a temporary file and rename it, so another request never reads half of the data
        $temporary = @tempnam($this->directory, 'tmp');
        if ($temporary === false) {
            return false;
        }
        if (@file_put_contents($temporary, $json) !== strlen($json) || !@rename($temporary, $this->path($key))) {
            @unlink($temporary);
            return false;
        }
        return true;
    }

    /**
     * Stored value, or the result of $callback, which is then stored.
     * null means "no answer" (for example the other website is down) and is not stored.
     */
    public function remember(string $key, int $seconds, callable $callback): mixed
    {
        $entry = $this->read($key);
        if ($entry !== null) {
            return $entry['value'];
        }
        $value = $callback();
        if ($value !== null) {
            $this->set($key, $value, $seconds);
        }
        return $value;
    }

    public function delete(string $key): void
    {
        @unlink($this->path($key));
    }

    /**
     * Delete expired entries. Call it from time to time: expired files do not disappear on their own.
     *
     * @return int Number of deleted files
     */
    public function prune(): int
    {
        $deleted = 0;
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            $entry = json_decode((string)@file_get_contents($file), true);
            if ((!is_array($entry) || ($entry['expires'] ?? 0) <= time()) && @unlink($file)) {
                $deleted++;
            }
        }
        // Leftovers of interrupted writes
        foreach (glob($this->directory . '/tmp*') ?: [] as $file) {
            if ((int)@filemtime($file) < time() - 3600 && @unlink($file)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * @return array{key: string, expires: int, value: mixed}|null
     */
    private function read(string $key): ?array
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }
        $entry = json_decode((string)@file_get_contents($path), true);
        if (!is_array($entry) || !array_key_exists('value', $entry) || ($entry['key'] ?? null) !== $key) {
            return null;
        }
        return ($entry['expires'] ?? 0) > time() ? $entry : null;
    }

    private function path(string $key): string
    {
        // The hash makes any key a safe file name (no "../")
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }

    private function prepareDirectory(): bool
    {
        return is_dir($this->directory) || @mkdir($this->directory, 0700, true) || is_dir($this->directory);
    }
}
