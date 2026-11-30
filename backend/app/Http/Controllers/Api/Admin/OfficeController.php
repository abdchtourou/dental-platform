<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\University;
use App\Services\Admin\OfficeLedgerService;
use App\Services\Admin\OfficeService;
use App\Support\BooleanInput;
use App\Support\Digits;
use App\Support\Pagination;
use Illuminate\Http\Request;

class OfficeController extends Controller
{
    public function __construct(
        protected OfficeService $officeService,
        protected OfficeLedgerService $ledgerService,
    ) {}

    public function index(University $university)
    {
        return response()->json($this->officeService->listForUniversity($university));
    }

    public function all(Request $request)
    {
        BooleanInput::normalize($request, 'overdue', 'credit_owed');
        $params = $request->validate(Pagination::rules() + [
            'university_id' => 'sometimes|integer',
            'overdue' => 'sometimes|nullable|boolean',
            'credit_owed' => 'sometimes|nullable|boolean',
        ]);
        foreach (['overdue', 'credit_owed'] as $flag) {
            if (array_key_exists($flag, $params) && $params[$flag] !== null) {
                $params[$flag] = filter_var($params[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return response()->json($this->officeService->list($params));
    }

    public function show(Office $office)
    {
        return response()->json($this->officeService->show($office));
    }

    public function store(Request $request, University $university)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'deal_type' => 'required|in:consignment,prepaid',
        ]);

        $office = $this->officeService->create($university, $validated, $request->user());

        return response()->json($office, 201);
    }

    public function update(Request $request, Office $office)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'deal_type' => 'sometimes|in:consignment,prepaid',
        ]);

        $office = $this->officeService->update($office, $validated, $request->user());

        return response()->json($office);
    }

    public function ledger(Request $request, Office $office)
    {
        $params = $request->validate(Pagination::rules());

        return response()->json($this->ledgerService->ledger($office, $params));
    }

    public function payment(Request $request, Office $office)
    {
        // Accept Arabic-Indic / Persian digits and thousands separators.
        $request->merge([
            'amount' => Digits::amount($request->input('amount')),
            'receipt_no' => Digits::receipt($request->input('receipt_no')),
        ]);

        $validated = $request->validate([
            'amount' => 'required|integer|min:1|max:'.config('finance.max_amount'),
            'receipt_no' => 'required|string|max:'.config('finance.receipt_no_max_length'),
        ]);

        return response()->json($this->ledgerService->recordPayment($office, $validated, $request->user()), 201);
    }

    public function adjustment(Request $request, Office $office)
    {
        $request->merge(['amount' => Digits::amount($request->input('amount'))]);

        $max = config('finance.max_amount');
        $validated = $request->validate([
            'amount' => "required|integer|not_in:0|min:-{$max}|max:{$max}",
            'reason' => 'required|string|max:255',
            'ref' => 'nullable|string|max:100',
        ], [
            'amount.not_in' => trans('admin.adjustment_amount_zero', [], 'ar'),
        ]);

        return response()->json($this->ledgerService->adjust($office, $validated, $request->user()), 201);
    }
}
