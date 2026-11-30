<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional `Idempotency-Key` header, scoped per user (guard + user id: admin, patient or student):
 *  - first request: runs normally; a 2xx response is stored.
 *  - same key + same request again: the stored response is replayed
 *    (header `Idempotent-Replayed: true`), nothing runs twice.
 *  - same key while the first is still running: 409 idempotency_in_progress.
 *  - same key with a different path or body: 422 idempotency_key_reused.
 *  - failed (non-2xx) requests are forgotten so the client can retry with the same key.
 */
class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_.:\-]{8,100}$/', $key)) {
            throw AppError::shared('invalid_idempotency_key', 422, 'Idempotency-Key');
        }

        // Runs after an auth:<guard> middleware, which makes that guard the default one.
        $user = $request->user();
        if ($user === null) {
            throw new \LogicException('The idempotent middleware must run after authentication.');
        }

        $attributes = [
            'owner_type' => strtolower(class_basename($user)),
            'owner_id' => $user->getKey(),
            'key' => $key,
            'method' => $request->method(),
            'path' => $request->path(),
            'request_hash' => hash('sha256', $request->getContent()),
        ];

        try {
            $record = IdempotencyKey::create($attributes);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($attributes);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $record->delete();
            throw $e;
        }

        if ($response->isSuccessful()) {
            $record->update(['status_code' => $response->getStatusCode(), 'response_body' => $response->getContent()]);
        } else {
            $record->delete();
        }

        return $response;
    }

    private function replay(array $attributes): Response
    {
        $existing = IdempotencyKey::where('owner_type', $attributes['owner_type'])
            ->where('owner_id', $attributes['owner_id'])
            ->where('key', $attributes['key'])
            ->firstOrFail();

        if (
            $existing->method !== $attributes['method']
            || $existing->path !== $attributes['path']
            || ! hash_equals($existing->request_hash, $attributes['request_hash'])
        ) {
            throw AppError::shared('idempotency_key_reused', 422, 'Idempotency-Key');
        }

        if ($existing->status_code === null) {
            throw AppError::shared('idempotency_in_progress', 409);
        }

        return response($existing->response_body, $existing->status_code, [
            'Content-Type' => 'application/json',
            'Idempotent-Replayed' => 'true',
        ]);
    }
}
