<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\Admin\AcademicYearService;

/** Public (no token): the sign-up screen needs the list before an account exists. */
class AcademicYearController extends Controller
{
    public function index(AcademicYearService $years)
    {
        return response()->json(['data' => $years->publicList()]);
    }
}
