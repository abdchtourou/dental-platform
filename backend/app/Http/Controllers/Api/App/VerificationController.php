<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\App\StudentVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(protected StudentVerificationService $verification) {}

    public function show(Request $request)
    {
        return response()->json($this->verification->status($request->user()));
    }

    public function store(Request $request)
    {
        $mimes = config('verifications.allowed_mimes');

        $validated = $request->validate([
            'document_type' => ['required', Rule::in(config('verifications.student_document_types'))],
            // `mimetypes` checks the type detected from the file content, not the extension.
            'document' => ['required', 'file', 'max:'.config('verifications.max_upload_kb'), 'mimetypes:'.implode(',', array_keys($mimes))],
        ]);

        $file = $validated['document'];

        return response()->json($this->verification->submit(
            $request->user(),
            $validated['document_type'],
            $file->get(),
            $mimes[$file->getMimeType()],
        ), 201);
    }
}
