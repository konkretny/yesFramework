<?php

declare(strict_types=1);

use yesFramework\Core\Classes\DatabaseType;
use yesFramework\Core\Classes\ErrorLog;

// Environment variables are now used for configuration.
// Default fallback values are provided if the `.env` file is missing.

define("URL", $_ENV['APP_URL'] ?? "http://yoururladress");
define("LANGUAGE", $_ENV['APP_LANG'] ?? "en_EN");

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Europe/Warsaw');

define("MAIN_EMAIL", $_ENV['MAIN_EMAIL'] ?? "Your e-mail adress");
define("NAME", $_ENV['APP_NAME'] ?? "Name your website");

// Fail safe: without an explicit APP_ENV=development the app runs in production mode,
// so a missing or incomplete .env never exposes error details to visitors.
define("APP_ENV", $_ENV['APP_ENV'] ?? 'production');
define("APP_DEBUG", APP_ENV === 'development');

error_reporting(E_ALL);
if (APP_DEBUG) {
    ini_set('display_errors', '1');
} else {
    // Hide errors from visitors but keep logging them
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    // Call arguments (passwords, tokens) do not belong in the log
    ini_set('zend.exception_ignore_args', '1');
}

// Database configuration — uses DatabaseType enum instead of magic numbers
define("DBTYPE", DatabaseType::from((int)($_ENV['DB_TYPE'] ?? 0)));
define("PGSQLSCHEMA", $_ENV['DB_PGSQL_SCHEMA'] ?? "");

define("HOST", $_ENV['DB_HOST'] ?? "");
define("DBNAME", $_ENV['DB_NAME'] ?? "");
define("PORT", $_ENV['DB_PORT'] ?? "");
define("DBUSER", $_ENV['DB_USER'] ?? "");
define("DBPASS", $_ENV['DB_PASS'] ?? "");

define("DB_SQLITE_FILE_PATH", $_ENV['DB_SQLITE_PATH'] ?? "");

// Files written by the application. Keep this folder outside public/.
define("STORAGE_PATH", rtrim(($_ENV['STORAGE_PATH'] ?? '') ?: dirname(__DIR__, 3) . '/var', '/\\'));
define("CACHE_PATH", STORAGE_PATH . '/cache');
define("RATE_LIMIT_PATH", STORAGE_PATH . '/limits');

// Random text for hashes, at least 32 characters. Needed by RateLimiter.
define("APP_SECRET", $_ENV['APP_SECRET'] ?? "");

ErrorLog::start(STORAGE_PATH . '/log/error.log');
