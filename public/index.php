<?php

declare(strict_types=1);
/*
Author: Marcin Romanowicz
URL: https://yesframework.com/
License: MIT
Version 4.1.0
*/

//check PHP Version
if (PHP_VERSION_ID < 80400) {
    echo 'Your version of PHP is ' . phpversion() . '. Required min. 8.4.0';
    exit;
}

// error handler function
function yesErrorHandler($errno, $errstr, $errfile, $errline)
{
    if (!(error_reporting() & $errno)) {
        return;
    }

    switch ($errno) {
        case E_USER_ERROR:
            echo "<b>My ERROR</b> [$errno] $errstr<br />\n";
            echo "  Fatal error on line $errline in file $errfile";
            echo ", PHP " . PHP_VERSION . " (" . PHP_OS . ")<br />\n";
            echo "Aborting...<br />\n";
            exit(1);
            break;

        case E_USER_WARNING:
            echo "<b>My WARNING</b> [$errno] $errstr<br />\n";
            break;

        case E_USER_NOTICE:
            echo "<b>My NOTICE</b> [$errno] $errstr<br />\n";
            break;

        default:
            echo "Unknown error type: [$errno] $errstr<br />\n";
            break;
    }

    /* Don't execute PHP internal error handler */
    return true;
}
//set_error_handler("yesErrorHandler");


//autoload composer
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once(__DIR__ . '/../vendor/autoload.php');
}

//global helpers e(), csrf_field() — normally loaded by Composer, kept here in case autoload was not regenerated
require_once(__DIR__ . '/../src/yesFramework/Core/helpers.php');

//load dotenv
use yesFramework\Core\Classes\DotEnv;
DotEnv::load(__DIR__ . '/../.env');

//load config
require_once(__DIR__ . '/../src/yesFramework/Core/config.php');

// Import framework classes
use yesFramework\Core\Classes\Db;
use yesFramework\Core\Classes\DatabaseType;
use yesFramework\Core\Classes\Router;
use yesFramework\Core\Classes\Csrf;
use yesFramework\Core\Classes\SecurityHeaders;
use yesFramework\Core\Classes\Session;
use yesFramework\Core\Middleware\CsrfMiddleware;
use yesFramework\Core\Exceptions\HttpException;
use yesFramework\Core\Exceptions\MethodNotAllowedException;
use yesFramework\Core\Exceptions\NotFoundException;
use yesFramework\Core\Exceptions\DatabaseException;
use yesFramework\App\Controllers\WelcomeController;

// Global exception handler — catches all unhandled exceptions
set_exception_handler(function (\Throwable $e) {
    $statusCode = ($e instanceof HttpException) ? $e->getStatusCode() : 500;
    http_response_code($statusCode);
    if ($e instanceof MethodNotAllowedException) {
        header('Allow: ' . implode(', ', $e->getAllowedMethods()));
    }

    if (APP_DEBUG) {
        echo "<h1>{$statusCode} — " . htmlspecialchars(get_class($e)) . "</h1>";
        echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    } else {
        if ($statusCode >= 500) {
            error_log((string)$e);
        }
        echo "<h1>{$statusCode}</h1>";
        echo "<p>An error occurred. Please try again later.</p>";
    }
});

// Security headers for every response (nosniff, clickjacking protection, referrer policy)
SecurityHeaders::send();

//start session — HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode (see Session::options())
Session::start();

//PDO connect & DB Class setup
$dbInstance = null;
if (strlen(DBNAME) > 0 || strlen(DB_SQLITE_FILE_PATH) > 0) {
    $port_nr = (PORT !== '') ? ';port=' . PORT : '';

    try {
        if (DBTYPE === DatabaseType::SQLite) {
            $pdo = new \PDO(DBTYPE->dsnPrefix() . DB_SQLITE_FILE_PATH);
        } else {
            // Charset goes in the DSN (MySQL only): no driver-specific constant needed,
            // so PostgreSQL works without pdo_mysql and nothing is deprecated in PHP 8.5+
            $charset = (DBTYPE === DatabaseType::MySQL) ? ';charset=utf8mb4' : '';
            $pdo = new \PDO(
                DBTYPE->dsnPrefix() . 'host=' . HOST . $port_nr . ';dbname=' . DBNAME . $charset,
                DBUSER,
                DBPASS,
                [\PDO::ATTR_EMULATE_PREPARES => false]
            );
            if (strlen(PGSQLSCHEMA) > 0) {
                // Schema names cannot be bound as parameters: allow only plain identifiers, comma separated
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_$]*(\s*,\s*[A-Za-z_][A-Za-z0-9_$]*)*$/', PGSQLSCHEMA) !== 1) {
                    throw new DatabaseException('Invalid DB_PGSQL_SCHEMA value');
                }
                $pdo->exec('SET search_path TO ' . PGSQLSCHEMA);
            }
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $dbInstance = new Db($pdo, DBTYPE);

    } catch (\PDOException $e) {
        throw new DatabaseException('Database connection failed: ' . $e->getMessage(), 500, $e);
    }
}

//AntiCSRF — make sure the session has a token (random_bytes based)
Csrf::token();

// Initialize Router
$router = new Router($dbInstance);

// Reject POST/PUT/PATCH/DELETE without a valid CSRF token (see Csrf::field())
$router->addMiddleware(CsrfMiddleware::class);

// Automatically scan controllers for #[Route] attributes
$router->scanControllers(__DIR__ . '/../src/yesFramework/App/Controllers');

// Resolve the request
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$router->resolve($requestMethod, $requestUri);
