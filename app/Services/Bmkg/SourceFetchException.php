<?php

namespace App\Services\Bmkg;

use RuntimeException;
use Throwable;

class SourceFetchException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $latencyMs = null,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
