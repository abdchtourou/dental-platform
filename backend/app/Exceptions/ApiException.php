<?php

namespace App\Exceptions;

/**
 * A business-rule error with a stable machine-readable code.
 *
 * Extends \DomainException so services keep following the "throw a
 * DomainException" convention; the HTTP status is carried as the exception code.
 * Rendered globally (bootstrap/app.php) as {code, message, field?, ...extra},
 * with optional response headers (e.g. Retry-After).
 */
class ApiException extends \DomainException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        int $status = 422,
        public readonly ?string $field = null,
        public readonly array $extra = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->getCode();
    }

    public function toArray(): array
    {
        return array_filter([
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'field' => $this->field,
        ], fn ($v) => $v !== null) + $this->extra;
    }
}
