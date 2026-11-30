<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\MfaService;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class MfaController extends Controller
{
    public function __construct(protected MfaService $mfa) {}

    public function setup(Request $request)
    {
        return response()->json($this->mfa->setup($request->user()));
    }

    public function confirm(Request $request)
    {
        $validated = $request->validate(['code' => 'required|string|max:10']);
        $token = $request->user()->currentAccessToken();

        return response()->json($this->mfa->confirm($request->user(), $validated['code'], $token instanceof PersonalAccessToken ? $token : null));
    }

    public function disable(Request $request)
    {
        $validated = $request->validate(['code' => 'required|string|max:10']);

        return response()->json($this->mfa->disableOwn($request->user(), $validated['code']));
    }

    public function reset(Request $request, Admin $admin)
    {
        $validated = $request->validate(['reason' => 'required|string|min:5|max:500']);

        return response()->json($this->mfa->reset($admin, $validated['reason'], $request->user()));
    }
}
