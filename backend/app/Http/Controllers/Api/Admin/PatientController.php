<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PatientReport;
use App\Services\Admin\PatientService;
use App\Services\Admin\ReportService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PatientController extends Controller
{
    public function __construct(
        protected PatientService $patientService,
        protected ReportService $reportService,
    ) {}

    public function stats()
    {
        return response()->json($this->patientService->stats());
    }

    public function index(Request $request)
    {
        return response()->json($this->patientService->list($request->validate(Pagination::rules())));
    }

    public function reports(Request $request)
    {
        $params = $request->validate(Pagination::rules() + [
            'status' => ['sometimes', Rule::in(['open', 'closed'])],
        ]);

        return response()->json($this->reportService->list($params));
    }

    public function report(PatientReport $report)
    {
        return response()->json($this->reportService->show($report));
    }

    public function reportAction(Request $request, PatientReport $report)
    {
        if (is_string($request->input('action'))) {
            $request->merge(['action' => strtoupper($request->input('action'))]);
        }

        $validated = $request->validate([
            'action' => ['required', Rule::in(config('patients.report_actions'))],
        ], [
            'action.in' => trans('admin.report_action_invalid', ['actions' => implode('، ', config('patients.report_actions'))], 'ar'),
        ]);

        return response()->json($this->reportService->act($report, $validated['action'], $request->user()));
    }
}
