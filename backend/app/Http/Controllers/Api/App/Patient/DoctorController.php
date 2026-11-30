<?php

namespace App\Http\Controllers\Api\App\Patient;

use App\Http\Controllers\Controller;
use App\Services\Patient\DoctorDirectoryService;
use App\Support\Pagination;
use Illuminate\Http\Request;

class DoctorController extends Controller
{
    public function __construct(protected DoctorDirectoryService $directory) {}

    public function filters()
    {
        return response()->json($this->directory->filters());
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'page_size' => 'sometimes|integer|min:1|max:'.config('tasks.directory_max_page_size'),
            'city' => 'sometimes|nullable|string|max:100',
            'university_id' => 'sometimes|nullable|integer',
            'treatment' => 'sometimes|nullable|string|max:255',
        ] + Pagination::rules());

        return response()->json($this->directory->doctors($validated));
    }

    public function show(int $student)
    {
        return response()->json($this->directory->doctor($student));
    }
}
