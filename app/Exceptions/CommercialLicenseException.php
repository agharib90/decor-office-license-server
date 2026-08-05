<?php

namespace App\Exceptions;

use RuntimeException;

class CommercialLicenseException extends RuntimeException
{
    /** @param array<string,mixed> $fields */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 400,
        public readonly bool $retryable = false,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }
}
