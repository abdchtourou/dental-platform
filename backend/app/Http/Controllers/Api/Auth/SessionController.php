<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Logout for all three guards: the route's auth:<guard> middleware decides whose token it is. */
class SessionController extends Controller
{
    /** Revokes the token used for this request. */
    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['logged_out' => true, 'revoked_tokens' => $token instanceof PersonalAccessToken ? 1 : 0]);
    }

    /** Revokes every token of this user (all devices). */
    public function logoutAll(Request $request)
    {
        return response()->json(['logged_out' => true, 'revoked_tokens' => $request->user()->tokens()->delete()]);
    }
}
