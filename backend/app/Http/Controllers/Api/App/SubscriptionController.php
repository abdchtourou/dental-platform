<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\App\StudentCreditService;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(protected StudentCreditService $credits) {}

    public function index(Request $request)
    {
        return response()->json($this->credits->list($request->user()));
    }

    public function availableCourses(Request $request)
    {
        return response()->json($this->credits->availableCourses($request->user()));
    }

    public function show(Request $request, int $subscription)
    {
        return response()->json($this->credits->show($request->user(), $subscription));
    }

    public function pickCourse(Request $request, int $subscription)
    {
        $validated = $request->validate(['course_id' => 'required|integer']);

        return response()->json($this->credits->pickCourse($request->user(), $subscription, (int) $validated['course_id']));
    }
}
