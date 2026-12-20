<?php

declare(strict_types=1);

namespace yesFramework\Core\Middleware;

use yesFramework\Core\Classes\Csrf;
use yesFramework\Core\Classes\MiddlewareInterface;
use yesFramework\Core\Exceptions\HttpException;

/**
 * Rejects state-changing requests (POST, PUT, PATCH, DELETE) without a valid CSRF token.
 * Safe methods (GET, HEAD, OPTIONS) pass through.
 *
 * Registered globally in public/index.php.
 */
class CsrfMiddleware implements MiddlewareInterface
{
    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(callable $next): void
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if (in_array($method, self::PROTECTED_METHODS, true) && !Csrf::validate(Csrf::fromRequest())) {
            throw new HttpException('Invalid or missing CSRF token', 403);
        }

        $next();
    }
}
