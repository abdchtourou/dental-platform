<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\CardLookupService;

class CardController extends Controller
{
    public function __construct(protected CardLookupService $lookupService) {}

    public function show(string $serial)
    {
        return response()->json($this->lookupService->lookup($serial));
    }
}
