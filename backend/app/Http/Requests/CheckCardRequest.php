<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A scanned or typed card. Request classes, not inline rules, because two endpoints share them. */
class CheckCardRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('platform'))) {
            $this->merge(['platform' => strtolower(trim($this->input('platform')))]);
        }
    }

    public function rules(): array
    {
        return [
            // A typed card needs its secret code only; the QR holds both.
            'serial' => 'required_unless:method,manual|nullable|string|max:64',
            'code' => 'required|string|max:128',
            'method' => 'required|in:qr,manual',
            'device_id' => 'required|string|max:191',
            // Optional, for the admin activation log. Lower-cased before validation.
            'platform' => 'sometimes|nullable|in:android,ios',
        ];
    }
}
