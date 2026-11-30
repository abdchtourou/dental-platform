<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Admin\StudentService;
use App\Support\BooleanInput;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function __construct(protected StudentService $studentService) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules() + [
            'status' => ['sometimes', Rule::in(['pending', 'verified', 'rejected'])],
            'university_id' => 'sometimes|integer',
        ]);

        return response()->json($this->studentService->list($params));
    }

    public function show(Request $request, Student $student)
    {
        return response()->json($this->studentService->show($student, $request->user()));
    }

    public function manualCredit(Request $request, Student $student)
    {
        $validated = $request->validate([
            'course_id' => 'required|integer',
            'reason' => ['required', Rule::in(config('students.manual_credit_reasons'))],
            'ticket_ref' => 'required|string|max:100',
        ], [
            'reason.in' => trans('admin.manual_credit_reason_invalid', ['reasons' => implode('، ', config('students.manual_credit_reasons'))], 'ar'),
        ]);

        return response()->json($this->studentService->grantManualCredit($student, $validated, $request->user()), 201);
    }

    public function cardVisibility(Request $request, Student $student)
    {
        BooleanInput::normalize($request, 'visible');
        $validated = $request->validate([
            'visible' => 'required|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        return response()->json($this->studentService->setCardVisibility(
            $student,
            filter_var($validated['visible'], FILTER_VALIDATE_BOOLEAN),
            $validated['reason'] ?? null,
            $request->user(),
        ));
    }

    public function changeUniversity(Request $request, Student $student)
    {
        $validated = $request->validate([
            'university_id' => 'required|integer|exists:universities,id',
        ]);

        return response()->json($this->studentService->changeUniversity($student, (int) $validated['university_id'], $request->user()));
    }
}
