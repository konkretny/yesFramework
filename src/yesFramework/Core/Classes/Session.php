<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * Session start with safe cookie settings, independent of php.ini
 */
class Session
{
    /**
     * Options passed to session_start()
     *
     * @return array<string, bool|string>
     */
    public static function options(bool $https): array
    {
        return [
            'cookie_httponly' => true,     // JavaScript cannot read the session cookie (limits XSS damage)
            'cookie_secure' => $https,     // sent only over HTTPS when the site uses it
            'cookie_samesite' => 'Lax',    // not sent with cross-site POSTs (second line of CSRF defence)
            'cookie_path' => '/',
            'use_strict_mode' => true,     // reject session IDs the server did not create (session fixation)
        ];
    }

    /**
     * Whether the current request (or the configured APP_URL) uses HTTPS
     */
    public static function isHttps(): bool
    {
        $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        // Behind a proxy that terminates TLS the request looks like HTTP, so trust the configured URL
        return defined('URL') && str_starts_with(strtolower((string)constant('URL')), 'https://');
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start(self::options(self::isHttps()));
        }
    }

    /**
     * Call after login, logout or a change of privileges: new session ID and new CSRF token
     */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        Csrf::regenerate();
    }
}
