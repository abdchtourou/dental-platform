<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\University;
use App\Services\Admin\UniversityService;
use App\Support\BooleanInput;
use App\Support\Pagination;
use Illuminate\Http\Request;

class UniversityController extends Controller
{
    public function __construct(protected UniversityService $universityService) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules());

        return response()->json($this->universityService->list($params));
    }

    public function show(University $university)
    {
        return response()->json($this->universityService->show($university));
    }

    public function store(Request $request)
    {
        BooleanInput::normalize($request, 'accepts_activation');
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'city' => 'required|string',
            'logo_url' => 'nullable|string',
            'prefix' => 'required|string|regex:/^[A-Z]{2,4}$/|unique:universities,prefix',
            'default_validity_days' => 'sometimes|integer|min:1',
            'accepts_activation' => 'sometimes|boolean',
        ]);

        $university = $this->universityService->create($validated, $request->user());

        return response()->json($university, 201);
    }

    public function update(Request $request, University $university)
    {
        BooleanInput::normalize($request, 'accepts_activation');
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'city' => 'sometimes|string',
            'logo_url' => 'nullable|string',
            'prefix' => 'sometimes|string|regex:/^[A-Z]{2,4}$/|unique:universities,prefix,'.$university->id,
            'default_validity_days' => 'sometimes|integer|min:1',
            'accepts_activation' => 'sometimes|boolean',
        ]);

        $university = $this->universityService->update($university, $validated, $request->user());

        return response()->json($university);
    }

    public function destroy(Request $request, University $university)
    {
        $this->universityService->delete($university, $request->user());

        return response()->json(['message' => trans('admin.university_deleted', [], 'ar')]);
    }
}
