<?php

namespace App\Services\App;

/**
 * Outcome of one activation attempt. Failures are values, not exceptions, so the
 * transaction that records the attempt always commits; the controller turns a
 * failure into an HTTP error afterwards.
 */
final class ActivationResult
{
    private function __construct(
        public readonly bool $success,
        public readonly ?string $code,
        public readonly int $status,
        public readonly ?int $retryAfter = null,
        public readonly array $data = [],
    ) {}

    public static function ok(array $data): self
    {
        return new self(true, null, 201, data: $data);
    }

    public static function fail(string $code, int $status, ?int $retryAfter = null): self
    {
        return new self(false, $code, $status, $retryAfter);
    }

    public function message(): string
    {
        return trans('activation.'.($this->code ?? 'SUCCESS'), [
            'minutes' => $this->retryAfter ? (int) ceil($this->retryAfter / 60) : 0,
        ], 'ar');
    }

    public function withData(array $data): self
    {
        return new self($this->success, $this->code, $this->status, $this->retryAfter, $data);
    }
}
