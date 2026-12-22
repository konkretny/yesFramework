<?php

declare(strict_types=1);

namespace yesFramework\Core\Exceptions;

/**
 * Exception thrown when the address exists, but not for this HTTP method (405)
 */
class MethodNotAllowedException extends HttpException
{
    /**
     * @param string[] $allowedMethods Methods for the Allow header
     */
    public function __construct(
        private array $allowedMethods,
        string $message = 'Method Not Allowed',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 405, $previous);
    }

    /**
     * @return string[]
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }
}
