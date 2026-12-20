<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

class Http
{
    /**
     * Redirects the user to the specified variable path.
     *
     * By default only addresses on this site are allowed (relative paths or the host from APP_URL),
     * so a ?return=... parameter cannot send visitors to another site (open redirect).
     * Pass $allowExternal = true for an intended redirect to another site.
     *
     * @throws \InvalidArgumentException When the URL is not allowed
     */
    public static function redirect(string $url, bool $redirect_301 = false, bool $allowExternal = false): void
    {
        $url = self::safeRedirectUrl($url, $allowExternal);
        if ($redirect_301) {
            http_response_code(301);
        }
        header('Location: ' . $url);
        exit;
    }

    /**
     * Check a redirect target and return it unchanged when it is allowed
     *
     * @throws \InvalidArgumentException
     */
    public static function safeRedirectUrl(string $url, bool $allowExternal = false): string
    {
        $url = trim($url);
        // Browsers treat "\" as "/", PHP's parse_url() does not: "https://evil\@own.host" would
        // pass the host check here and open evil in the browser. So no backslashes at all.
        if ($url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            throw new \InvalidArgumentException('Invalid redirect URL');
        }

        $parts = parse_url($url);
        if ($parts === false) {
            throw new \InvalidArgumentException('Invalid redirect URL');
        }

        // user:password@host is a classic way to disguise the real host
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Credentials are not allowed in a redirect URL');
        }

        // Relative address on this site ("/contact", "page?x=1"). Browsers read "//host", "/\host"
        // and "\host" as another site, so those are not relative.
        if (!isset($parts['scheme']) && !isset($parts['host'])) {
            if (preg_match('#^(//|/\\\\|\\\\)#', $url) === 1) {
                throw new \InvalidArgumentException('Redirect to another site is not allowed');
            }
            return $url;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== 'http' && $scheme !== 'https') {
            // Also blocks javascript:, data: and protocol-relative //host
            throw new \InvalidArgumentException('Only http:// and https:// redirects are allowed');
        }

        if ($allowExternal) {
            return $url;
        }

        $ownHost = defined('URL') ? strtolower((string)parse_url((string)constant('URL'), PHP_URL_HOST)) : '';
        if ($ownHost !== '' && strtolower($parts['host'] ?? '') === $ownHost) {
            return $url;
        }

        throw new \InvalidArgumentException('Redirect to another site is not allowed; pass $allowExternal = true if intended');
    }

    /**
     * Get IP address
     */
    public static function getIP(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    /**
     * Get server IP address.
     */
    public static function getServIP(): string
    {
        return $_SERVER['SERVER_ADDR'] ?? '';
    }

    /**
     * Get HTTP Referer.
     */
    public static function getReferer(): string
    {
        return $_SERVER['HTTP_REFERER'] ?? '';
    }

    /**
     * Gets the security code before the attack CSRF.
     * Kept for backward compatibility; see Csrf::token() and Csrf::field().
     */
    public static function getCSRF(): string
    {
        return Csrf::token();
    }

    /**
     * Return json result
     */
    public static function jsonResult(string $status, string $message, string $message_type): string
    {
        return json_encode([
            "status" => $status,
            "payload" => [
                'message' => $message,
                'messageType' => $message_type
            ]
        ]) ?: '{}';
    }

    /**
     * Send CORS headers for the current request
     *
     * Only origins on the list get access. Pass ['*'] explicitly to allow any site
     * (then cookies are never shared, as browsers require).
     *
     * @param string[] $allowedOrigins e.g. ['https://app.example.com']
     */
    public static function setCORSHeaders(array $allowedOrigins, bool $allowCredentials = false): void
    {
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
        foreach (self::corsHeaders($origin, $allowedOrigins, $allowCredentials) as $header) {
            header($header);
        }
    }

    /**
     * CORS headers for a given request Origin (without sending them)
     *
     * @param string[] $allowedOrigins
     * @return string[]
     */
    public static function corsHeaders(string $origin, array $allowedOrigins, bool $allowCredentials = false): array
    {
        $common = [
            'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS',
            'Access-Control-Allow-Headers: Content-Type, X-CSRF-Token',
        ];

        if (in_array('*', $allowedOrigins, true)) {
            return array_merge(['Access-Control-Allow-Origin: *'], $common);
        }

        // Response depends on the Origin header, so caches must keep separate copies
        $headers = ['Vary: Origin'];
        if ($origin === '' || !in_array($origin, $allowedOrigins, true)) {
            return $headers;
        }

        $headers[] = 'Access-Control-Allow-Origin: ' . $origin;
        if ($allowCredentials) {
            $headers[] = 'Access-Control-Allow-Credentials: true';
        }
        return array_merge($headers, $common);
    }

    /**
     * Universal CURL function
     *
     * Only http:// and https:// URLs are allowed (no file://, gopher:// etc.).
     * If the URL comes from a user, also check the host yourself: this function
     * does not block requests to internal addresses (SSRF).
     *
     * @param array|string $params Form fields (array) or a raw request body (string, e.g. JSON)
     *
     * @throws \InvalidArgumentException When the URL is not http(s)
     */
    public static function curl(string $url, string $method = "GET", int $timeout = 10, bool $cert_verify = true, array|string $params = [], array $headers = []): array
    {
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new \InvalidArgumentException('Only http:// and https:// URLs are allowed');
        }

        $c = curl_init();
        curl_setopt($c, CURLOPT_URL, $url);
        // Second line of defence (also covers redirects); CURLOPT_PROTOCOLS_STR needs libcurl 7.85+
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($c, CURLOPT_PROTOCOLS_STR, 'http,https');
            curl_setopt($c, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
        } else {
            curl_setopt($c, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($c, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        curl_setopt($c, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($c, CURLOPT_TIMEOUT, $timeout);
        // Turning verification off makes the connection open to interception: use only for local testing
        curl_setopt($c, CURLOPT_SSL_VERIFYPEER, $cert_verify);
        curl_setopt($c, CURLOPT_SSL_VERIFYHOST, $cert_verify ? 2 : 0);

        curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($c, CURLOPT_HEADER, false);

        if (strtoupper($method) === 'POST') {
            curl_setopt($c, CURLOPT_POST, 1);
            curl_setopt($c, CURLOPT_POSTFIELDS, is_string($params) ? $params : http_build_query($params));
        }

        if (!empty($headers)) {
            curl_setopt($c, CURLOPT_HTTPHEADER, $headers);
        }

        $output = curl_exec($c);
        $http_code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        $error = null;
        if ($output === false) {
            $error = curl_error($c);
            $output = 'curl error: ' . ($error ?: 'unknown error');
        }

        return [$output, ['httpCode' => $http_code, 'error' => $error]];
    }

    /**
     * Makes a call CURL as GET
     */
    public static function curlGet(string $url, int $time = 10, bool $cert_verify = true): string
    {
        $result = self::curl($url, 'GET', $time, $cert_verify);
        return (string)$result[0];
    }

    public static function curlGetHeader(string $url, int $time = 10, bool $cert_verify = true, array $headers = []): string
    {
        $result = self::curl($url, 'GET', $time, $cert_verify, [], $headers);
        return (string)$result[0];
    }

    public static function curlPost(string $url, int $time = 10, bool $cert_verify = true, array $params = []): string
    {
        $result = self::curl($url, 'POST', $time, $cert_verify, $params);
        return (string)$result[0];
    }

    public static function curlPostHeader(string $url, int $time = 10, bool $cert_verify = true, array $params = [], array $headers = []): string
    {
        $result = self::curl($url, 'POST', $time, $cert_verify, $params, $headers);
        return (string)$result[0];
    }

    public static function curlJsonPost(string $url, int $time = 10, bool $cert_verify = true, string $params = ""): string
    {
        $result = self::curl($url, 'POST', $time, $cert_verify, $params, ['Content-Type: application/json']);
        return (string)$result[0];
    }
}
