<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * Default security headers, sent for every response from public/index.php
 *
 * HSTS (Strict-Transport-Security) is left to the web server: enable it there
 * once the whole site works over HTTPS, because browsers remember it for a long time.
 */
class SecurityHeaders
{
    /**
     * @return string[]
     */
    public static function list(): array
    {
        return [
            'X-Content-Type-Options: nosniff',
            'X-Frame-Options: SAMEORIGIN',
            "Content-Security-Policy: frame-ancestors 'self'",
            'Referrer-Policy: strict-origin-when-cross-origin',
        ];
    }

    public static function send(): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        foreach (self::list() as $header) {
            header($header);
        }
    }
}
