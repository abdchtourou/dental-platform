<?php

namespace App\Http\Controllers\Api\Admin;

use App\Support\AppError;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\VerificationRequest;
use App\Services\Admin\VerificationService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(protected VerificationService $verificationService) {}

    public function index(Request $request)
    {
        if ($request->filled('status')) {
            $request->merge(['status' => strtolower($request->query('status'))]);
        }

        $params = $request->validate(Pagination::rules() + [
            'status' => ['sometimes', Rule::in(VerificationService::STATUSES)],
        ]);

        return response()->json($this->verificationService->list($params));
    }

    public function show(Request $request, VerificationRequest $verification)
    {
        $detail = $this->verificationService->show($verification, $request->user());

        $detail['document']['url'] = url($detail['document']['url_path']);
        unset($detail['document']['url_path']);

        return response()->json($detail);
    }

    public function decision(Request $request, VerificationRequest $verification)
    {
        $validated = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'reason' => ['nullable', 'required_if:decision,rejected', Rule::in(config('verifications.rejection_reasons'))],
        ], [
            'reason.required_if' => trans('admin.verification_reason_required', ['reasons' => implode('، ', config('verifications.rejection_reasons'))], 'ar'),
            'reason.in' => trans('admin.verification_reason_invalid', ['reasons' => implode('، ', config('verifications.rejection_reasons'))], 'ar'),
        ]);

        return response()->json($this->verificationService->decide($verification, $validated, $request->user()));
    }

    /** Reached through the signed link only (no bearer token): the signature is the credential. */
    public function document(Request $request, VerificationRequest $verification)
    {
        $admin = Admin::find((int) $request->query('admin'));
        if (! $admin || ! $admin->is_active || ! $admin->hasPermission('verifications.review')) {
            throw AppError::admin('forbidden', 403, messageKey: 'document_link_invalid');
        }

        $path = $this->verificationService->documentPath($verification);
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk(config('verifications.document_disk'));

        // Only the three image types render inline. Everything else (PDF, or anything
        // unexpected such as HTML/SVG that could run scripts on our domain) is downloaded.
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        $image = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
        $type = $image || $mime === 'application/pdf' ? $mime : 'application/octet-stream';

        return $disk->response($path, null, [
            'Content-Type' => $type,
            'Content-Disposition' => $image ? 'inline' : 'attachment; filename="document'.($mime === 'application/pdf' ? '.pdf' : '').'"',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
