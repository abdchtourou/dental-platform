<?php

namespace App\Services\App;

use App\Support\AppError;
use App\Models\Student;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Student side of verification: upload an ID document, see the status.
 * The admin side (queue, decision) is App\Services\Admin\VerificationService.
 */
class StudentVerificationService
{
    /**
     * Stores the document under a random name on the private disk and opens a request.
     * The student row is locked, so two quick uploads can't both create a pending request.
     */
    public function submit(Student $student, string $documentType, string $contents, string $extension): array
    {
        $path = null;

        try {
            return DB::transaction(function () use ($student, $documentType, $contents, $extension, &$path) {
                $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

                if ($student->eligibility_status === 'verified') {
                    throw AppError::shared('already_verified', 409);
                }
                if ($student->verificationRequests()->whereNull('decision')->exists()) {
                    throw AppError::shared('verification_pending', 409);
                }

                // Never the user's file name: a random name with an extension derived from the real content.
                $path = 'verifications/'.Str::random(40).'.'.$extension;
                Storage::disk(config('verifications.document_disk'))->put($path, $contents);

                $request = VerificationRequest::create([
                    'student_id' => $student->id,
                    'document_type' => $documentType,
                    'document_path' => $path,
                    'submitted_at' => now(),
                ]);

                // A rejected student may try again: back to pending, old request kept as history.
                if ($student->eligibility_status !== 'pending' || $student->rejection_reason !== null) {
                    $student->forceFill(['eligibility_status' => 'pending', 'rejection_reason' => null])->save();
                }

                return $this->status($student->refresh()) + ['request_id' => $request->id];
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk(config('verifications.document_disk'))->delete($path);
            }
            throw $e;
        }
    }

    /** Status and history. Never document paths or links. */
    public function status(Student $student): array
    {
        $requests = $student->verificationRequests()->orderByDesc('submitted_at')->orderByDesc('id')->get();

        return [
            'eligibility_status' => $student->eligibility_status,
            'rejection_reason' => $student->rejection_reason,
            'can_submit' => $student->eligibility_status !== 'verified' && $requests->whereNull('decision')->isEmpty(),
            'requests' => $requests->map(fn (VerificationRequest $r) => [
                'id' => $r->id,
                'document_type' => $r->document_type,
                'status' => $r->status(),
                'reason' => $r->reason,
                'submitted_at' => $r->submitted_at,
                'decided_at' => $r->decided_at,
            ])->values()->all(),
        ];
    }
}
