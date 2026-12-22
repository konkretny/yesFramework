<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\Router;
use yesFramework\Core\Classes\Db;
use yesFramework\Core\Attributes\Route;
use yesFramework\Core\Exceptions\HttpException;
use yesFramework\Core\Exceptions\MethodNotAllowedException;
use yesFramework\Core\Exceptions\NotFoundException;
use yesFramework\Core\Middleware\CsrfMiddleware;

class RouterTest extends TestCase
{
    public function testRouterRegistersGetRoutes(): void
    {
        $router = new Router(null);
        $router->get('/test', function() { echo "Test"; });

        // Using reflection to inspect private routes array
        $reflection = new \ReflectionClass($router);
        $property = $reflection->getProperty('routes');
        $routes = $property->getValue($router);

        $this->assertCount(1, $routes);
        $this->assertEquals('GET', $routes[0]['method']);
        $this->assertEquals('/test', $routes[0]['path']);
    }

    public function testRouterRegistersPostRoutes(): void
    {
        $router = new Router(null);
        $router->post('/submit', function() { echo "Submit"; });

        $reflection = new \ReflectionClass($router);
        $property = $reflection->getProperty('routes');
        $routes = $property->getValue($router);

        $this->assertCount(1, $routes);
        $this->assertEquals('POST', $routes[0]['method']);
        $this->assertEquals('/submit', $routes[0]['path']);
    }

    public function testRouterRegistersPutAndDeleteRoutes(): void
    {
        $router = new Router(null);
        $router->put('/update', function() { echo "Update"; });
        $router->delete('/remove', function() { echo "Remove"; });

        $reflection = new \ReflectionClass($router);
        $property = $reflection->getProperty('routes');
        $routes = $property->getValue($router);

        $this->assertCount(2, $routes);
        $this->assertEquals('PUT', $routes[0]['method']);
        $this->assertEquals('DELETE', $routes[1]['method']);
    }

    public function testRouterResolvesStaticRoute(): void
    {
        $router = new Router(null);
        $called = false;
        $router->get('/hello', function() use (&$called) { $called = true; });

        ob_start();
        $router->resolve('GET', '/hello');
        ob_end_clean();

        $this->assertTrue($called);
    }

    public function testRouterResolvesRouteWithParameters(): void
    {
        $router = new Router(null);
        $capturedId = null;
        $router->get('/user/{id}', function(string $id) use (&$capturedId) {
            $capturedId = $id;
        });

        ob_start();
        $router->resolve('GET', '/user/42');
        ob_end_clean();

        $this->assertEquals('42', $capturedId);
    }

    public function testRouterResolvesRouteWithMultipleParameters(): void
    {
        $router = new Router(null);
        $capturedParams = [];
        $router->get('/post/{slug}/comment/{commentId}', function(string $slug, string $commentId) use (&$capturedParams) {
            $capturedParams = ['slug' => $slug, 'commentId' => $commentId];
        });

        ob_start();
        $router->resolve('GET', '/post/hello-world/comment/99');
        ob_end_clean();

        $this->assertEquals('hello-world', $capturedParams['slug']);
        $this->assertEquals('99', $capturedParams['commentId']);
    }

    public function testRouterThrowsNotFoundForUnknownRoute(): void
    {
        $this->expectException(NotFoundException::class);

        $router = new Router(null);
        $router->resolve('GET', '/nonexistent');
    }

    public function testRouterStripsQueryString(): void
    {
        $router = new Router(null);
        $called = false;
        $router->get('/search', function() use (&$called) { $called = true; });

        ob_start();
        $router->resolve('GET', '/search?q=test&page=1');
        ob_end_clean();

        $this->assertTrue($called);
    }

    private function resolved(Router $router, string $method, string $uri): string
    {
        ob_start();
        try {
            $router->resolve($method, $uri);
            return (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function testRouteTextIsLiteral(): void
    {
        $router = new Router(null);
        $router->get('/feed.xml', function () { echo 'feed'; });
        $router->get('/a+b/{id}', function (string $id) { echo $id; });
        $this->assertSame('feed', $this->resolved($router, 'GET', '/feed.xml'));
        $this->assertSame('7', $this->resolved($router, 'GET', '/a+b/7'));
        foreach (['/feedAxml', '/aab/7', "/feed.xml\n"] as $uri) {
            try {
                $this->resolved($router, 'GET', $uri);
                $this->fail('Matched ' . $uri);
            } catch (NotFoundException) {
            }
        }
    }

    public function testParametersAreDecoded(): void
    {
        $router = new Router(null);
        $router->get('/city/{name}', function (string $name) { echo $name; });
        $this->assertSame('Kraków', $this->resolved($router, 'GET', '/city/Krak%C3%B3w'));
        $this->assertSame('a+b c', $this->resolved($router, 'GET', '/city/a+b%20c'));
        $this->assertSame('a%2Fb', $this->resolved($router, 'GET', '/city/a%252Fb'));
        foreach (['/city/%00', '/city/%FF'] as $uri) {
            try {
                $this->resolved($router, 'GET', $uri);
                $this->fail('Accepted ' . $uri);
            } catch (NotFoundException) {
            }
        }
    }

    public function testWrongMethodGives405WithAllowedMethods(): void
    {
        $router = new Router(null);
        $router->get('/form', function () {});
        $router->post('/form', function () {});
        try {
            $router->resolve('DELETE', '/form');
            $this->fail('No exception');
        } catch (MethodNotAllowedException $e) {
            $this->assertSame(405, $e->getStatusCode());
            $this->assertSame(['GET', 'POST', 'HEAD'], $e->getAllowedMethods());
        }
    }

    public function testMethodOfALaterRouteStillWins(): void
    {
        $router = new Router(null);
        $router->get('/{page}', function () { echo 'page'; });
        $router->post('/send', function () { echo 'sent'; });
        $this->assertSame('sent', $this->resolved($router, 'POST', '/send'));
    }

    public function testHeadUsesTheGetRoute(): void
    {
        $router = new Router(null);
        $router->get('/hello', function () { echo 'x'; });
        $this->assertSame('x', $this->resolved($router, 'HEAD', '/hello'));
    }

    public function testCsrfCanBeTurnedOffForOneRouteOnly(): void
    {
        $router = new Router(null);
        $router->addMiddleware(CsrfMiddleware::class);
        $router->post('/bot', function () { echo 'bot'; })->withoutCsrf();
        $router->post('/form', function () { echo 'form'; });
        $before = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            $this->assertSame('bot', $this->resolved($router, 'POST', '/bot'));
            $this->expectException(HttpException::class);
            $this->expectExceptionCode(403);
            $this->resolved($router, 'POST', '/form');
        } finally {
            if ($before === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $before;
            }
        }
    }

    public function testAttributeSetsMiddlewareAndCsrf(): void
    {
        $dir = sys_get_temp_dir() . '/yf-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/RouteFixture.php', '');
        try {
            $router = new Router(null);
            $router->scanControllers($dir, 'Tests\\');
        } finally {
            unlink($dir . '/RouteFixture.php');
            rmdir($dir);
        }
        $routes = (new \ReflectionProperty($router, 'routes'))->getValue($router);
        $this->assertSame([['/open', [], true], ['/bot', ['SomeMiddleware'], false]], array_map(
            fn(array $r) => [$r['path'], $r['middleware'], $r['csrf']],
            $routes
        ));
    }
}

class RouteFixture
{
    #[Route('/open')]
    public function open(): void
    {
    }

    #[Route('/bot', 'POST', ['SomeMiddleware'], csrf: false)]
    public function bot(): void
    {
    }
}
