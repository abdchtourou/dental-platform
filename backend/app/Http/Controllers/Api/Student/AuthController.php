<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentAuthService;
use App\Rules\NotSameAsEmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(protected StudentAuthService $authService) {}

    public function register(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'university_number' => 'required|string|max:50',
            'university_id' => 'required|exists:universities,id',
            'academic_year' => ['required', 'string', \App\Rules\ActiveAcademicYear::rule()],
            'phone' => 'required|string|max:30',
            'email' => 'required|email|max:255|unique:students,email',
            'password' => ['required', 'string', 'min:8', 'max:255', new NotSameAsEmail($request->input('email'))],
            'heard_from' => ['sometimes', 'nullable', Rule::in(config('signup.heard_from'))],
        ]);

        return response()->json($this->authService->register($validated), 201);
    }
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        return response()->json($this->authService->login($validated['email'], $validated['password']));
    }
}