<?php

namespace App\Http\Controllers\Api\Admin;

use App\Support\AppError;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Batch;
use App\Services\Admin\BatchLifecycleService;
use App\Services\Admin\BatchService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function __construct(
        protected BatchService $batchService,
        protected BatchLifecycleService $lifecycle,
    ) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules() + [
            'filter' => ['sometimes', Rule::in(array_keys(BatchService::FILTERS))],
            'university_id' => 'sometimes|integer',
        ]);

        return response()->json($this->batchService->list($params));
    }

    public function show(Batch $batch)
    {
        return response()->json($this->batchService->show($batch));
    }

    public function preview(Request $request)
    {
        return response()->json($this->batchService->preview($this->validateBatch($request)));
    }

    public function store(Request $request)
    {
        $batch = $this->batchService->create($this->validateBatch($request), $request->user());

        return response()->json($this->batchService->show($batch), 201);
    }

    public function approve(Request $request, Batch $batch)
    {
        $batch = $this->batchService->approve($batch, $request->user());

        return response()->json($this->batchService->show($batch));
    }

    public function retryGeneration(Request $request, Batch $batch)
    {
        $batch = $this->lifecycle->retryGeneration($batch, $request->user());

        return response()->json($this->batchService->show($batch));
    }

    public function export(Request $request, Batch $batch)
    {
        $validated = $request->validate(['format' => 'required|string']);

        $result = $this->lifecycle->export($batch, $validated['format'], $request->user());

        return response()->json([
            'download_url' => url($result['download_path']),
            'expires_at' => $result['expires_at'],
            'format' => $result['format'],
            'one_time' => true,
            'batch' => $this->batchService->show($result['batch']),
        ]);
    }

    /** Reached through the signed link only (no bearer token): the signature is the credential. */
    public function download(Request $request, Batch $batch)
    {
        $admin = Admin::find((int) $request->query('admin'));
        if (! $admin || ! $admin->is_active) {
            throw AppError::admin('forbidden', 403, messageKey: 'download_link_invalid');
        }

        $file = $this->lifecycle->download($batch, $admin);

        return response($file['content'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function deliver(Request $request, Batch $batch)
    {
        $validated = $request->validate(['office_id' => 'nullable|integer']);

        $batch = $this->lifecycle->deliver($batch, $validated['office_id'] ?? null, $request->user());

        return response()->json($this->batchService->show($batch));
    }

    public function disable(Request $request, Batch $batch)
    {
        $validated = $request->validate([
            'confirm' => 'required|accepted',
            'reason' => 'nullable|string|max:255',
        ], [
            'confirm.required' => trans('admin.disable_confirm_required', [], 'ar'),
            'confirm.accepted' => trans('admin.disable_confirm_required', [], 'ar'),
        ]);

        $result = $this->lifecycle->disable($batch, $validated['reason'] ?? null, $request->user());
        $hint = array_diff_key($result, ['batch' => true]);

        // For a delivered prepaid batch: unactivated_cards + suggested_adjustment (information only).
        return response()->json($this->batchService->show($result['batch']) + $hint);
    }

    private function validateBatch(Request $request): array
    {
        return $request->validate([
            'university_id' => 'required|integer|exists:universities,id',
            'tier_id' => 'required|integer',
            'quantity' => 'required|integer|min:'.config('cards.min_quantity').'|max:'.config('cards.max_quantity'),
        ]);
    }
}
