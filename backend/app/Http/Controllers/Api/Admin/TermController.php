<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Services\Admin\TermService;
use Illuminate\Http\Request;

class TermController extends Controller
{
    public function __construct(protected TermService $terms) {}

    public function index()
    {
        return response()->json(['data' => $this->terms->list()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name_ar' => 'required|string|max:100',
            'starts_on' => 'required|date_format:Y-m-d',
            'ends_on' => 'required|date_format:Y-m-d',
        ]);

        return response()->json($this->terms->create($validated, $request->user()), 201);
    }

    public function update(Request $request, Term $term)
    {
        $validated = $request->validate([
            'name_ar' => 'sometimes|required|string|max:100',
            'starts_on' => 'sometimes|required|date_format:Y-m-d',
            'ends_on' => 'sometimes|required|date_format:Y-m-d',
        ]);

        return response()->json($this->terms->update($term, $validated, $request->user()));
    }
}
