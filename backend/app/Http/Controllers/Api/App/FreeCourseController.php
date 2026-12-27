<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\App\FreeCourseService;
use Illuminate\Http\Request;

class FreeCourseController extends Controller
{
    public function __construct(protected FreeCourseService $free) {}

    public function show(Request $request)
    {
        return response()->json($this->free->status($request->user()));
    }

    public function update(Request $request)
    {
        $validated = $request->validate(['course_id' => 'required|integer']);

        return response()->json($this->free->choose($request->user(), (int) $validated['course_id']));
    }
}
