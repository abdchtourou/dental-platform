<?php

namespace App\Http\Requests;

class ActivateCardRequest extends CheckCardRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            // One per course of the card, picked after POST activations/check.
            'course_ids' => 'required|array|min:1|max:50',
            'course_ids.*' => 'integer|distinct',
        ];
    }
}
