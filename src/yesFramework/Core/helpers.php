<?php

declare(strict_types=1);

/*
 * Global helper functions, loaded by Composer ("autoload.files" in composer.json)
 * and by public/index.php as a fallback.
 */

use yesFramework\Core\Classes\Csrf;
use yesFramework\Core\Classes\View;

if (!function_exists('e')) {
    /**
     * Escape a value for HTML output. Shortcut for View::e().
     */
    function e(string|int|float|bool|null|\Stringable $value): string
    {
        return View::e($value);
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Hidden CSRF field to put inside every <form method="post">. Shortcut for Csrf::field().
     */
    function csrf_field(): string
    {
        return Csrf::field();
    }
}
