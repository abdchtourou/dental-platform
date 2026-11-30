<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Admin\AcademicYearService;
use App\Support\BooleanInput;
use Illuminate\Http\Request;

class AcademicYearController extends Controller
{
    public function __construct(protected AcademicYearService $years) {}

    public function index()
    {
        return response()->json(['data' => $this->years->list()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[a-z0-9_]+$/', 'unique:academic_years,code'],
            'name_ar' => 'required|string|max:100',
            'sort_order' => 'sometimes|integer|min:0|max:65535',
        ]);

        return response()->json($this->years->create($validated, $request->user()), 201);
    }

    public function update(Request $request, AcademicYear $academicYear)
    {
        BooleanInput::normalize($request, 'is_active');

        $validated = $request->validate([
            'code' => 'prohibited', // immutable: clients and stored data rely on it
            'name_ar' => 'sometimes|string|max:100',
            'sort_order' => 'sometimes|integer|min:0|max:65535',
            'is_active' => 'sometimes|boolean',
        ]);
        if (array_key_exists('is_active', $validated)) {
            $validated['is_active'] = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        return response()->json($this->years->update($academicYear, $validated, $request->user()));
    }
}
