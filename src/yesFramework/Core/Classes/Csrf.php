<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * CSRF token handling
 *
 * One token per session, stored in $_SESSION['csrf'].
 * Put Csrf::field() inside every form that changes data; CsrfMiddleware checks it.
 * AJAX requests can send the token in the X-CSRF-Token header instead.
 */
class Csrf
{
    public const SESSION_KEY = 'csrf';
    public const FIELD_NAME = '_csrf';
    public const HEADER_NAME = 'HTTP_X_CSRF_TOKEN';

    /**
     * Return the session token, creating it with a cryptographically secure generator if needed
     */
    public static function token(): string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }
        return $token;
    }

    /**
     * Check a submitted token against the session token (constant-time comparison)
     */
    public static function validate(mixed $submitted): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '' || !is_string($submitted) || $submitted === '') {
            return false;
        }
        return hash_equals($expected, $submitted);
    }

    /**
     * Token sent with the current request: form field first, then the X-CSRF-Token header
     */
    public static function fromRequest(): mixed
    {
        return $_POST[self::FIELD_NAME] ?? $_SERVER[self::HEADER_NAME] ?? null;
    }

    /**
     * Hidden form field with the token, ready to echo inside a <form>
     */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="'
            . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '" />';
    }

    /**
     * Replace the token, e.g. after login or logout
     */
    public static function regenerate(): string
    {
        unset($_SESSION[self::SESSION_KEY]);
        return self::token();
    }
}
