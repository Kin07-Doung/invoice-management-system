<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule was violated (rendered as HTTP 422 with a machine-readable code).
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'BUSINESS_RULE', public readonly array $context = [])
    {
        parent::__construct($message);
    }
}
