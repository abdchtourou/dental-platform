<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\AdminUserService;
use App\Support\BooleanInput;
use App\Support\Pagination;
use App\Rules\NotSameAsEmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class AdminUserController extends Controller
{
    public function __construct(protected AdminUserService $admins) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules() + [
            'role' => ['sometimes', Rule::in($this->roles())],
        ]);

        return response()->json($this->admins->list($params));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:admins,email',
            'role' => ['required', Rule::in($this->roles())],
            'password' => ['required', 'string', 'min:12', 'max:255', new NotSameAsEmail($request->input('email'))],
        ]);

        return response()->json($this->admins->create($validated, $request->user()), 201);
    }

    public function update(Request $request, Admin $admin)
    {
        BooleanInput::normalize($request, 'is_active');
        $validated = $request->validate([
            'full_name' => 'sometimes|string|max:255',
            'role' => ['sometimes', Rule::in($this->roles())],
            'is_active' => 'sometimes|boolean',
        ]);
        if (array_key_exists('is_active', $validated)) {
            $validated['is_active'] = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        return response()->json($this->admins->update($admin, $validated, $request->user()));
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => ['required', 'string', 'min:12', 'max:255', new NotSameAsEmail($request->user()->email)],
        ]);

        $token = $request->user()->currentAccessToken();

        return response()->json($this->admins->changeOwnPassword(
            $request->user(),
            $validated['current_password'],
            $validated['new_password'],
            $token instanceof PersonalAccessToken ? $token->id : null,
        ));
    }

    private function roles(): array
    {
        return array_keys(config('admin_permissions.roles'));
    }
}
