<?php

namespace App\Exceptions;

use App\Enums\Http\HttpStatus;
use Exception;

class BusinessException extends Exception
{
    /**
     * Create a new domain exception with a localized message and HTTP status code.
     */
    public function __construct(
        string $message,
        protected HttpStatus $statusCode = HttpStatus::BAD_REQUEST,
    ) {
        parent::__construct($message);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode->value;
    }

    public function getStatus(): HttpStatus
    {
        return $this->statusCode;
    }
}
