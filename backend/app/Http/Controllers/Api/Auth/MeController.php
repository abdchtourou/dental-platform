<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\Patient\PatientProfileService;
use App\Services\Student\StudentAuthService;
use Illuminate\Http\Request;

/** The signed-in app user's own profile (replaces the old closure routes). */
class MeController extends Controller
{
    public function student(Request $request, StudentAuthService $students)
    {
        return response()->json($students->present($request->user()));
    }

    public function patient(Request $request, PatientProfileService $profile)
    {
        return response()->json($profile->show($request->user()));
    }
}
