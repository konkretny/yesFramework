<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

use yesFramework\Core\Exceptions\MethodNotAllowedException;
use yesFramework\Core\Exceptions\NotFoundException;
use yesFramework\Core\Middleware\CsrfMiddleware;
use yesFramework\Core\Attributes\Route;

/**
 * Router with dynamic route parameters and middleware support
 *
 * Supports:
 * - Static routes: /about, /contact
 * - Dynamic parameters: /user/{id}, /post/{slug}/comments
 * - HTTP methods: GET, POST, PUT, DELETE, PATCH
 * - Global and per-route middleware
 */
class Router
{
    private array $routes = [];

    /** @var string[] Global middleware class names */
    private array $globalMiddleware = [];

    private ?Db $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db;
    }

    public function get(string $path, callable|array $handler): self
    {
        return $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): self
    {
        return $this->addRoute('POST', $path, $handler);
    }

    public function put(string $path, callable|array $handler): self
    {
        return $this->addRoute('PUT', $path, $handler);
    }

    public function delete(string $path, callable|array $handler): self
    {
        return $this->addRoute('DELETE', $path, $handler);
    }

    public function patch(string $path, callable|array $handler): self
    {
        return $this->addRoute('PATCH', $path, $handler);
    }

    /**
     * Automatically register routes from PHP 8 Attributes in controllers
     * 
     * @param string $directory Path to the controllers directory
     * @param string $namespace Base namespace for the controllers
     */
    public function scanControllers(string $directory, string $namespace = 'yesFramework\\App\\Controllers\\'): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $files = array_diff(scandir($directory), ['.', '..']);

        foreach ($files as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
                continue;
            }

            $className = $namespace . basename($file, '.php');

            if (!class_exists($className)) {
                continue;
            }

            $reflectionClass = new \ReflectionClass($className);

            foreach ($reflectionClass->getMethods() as $method) {
                $attributes = $method->getAttributes(Route::class);

                foreach ($attributes as $attribute) {
                    /** @var Route $route */
                    $route = $attribute->newInstance();
                    
                    $this->addRoute(
                        strtoupper($route->method), 
                        $route->path, 
                        [$className, $method->getName()]
                    );
                    foreach ($route->middleware as $middlewareClass) {
                        $this->middleware($middlewareClass);
                    }
                    if (!$route->csrf) {
                        $this->withoutCsrf();
                    }
                }
            }
        }
    }

    /**
     * Add global middleware (applied to all routes)
     *
     * @param string $middlewareClass Fully qualified class name implementing MiddlewareInterface
     */
    public function addMiddleware(string $middlewareClass): self
    {
        $this->globalMiddleware[] = $middlewareClass;
        return $this;
    }

    /**
     * Add per-route middleware to the last registered route
     *
     * @param string $middlewareClass Fully qualified class name implementing MiddlewareInterface
     */
    public function middleware(string $middlewareClass): self
    {
        $lastIndex = array_key_last($this->routes);
        if ($lastIndex !== null) {
            $this->routes[$lastIndex]['middleware'][] = $middlewareClass;
        }
        return $this;
    }

    /**
     * Turn off the CSRF check for the last registered route (see the $csrf option of #[Route])
     */
    public function withoutCsrf(): self
    {
        $lastIndex = array_key_last($this->routes);
        if ($lastIndex !== null) {
            $this->routes[$lastIndex]['csrf'] = false;
        }
        return $this;
    }

    private function addRoute(string $method, string $path, callable|array $handler): self
    {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'handler' => $handler,
            'middleware' => [],
            'csrf' => true,
            'pattern' => $this->compilePattern($path),
            'paramNames' => $this->extractParamNames($path),
        ];
        return $this;
    }

    /**
     * Convert route path like /user/{id}/post/{slug} to a regex pattern
     */
    private function compilePattern(string $path): string
    {
        // Replace {param} with named capture groups; everything else is literal text ("." is just a dot)
        $pattern = '';
        foreach (preg_split('/(\{\w+\})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            $pattern .= preg_match('/^\{(\w+)\}$/', $part, $name) === 1
                ? '(?P<' . $name[1] . '>[^/]+)'
                : preg_quote($part, '#');
        }
        return '#^' . $pattern . '$#D';
    }

    /**
     * Extract parameter names from route path
     *
     * @return string[]
     */
    private function extractParamNames(string $path): array
    {
        preg_match_all('/\{(\w+)\}/', $path, $matches);
        return $matches[1];
    }

    /**
     * Resolve the current request against registered routes
     *
     * Parameters are URL-decoded ("Krak%C3%B3w" becomes "Kraków"), so a value may contain any character,
     * also "/": validate it before using it in a file path or another address.
     * HEAD uses the GET route.
     *
     * @throws NotFoundException When no matching route is found
     * @throws MethodNotAllowedException When the address exists for other methods only
     */
    public function resolve(string $requestMethod, string $requestUri): void
    {
        // Strip query string
        if (false !== $pos = strpos($requestUri, '?')) {
            $requestUri = substr($requestUri, 0, $pos);
        }

        // Basic normalization
        if ($requestUri !== '/') {
            $requestUri = rtrim($requestUri, '/');
        }

        $requestUri = $requestUri ?: '/';

        $wantedMethod = $requestMethod;
        if ($requestMethod === 'HEAD' && !in_array('HEAD', array_column($this->routes, 'method'), true)) {
            $wantedMethod = 'GET';
        }
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $requestUri, $matches)) {
                if ($route['method'] !== $wantedMethod) {
                    $allowedMethods[] = $route['method'];
                    continue;
                }

                // Extract named parameters
                $params = [];
                foreach ($route['paramNames'] as $name) {
                    $params[$name] = $this->decodeParam($matches[$name] ?? '');
                }

                // Build middleware pipeline (global + route-specific)
                $globalMiddleware = $route['csrf']
                    ? $this->globalMiddleware
                    : array_diff($this->globalMiddleware, [CsrfMiddleware::class]);
                $allMiddleware = array_merge($globalMiddleware, $route['middleware']);

                // Execute handler through middleware pipeline
                $handler = fn() => $this->executeHandler($route['handler'], $params);
                $pipeline = $this->buildPipeline($allMiddleware, $handler);
                $pipeline();

                return;
            }
        }

        if ($allowedMethods !== []) {
            if (in_array('GET', $allowedMethods, true)) {
                $allowedMethods[] = 'HEAD';
            }
            throw new MethodNotAllowedException(array_values(array_unique($allowedMethods)));
        }

        // 404 Not Found
        throw new NotFoundException("Route not found: {$requestMethod} {$requestUri}");
    }

    /**
     * @throws NotFoundException When the decoded value is not valid text
     */
    private function decodeParam(string $value): string
    {
        $value = rawurldecode($value);
        if (str_contains($value, "\0") || preg_match('//u', $value) !== 1) {
            throw new NotFoundException('Invalid characters in the address');
        }
        return $value;
    }

    /**
     * Execute a route handler (callable or controller method)
     *
     * @param callable|array $handler
     * @param array<string, string|null> $params Route parameters
     */
    private function executeHandler(callable|array $handler, array $params): void
    {
        if (is_array($handler)) {
            // Controller instantiation with basic DI
            $controllerClass = $handler[0];
            $methodName = $handler[1];

            $controllerInstance = new $controllerClass($this->db);
            call_user_func_array([$controllerInstance, $methodName], $params);
        } else {
            call_user_func_array($handler, $params);
        }
    }

    /**
     * Build a middleware pipeline using the chain of responsibility pattern
     *
     * @param string[] $middlewareClasses
     * @param callable $handler The final handler to call
     * @return callable
     */
    private function buildPipeline(array $middlewareClasses, callable $handler): callable
    {
        $pipeline = $handler;

        // Wrap handlers from inside out
        foreach (array_reverse($middlewareClasses) as $middlewareClass) {
            $next = $pipeline;
            $pipeline = function () use ($middlewareClass, $next) {
                /** @var MiddlewareInterface $middleware */
                $middleware = new $middlewareClass();
                $middleware->handle($next);
            };
        }

        return $pipeline;
    }
}
