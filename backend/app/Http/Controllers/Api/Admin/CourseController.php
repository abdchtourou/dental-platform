<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\University;
use App\Rules\ActiveAcademicYear;
use App\Services\Admin\CourseService;
use App\Support\BooleanInput;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function __construct(protected CourseService $courseService) {}

    public function index(University $university)
    {
        return response()->json($this->courseService->listForUniversity($university));
    }

    public function store(Request $request, University $university)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'academic_year' => ['required', 'string', ActiveAcademicYear::rule()],
            'description' => 'nullable|string',
            'tasks' => 'required|array|min:1',
            'tasks.*.task_name' => 'required|string|max:255|distinct',
            'tasks.*.patients_per_task' => 'required|integer|min:1',
            'tasks.*.description' => 'nullable|string',
        ]);

        $course = $this->courseService->create($university, $validated, $request->user());

        return response()->json($course, 201);
    }

    public function update(Request $request, Course $course)
    {
        BooleanInput::normalize($request, 'is_active');
        $validated = $request->validate([
            // Only while no subscription uses the course (409 course_in_use otherwise).
            'academic_year' => ['sometimes', 'string', ActiveAcademicYear::rule($course->academic_year_id)],
            'description' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
            'tasks' => 'sometimes|array|min:1',
            'tasks.*.id' => 'sometimes|integer',
            'tasks.*.task_name' => 'required_with:tasks|string|max:255|distinct',
            'tasks.*.patients_per_task' => 'required_with:tasks|integer|min:1',
            'tasks.*.description' => 'nullable|string',
        ]);

        $course = $this->courseService->update($course, $validated, $request->user());

        return response()->json($course);
    }
}
