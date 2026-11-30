<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAuthService;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(protected AdminAuthService $authService) {}

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        return response()->json($this->authService->login($validated['email'], $validated['password'], $request->ip()));
    }

    /** Second step: the challenge from /login plus a TOTP code or a recovery code. */
    public function loginMfa(Request $request)
    {
        $validated = $request->validate([
            'challenge' => 'required|string|max:100',
            'code' => 'required_without:recovery_code|nullable|string|max:10',
            'recovery_code' => 'required_without:code|nullable|string|max:20',
        ]);

        return response()->json($this->authService->completeMfa(
            $validated['challenge'],
            $validated['code'] ?? null,
            $validated['recovery_code'] ?? null,
        ));
    }

    public function me(Request $request)
    {
        return response()->json($this->authService->profile($request->user()));
    }
}
