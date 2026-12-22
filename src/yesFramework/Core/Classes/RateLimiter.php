<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

use yesFramework\Core\Exceptions\FrameworkException;

/**
 * Limits how often someone can do something, e.g. 60 requests per minute from one address
 *
 *   $limiter = new RateLimiter(RATE_LIMIT_PATH, APP_SECRET);
 *   if (!$limiter->hit('weather', Http::getIP(), 60, 60)) {
 *       throw new HttpException('Too many requests', 429);
 *   }
 *
 * The address itself is never written to the disk, only its HMAC made with the secret.
 * Unlike the cache, a limiter that cannot write throws: a limit that silently stops working is worse.
 */
class RateLimiter
{
    private const MAX_WINDOW = 86400;

    private string $directory;

    /**
     * @param string $secret Random text, at least 32 characters. Without it a list of all IP addresses
     *                       would be enough to read the addresses back from the hashes.
     */
    public function __construct(string $directory, private string $secret)
    {
        if (trim($directory) === '') {
            throw new \InvalidArgumentException('Rate limiter directory is not set');
        }
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('Rate limiter needs a secret of at least 32 characters (APP_SECRET)');
        }
        $this->directory = rtrim($directory, '/\\');
    }

    /**
     * Count one attempt
     *
     * @param string $action What is limited, e.g. 'contact'
     * @param string $who Who is limited, e.g. an IP address or a user ID
     * @param int $limit Allowed attempts in any period of $seconds
     * @return bool true when allowed; refused attempts are not counted
     */
    public function hit(string $action, string $who, int $limit, int $seconds): bool
    {
        if ($limit < 1 || $seconds < 1 || $seconds > self::MAX_WINDOW) {
            throw new \InvalidArgumentException('Limit must be positive and the period between 1 second and 1 day');
        }
        if (random_int(1, 100) === 1) {
            $this->prune();
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new FrameworkException('Rate limiter cannot create its directory');
        }

        $file = @fopen($this->directory . '/' . $this->id($action, $who) . '.limit', 'c+');
        // The lock makes simultaneous requests wait for each other, so none slips past the limit
        if ($file === false || !flock($file, LOCK_EX)) {
            throw new FrameworkException('Rate limiter cannot open its file');
        }
        try {
            $now = microtime(true);
            $times = json_decode((string)stream_get_contents($file), true);
            $times = array_values(array_filter(
                is_array($times) ? $times : [],
                fn($time) => is_numeric($time) && $time > $now - $seconds && $time <= $now
            ));
            if (count($times) >= $limit) {
                return false;
            }
            $times[] = $now;
            $json = (string)json_encode($times);
            if (!ftruncate($file, 0) || !rewind($file) || fwrite($file, $json) !== strlen($json)) {
                throw new FrameworkException('Rate limiter cannot write its file');
            }
            return true;
        } finally {
            fflush($file);
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /**
     * Delete counters not used for over a day. Called automatically from time to time.
     *
     * @return int Number of deleted files
     */
    public function prune(): int
    {
        $deleted = 0;
        foreach (glob($this->directory . '/*.limit') ?: [] as $file) {
            if ((int)@filemtime($file) < time() - self::MAX_WINDOW && @unlink($file)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function id(string $action, string $who): string
    {
        return hash_hmac('sha256', strlen($action) . ':' . $action . $who, $this->secret);
    }
}
