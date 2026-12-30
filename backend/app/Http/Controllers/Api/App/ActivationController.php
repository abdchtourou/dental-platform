<?php

namespace App\Http\Controllers\Api\App;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ActivateCardRequest;
use App\Http\Requests\CheckCardRequest;
use App\Services\App\ActivationResult;
use App\Services\App\CardActivationService;

class ActivationController extends Controller
{
    public function __construct(protected CardActivationService $activation) {}

    /**
     * The QR under the scratch layer holds "v1:<serial>:<activation_code>"; the app splits it
     * and sends serial + code with method=qr. With method=manual, code is the backup code.
     */
    public function store(ActivateCardRequest $request)
    {
        $result = $this->answer($this->activation->activate($request->user(), $request->validated(), $request->ip()));

        return response()->json(['message' => $result->message()] + $result->data, 201);
    }

    /** What the card opens, without using it. */
    public function check(CheckCardRequest $request)
    {
        return response()->json($this->answer(
            $this->activation->check($request->user(), $request->validated(), $request->ip())
        )->data);
    }

    /** The attempt is already committed; only now is a failure turned into an HTTP error. */
    private function answer(ActivationResult $result): ActivationResult
    {
        if (! $result->success) {
            throw new ApiException(
                $result->code,
                $result->message(),
                $result->status,
                extra: $result->data + ($result->retryAfter ? ['retry_after' => $result->retryAfter] : []),
                headers: $result->retryAfter ? ['Retry-After' => (string) $result->retryAfter] : [],
            );
        }

        return $result;
    }
}
