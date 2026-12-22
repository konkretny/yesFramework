<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * Sends PHP errors and error_log() messages to a file of this application
 *
 * Without it they go wherever the hosting decides, sometimes to a file visitors can open.
 */
class ErrorLog
{
    /**
     * @param int $maxBytes Above this size the file becomes "<name>.1" (replacing the previous one)
     * @return bool Whether the file is in use; if not, the server's own settings stay
     */
    public static function start(string $path, int $maxBytes = 5_000_000): bool
    {
        if (trim($path) === '') {
            return false;
        }
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            return false;
        }
        if (is_file($path) ? !is_writable($path) : !is_writable($directory)) {
            return false;
        }
        if (is_file($path) && (int)@filesize($path) > $maxBytes) {
            @rename($path, $path . '.1');
        }
        ini_set('log_errors', '1');
        return ini_set('error_log', $path) !== false;
    }
}
