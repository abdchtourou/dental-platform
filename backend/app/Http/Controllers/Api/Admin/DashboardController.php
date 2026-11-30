<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboard) {}

    public function navBadges()
    {
        return response()->json($this->dashboard->navBadges());
    }

    public function show(Request $request)
    {
        $validated = $request->validate(['university_id' => 'sometimes|integer|exists:universities,id']);

        return response()->json($this->dashboard->dashboard(isset($validated['university_id']) ? (int) $validated['university_id'] : null));
    }
}
