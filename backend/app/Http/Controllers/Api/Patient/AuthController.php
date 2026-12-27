<?php

namespace App\Http\Controllers\Api\Patient;

use App\Http\Controllers\Controller;
use App\Services\Patient\PatientAuthService;
use App\Rules\NotSameAsEmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(protected PatientAuthService $authService) {}

    public function register(Request $request)
    {
        $validation = $request->validate(
            [
                'full_name' => 'required|string|max:255',
                'age' => 'required|integer|min:1|max:120',
                'gender' => 'required|in:male,female',
                'phone' => 'required|string|max:30',
                'email' => 'required|email|max:255|unique:patients,email',
                'password' => ['required', 'string', 'min:8', 'max:255', new NotSameAsEmail($request->input('email'))],
                'city' => 'required|string|max:100',
                'heard_from' => ['sometimes', 'nullable', Rule::in(config('signup.heard_from'))],
                'other_conditions_note' => 'nullable|string|max:1000',
            ]
        );

        return response()->json($this->authService->register($validation), 201);
    }

    public function login(Request $request)
    {
        $validation = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]

        );
        return response()->json($this->authService->login($validation['email'], $validation['password']));
    }
}
