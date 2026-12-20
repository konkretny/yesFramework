<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\Csrf;
use yesFramework\Core\Classes\Http;
use yesFramework\Core\Exceptions\HttpException;
use yesFramework\Core\Middleware\CsrfMiddleware;

class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    public function testTokenIsRandomHexAndStableWithinSession(): void
    {
        $token = Csrf::token();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, Csrf::token());
        $this->assertSame($token, Http::getCSRF());
    }

    public function testTokensDifferBetweenSessions(): void
    {
        $first = Csrf::token();
        $_SESSION = [];
        $this->assertNotSame($first, Csrf::token());
    }

    public function testValidateAcceptsOnlyTheSessionToken(): void
    {
        $token = Csrf::token();

        $this->assertTrue(Csrf::validate($token));
        $this->assertFalse(Csrf::validate('wrong'));
        $this->assertFalse(Csrf::validate(''));
        $this->assertFalse(Csrf::validate(null));
        $this->assertFalse(Csrf::validate(['array']));
    }

    public function testValidateFailsWithoutSessionToken(): void
    {
        $this->assertFalse(Csrf::validate(''));
        $this->assertFalse(Csrf::validate('anything'));
    }

    public function testRegenerateReplacesToken(): void
    {
        $old = Csrf::token();
        $new = Csrf::regenerate();

        $this->assertNotSame($old, $new);
        $this->assertFalse(Csrf::validate($old));
        $this->assertTrue(Csrf::validate($new));
    }

    public function testFieldContainsToken(): void
    {
        $field = Csrf::field();

        $this->assertStringContainsString('type="hidden"', $field);
        $this->assertStringContainsString('name="_csrf"', $field);
        $this->assertStringContainsString('value="' . Csrf::token() . '"', $field);
    }

    public function testMiddlewareLetsGetThroughWithoutToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $called = false;

        (new CsrfMiddleware())->handle(function () use (&$called) {
            $called = true;
        });

        $this->assertTrue($called);
    }

    public function testMiddlewareRejectsPostWithoutToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Csrf::token();

        try {
            (new CsrfMiddleware())->handle(function () {
                $this->fail('Handler must not run without a CSRF token');
            });
            $this->fail('Expected HttpException');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function testMiddlewareRejectsDeleteWithWrongToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'DELETE';
        Csrf::token();
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong';

        $this->expectException(HttpException::class);
        (new CsrfMiddleware())->handle(function () {});
    }

    public function testMiddlewareAcceptsPostWithFormToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['_csrf'] = Csrf::token();
        $called = false;

        (new CsrfMiddleware())->handle(function () use (&$called) {
            $called = true;
        });

        $this->assertTrue($called);
    }

    public function testMiddlewareAcceptsPutWithHeaderToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'PUT';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Csrf::token();
        $called = false;

        (new CsrfMiddleware())->handle(function () use (&$called) {
            $called = true;
        });

        $this->assertTrue($called);
    }
}
