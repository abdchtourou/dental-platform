<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\Admin\UniversityService;

/** Public (no token): the sign-up screen needs the list before an account exists. */
class UniversityController extends Controller
{
    public function index(UniversityService $universities)
    {
        return response()->json(['data' => $universities->publicList()]);
    }
}
