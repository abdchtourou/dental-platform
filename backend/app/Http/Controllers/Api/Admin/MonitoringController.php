<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\FraudAlert;
use App\Services\Admin\MonitoringService;
use App\Support\BooleanInput;
use App\Support\Pagination;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function __construct(protected MonitoringService $monitoring) {}

    public function activationAttempts(Request $request)
    {
        BooleanInput::normalize($request, 'success');
        $params = $request->validate(Pagination::rules() + [
            'success' => 'sometimes|nullable|boolean', // true/false/1/0; empty = no filter
            'university_id' => 'sometimes|integer',
            'device_id' => 'sometimes|string|max:191',
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'sometimes|date_format:Y-m-d|after_or_equal:from',
        ]);
        if (array_key_exists('success', $params)) {
            if ($params['success'] === null) {
                unset($params['success']);
            } else {
                $params['success'] = filter_var($params['success'], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return response()->json($this->monitoring->activationAttempts($params));
    }

    public function fraudAlerts(Request $request)
    {
        $params = $request->validate(Pagination::rules() + [
            'status' => 'sometimes|in:open,reviewed',
        ]);

        return response()->json($this->monitoring->fraudAlerts($params));
    }

    public function review(Request $request, FraudAlert $alert)
    {
        $validated = $request->validate(['note' => 'nullable|string|max:255']);

        return response()->json($this->monitoring->reviewAlert($alert, $validated['note'] ?? null, $request->user()));
    }
}
