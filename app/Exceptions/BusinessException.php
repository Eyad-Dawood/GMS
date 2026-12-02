<?php

namespace App\Exceptions;

use App\Enums\Http\HttpStatus;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class BusinessException extends HttpException
{
    /**
     * Create a new domain exception with a localized message and HTTP status code.
     *
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function __construct(
        string $message,
        protected HttpStatus $statusCode = HttpStatus::BAD_REQUEST,
        ?Throwable $previous = null,
        array $headers = [],
        int $code = 0,
    ) {
        parent::__construct($statusCode->value, $message, $previous, $headers, $code);
    }

    public function getStatus(): HttpStatus
    {
        return $this->statusCode;
    }
}
