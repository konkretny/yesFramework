<?php

declare(strict_types=1);

namespace yesFramework\Core\Attributes;

#[\Attribute(\Attribute::TARGET_METHOD)]
class Route
{
    /**
     * @param string[] $middleware Middleware class names for this route, run after the global ones
     * @param bool $csrf false turns off the CSRF check. Only for addresses called by other programs,
     *                   which must then prove who they are in another way (e.g. a secret key in a header),
     *                   never by a login cookie.
     */
    public function __construct(
        public string $path,
        public string $method = 'GET',
        public array $middleware = [],
        public bool $csrf = true
    ) {
    }
}
