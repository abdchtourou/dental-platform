<?php

namespace App\Http\Controllers\Api\App\Patient;

use App\Http\Controllers\Controller;
use App\Services\Patient\PatientProfileService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(protected PatientProfileService $profile) {}

    public function medicalConditions()
    {
        return response()->json($this->profile->medicalConditions());
    }

    public function show(Request $request)
    {
        return response()->json($this->profile->show($request->user()));
    }

    /** Email and password are not editable here. */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'age' => 'required|integer|min:1|max:120',
            'gender' => 'required|in:male,female',
            'phone' => 'required|string|max:30',
            'city' => 'required|string|max:100',
            'condition_ids' => 'present|array',
            'condition_ids.*' => 'integer|distinct|exists:medical_conditions,id',
            'other_conditions_note' => 'sometimes|nullable|string|max:1000',
        ]);

        return response()->json($this->profile->update($request->user(), $validated));
    }
}
