<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardTier;
use App\Models\University;
use App\Services\Admin\CardTierService;
use Illuminate\Http\Request;

class CardTierController extends Controller
{
    public function __construct(protected CardTierService $tierService) {}

    public function index(University $university)
    {
        return response()->json($this->tierService->listForUniversity($university));
    }

    public function store(Request $request, University $university)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'course_count' => 'required|integer|min:1',
            'price' => 'required|integer|min:1|max:'.config('finance.max_amount'),
            'office_commission' => 'required|integer|min:0|max:'.config('finance.max_amount'),
            'validity_days' => 'sometimes|integer|min:1',
        ]);

        $tier = $this->tierService->create($university, $validated, $request->user());

        return response()->json($tier, 201);
    }

    public function update(Request $request, CardTier $tier)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'course_count' => 'sometimes|integer|min:1',
            'price' => 'sometimes|integer|min:1|max:'.config('finance.max_amount'),
            'office_commission' => 'sometimes|integer|min:0|max:'.config('finance.max_amount'),
            'validity_days' => 'sometimes|integer|min:1',
        ]);

        $tier = $this->tierService->update($tier, $validated, $request->user());

        return response()->json($tier);
    }
}
