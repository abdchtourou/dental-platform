<?php

namespace App\Http\Controllers\Api\App;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Services\App\CardActivationService;
use Illuminate\Http\Request;

class ActivationController extends Controller
{
    public function __construct(protected CardActivationService $activation) {}

    /**
     * The QR under the scratch layer holds "v1:<serial>:<activation_code>"; the app splits it
     * and sends serial + code with method=qr. With method=manual, code is the backup code.
     */
    public function store(Request $request)
    {
        if (is_string($request->input('platform'))) {
            $request->merge(['platform' => strtolower(trim($request->input('platform')))]);
        }
        $validated = $request->validate([
            // A typed card needs its secret code only; the QR holds both.
            'serial' => 'required_unless:method,manual|nullable|string|max:64',
            'code' => 'required|string|max:128',
            'method' => 'required|in:qr,manual',
            'device_id' => 'required|string|max:191',
            // Optional: the course the card opens.
            'course_id' => 'sometimes|nullable|integer',
            // Optional, for the admin activation log. Lower-cased before validation.
            'platform' => 'sometimes|nullable|in:android,ios',
        ]);

        // The attempt is already committed; only now is a failure turned into an HTTP error.
        $result = $this->activation->activate($request->user(), $validated, $request->ip());

        if (! $result->success) {
            throw new ApiException(
                $result->code,
                $result->message(),
                $result->status,
                extra: $result->retryAfter ? ['retry_after' => $result->retryAfter] : [],
                headers: $result->retryAfter ? ['Retry-After' => (string) $result->retryAfter] : [],
            );
        }

        return response()->json(['message' => $result->message()] + $result->data, 201);
    }
}
