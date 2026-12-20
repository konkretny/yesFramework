<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use yesFramework\Core\Classes\Base;
use yesFramework\Core\Classes\Http;
use yesFramework\Core\Classes\View;
use yesFramework\Core\Classes\SecurityHeaders;
use yesFramework\Core\Classes\Session;

/**
 * Session cookie options, security headers, CORS and curl URL checks
 */
class SecurityTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT']);
    }

    public function testSessionCookieOptions(): void
    {
        $options = Session::options(true);

        $this->assertTrue($options['cookie_httponly']);
        $this->assertTrue($options['cookie_secure']);
        $this->assertSame('Lax', $options['cookie_samesite']);
        $this->assertTrue($options['use_strict_mode']);
        $this->assertFalse(Session::options(false)['cookie_secure']);
    }

    public function testHttpsDetection(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue(Session::isHttps());

        $_SERVER['HTTPS'] = 'off';
        $_SERVER['SERVER_PORT'] = '443';
        $this->assertTrue(Session::isHttps());
    }

    public function testSecurityHeaders(): void
    {
        $headers = SecurityHeaders::list();

        $this->assertContains('X-Content-Type-Options: nosniff', $headers);
        $this->assertContains('X-Frame-Options: SAMEORIGIN', $headers);
        $this->assertContains("Content-Security-Policy: frame-ancestors 'self'", $headers);
        $this->assertContains('Referrer-Policy: strict-origin-when-cross-origin', $headers);
    }

    public function testCorsAllowsOnlyListedOrigin(): void
    {
        $allowed = Http::corsHeaders('https://app.example.com', ['https://app.example.com']);
        $this->assertContains('Access-Control-Allow-Origin: https://app.example.com', $allowed);
        $this->assertContains('Vary: Origin', $allowed);
        $this->assertNotContains('Access-Control-Allow-Credentials: true', $allowed);

        $other = Http::corsHeaders('https://evil.example', ['https://app.example.com']);
        $this->assertSame(['Vary: Origin'], $other);
    }

    public function testCorsCredentialsOnlyForListedOrigin(): void
    {
        $headers = Http::corsHeaders('https://app.example.com', ['https://app.example.com'], true);
        $this->assertContains('Access-Control-Allow-Credentials: true', $headers);
    }

    public function testCorsWildcardNeverSharesCookies(): void
    {
        $headers = Http::corsHeaders('https://any.example', ['*'], true);

        $this->assertContains('Access-Control-Allow-Origin: *', $headers);
        $this->assertNotContains('Access-Control-Allow-Credentials: true', $headers);
    }

    public function testCurlRejectsNonHttpSchemes(): void
    {
        foreach (['file:///etc/passwd', 'gopher://127.0.0.1:6379/_', 'ftp://example.com/', 'no-scheme'] as $url) {
            try {
                Http::curl($url);
                $this->fail("URL should be rejected: {$url}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRedirectAllowsRelativeAddresses(): void
    {
        foreach (['/', '/contact', '/user/5?tab=1', 'page?x=1', '#top'] as $url) {
            $this->assertSame($url, Http::safeRedirectUrl($url));
        }
    }

    public function testRedirectBlocksOtherSites(): void
    {
        $blocked = [
            'https://evil.example/', '//evil.example', '/\\evil.example', '\\\\evil.example',
            'javascript:alert(1)', 'data:text/html,x', "/ok\r\nSet-Cookie: x=1", '',
        ];
        foreach ($blocked as $url) {
            try {
                Http::safeRedirectUrl($url);
                $this->fail('Redirect should be blocked: ' . json_encode($url));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * URL is a global constant, so this runs in its own process
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRedirectOwnHostCheckCannotBeTricked(): void
    {
        define('URL', 'https://own.example/');

        $this->assertSame('https://own.example/account', Http::safeRedirectUrl('https://own.example/account'));

        $tricks = [
            'https://evil.example\\@own.example/',   // browsers read "\" as "/": host evil.example
            'https://evil.example@own.example/',     // userinfo hiding the real host
            'https://own.example@evil.example/',
            'https://own.example.evil.example/',
            'https://evil.example/?own.example',
        ];
        foreach ($tricks as $url) {
            try {
                Http::safeRedirectUrl($url);
                $this->fail('Redirect should be blocked: ' . $url);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRedirectToOtherSiteNeedsExplicitPermission(): void
    {
        $this->assertSame('https://partner.example/x', Http::safeRedirectUrl('https://partner.example/x', true));

        $this->expectException(\InvalidArgumentException::class);
        Http::safeRedirectUrl('javascript:alert(1)', true);
    }

    public function testInputAcceptsOnlyBooleanAttributesInMyparam(): void
    {
        $input = View::input('checkbox', 'agree', ['myparam' => 'required  CHECKED']);
        $this->assertStringContainsString(' required', $input);
        $this->assertStringContainsString(' checked', $input);

        $this->expectException(\InvalidArgumentException::class);
        View::input('text', 'name', ['myparam' => 'onfocus=alert(1) autofocus']);
    }

    public function testLoadViewRejectsPathTraversal(): void
    {
        foreach (['../../../../etc/passwd', 'template.php/../x.php', '/etc/passwd.php', 'content.phtml', 'a\\b.php'] as $name) {
            try {
                Base::load_view('template.php', $name);
                $this->fail('View name should be rejected: ' . $name);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
