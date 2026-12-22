<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\Cache;
use yesFramework\Core\Classes\ErrorLog;
use yesFramework\Core\Classes\RateLimiter;
use yesFramework\Core\Exceptions\FrameworkException;

/**
 * Cache, RateLimiter and ErrorLog: everything the framework writes to the disk
 */
class StorageTest extends TestCase
{
    private const SECRET = 'test-secret-test-secret-test-secret-1234';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/yf-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    private function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $item) {
                $this->remove($path . '/' . $item);
            }
            rmdir($path);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    public function testCacheStoresAndReturnsValues(): void
    {
        $cache = new Cache($this->dir . '/a/b');
        $value = ['name' => 'Kraków ✈', 'wind' => 4.0, 'gust' => null, 'list' => [1, '1', true]];
        $this->assertTrue($cache->set('metar.EPKK', $value, 60));
        $this->assertSame($value, $cache->get('metar.EPKK'));
        $this->assertSame('none', $cache->get('metar.EPWA', 'none'));
        $cache->delete('metar.EPKK');
        $this->assertNull($cache->get('metar.EPKK'));
    }

    public function testCacheKeysCannotLeaveTheDirectory(): void
    {
        $cache = new Cache($this->dir . '/cache');
        $cache->set('../../escaped', 'x', 60);
        $this->assertSame('x', $cache->get('../../escaped'));
        $this->assertSame(['cache'], array_values(array_diff(scandir($this->dir) ?: [], ['.', '..'])));
    }

    public function testExpiredAndDamagedEntriesAreIgnoredAndPruned(): void
    {
        $cache = new Cache($this->dir);
        $cache->set('fresh', 1, 60);
        $cache->set('old', 1, 60);
        $old = $this->dir . '/' . hash('sha256', 'old') . '.json';
        file_put_contents($old, json_encode(['key' => 'old', 'expires' => time() - 1, 'value' => 1]));
        file_put_contents($this->dir . '/' . hash('sha256', 'bad') . '.json', '{"key":"bad","expi');
        $this->assertNull($cache->get('old'));
        $this->assertNull($cache->get('bad'));
        $this->assertSame(2, $cache->prune());
        $this->assertSame(1, $cache->get('fresh'));
    }

    public function testRememberCallsTheSourceOnceAndDoesNotStoreFailures(): void
    {
        $cache = new Cache($this->dir);
        $calls = 0;
        $source = function () use (&$calls) {
            $calls++;
            return $calls === 1 ? null : false;
        };
        $this->assertNull($cache->remember('k', 60, $source));
        $this->assertFalse($cache->remember('k', 60, $source));
        $this->assertFalse($cache->remember('k', 60, $source));
        $this->assertSame(2, $calls);
    }

    public function testCacheWorksWithoutADisk(): void
    {
        file_put_contents($this->dir, 'a file, not a directory');
        $cache = new Cache($this->dir . '/cache');
        $this->assertFalse($cache->set('k', 1, 60));
        $this->assertSame(7, $cache->remember('k', 60, fn() => 7));
    }

    public function testCacheRefusesNonPositiveTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Cache($this->dir))->set('k', 1, 0);
    }

    public function testLimiterCountsEachPersonAndActionSeparately(): void
    {
        $limiter = new RateLimiter($this->dir, self::SECRET);
        $this->assertTrue($limiter->hit('contact', '203.0.113.5', 2, 60));
        $this->assertTrue($limiter->hit('contact', '203.0.113.5', 2, 60));
        $this->assertFalse($limiter->hit('contact', '203.0.113.5', 2, 60));
        $this->assertTrue($limiter->hit('contact', '203.0.113.6', 2, 60));
        $this->assertTrue($limiter->hit('weather', '203.0.113.5', 2, 60));
        // "ab" + "c" is not "a" + "bc"
        $this->assertTrue($limiter->hit('ab', 'c', 1, 60));
        $this->assertTrue($limiter->hit('a', 'bc', 1, 60));
    }

    public function testLimiterFreesAttemptsWhenThePeriodPasses(): void
    {
        $limiter = new RateLimiter($this->dir, self::SECRET);
        $this->assertTrue($limiter->hit('x', 'me', 1, 1));
        $this->assertFalse($limiter->hit('x', 'me', 1, 1));
        usleep(1_100_000);
        $this->assertTrue($limiter->hit('x', 'me', 1, 1));
    }

    public function testLimiterNeverWritesTheAddress(): void
    {
        (new RateLimiter($this->dir, self::SECRET))->hit('x', '203.0.113.5', 5, 60);
        $files = glob($this->dir . '/*') ?: [];
        $this->assertCount(1, $files);
        $this->assertStringNotContainsString('203.0.113.5', $files[0] . file_get_contents($files[0]));
        $this->assertStringNotContainsString(hash('sha256', '203.0.113.5'), $files[0]);
    }

    public function testLimiterPrunesOldCounters(): void
    {
        $limiter = new RateLimiter($this->dir, self::SECRET);
        $limiter->hit('x', 'old', 5, 60);
        touch((glob($this->dir . '/*') ?: [''])[0], time() - 90000);
        clearstatcache();
        $this->assertSame(1, $limiter->prune());
    }

    public function testLimiterNeedsASecret(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RateLimiter($this->dir, 'short');
    }

    public function testLimiterFailsLoudlyWithoutADisk(): void
    {
        file_put_contents($this->dir, 'a file, not a directory');
        $this->expectException(FrameworkException::class);
        (new RateLimiter($this->dir . '/limits', self::SECRET))->hit('x', 'me', 5, 60);
    }

    public function testErrorLogWritesToItsFileAndRotates(): void
    {
        $before = (string)ini_get('error_log');
        $path = $this->dir . '/log/error.log';
        try {
            $this->assertTrue(ErrorLog::start($path, 50));
            error_log('first message, long enough to pass the limit of fifty bytes');
            clearstatcache();
            $this->assertTrue(ErrorLog::start($path, 50));
            error_log('second message');
            $this->assertStringContainsString('first message', (string)file_get_contents($path . '.1'));
            $this->assertStringContainsString('second message', (string)file_get_contents($path));
            $this->assertStringNotContainsString('first message', (string)file_get_contents($path));
            $this->assertFalse(ErrorLog::start($path . '/not/possible.log'));
            $this->assertFalse(ErrorLog::start(''));
        } finally {
            ini_set('error_log', $before);
        }
    }
}
