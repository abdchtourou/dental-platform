<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Events\VerificationDecided;
use App\Models\Admin;
use App\Models\Student;
use App\Models\VerificationRequest;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class VerificationService
{
    public const STATUSES = [VerificationRequest::PENDING, VerificationRequest::APPROVED, VerificationRequest::REJECTED];

    public function __construct(protected AuditLogger $audit) {}

    /**
     * Pending: oldest first (a queue). Decided: most recently decided first.
     * Rows never carry the document (no path, no link).
     */
    public function list(array $params): array
    {
        $status = strtolower($params['status'] ?? VerificationRequest::PENDING);

        $query = VerificationRequest::query()
            ->with(['student:id,full_name,university_id,university_number', 'student.university:id,name'])
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->whereHas('student', fn ($s) => $s
                ->where('full_name', 'like', $term)
                ->orWhere('university_number', 'like', $term)));

        $status === VerificationRequest::PENDING
            ? $query->pending()
            : $query->where('decision', $status)->orderByDesc('decided_at')->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (VerificationRequest $v) => [
            'id' => $v->id,
            'status' => $v->status(),
            'student' => $v->student->only(['id', 'full_name']),
            'university' => $v->student->university->only(['id', 'name']),
            'submitted_at' => $v->submitted_at,
            'decided_at' => $v->decided_at,
        ]) + ['pending_count' => VerificationRequest::whereNull('decision')->count()];
    }

    /** Detail for the review screen, with a short-lived signed link to the document. */
    public function show(VerificationRequest $verification, Admin $viewer): array
    {
        $verification->loadMissing(['student.university:id,name', 'decider:id,full_name']);
        $student = $verification->student;
        $expiresAt = now()->addMinutes((int) config('verifications.document_url_ttl'));

        // Issuing a link to someone's ID document is a sensitive read: record who and when.
        // (Only here, not on every file request made with the link.)
        DB::transaction(fn () => $this->audit->log($viewer, 'verification.document_viewed', 'verification_request', $verification->id, [
            'student_id' => $student->id,
            'link_expires_at' => $expiresAt->toIso8601String(),
        ]));

        return [
            'id' => $verification->id,
            'status' => $verification->status(),
            'student' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'academic_year' => $student->academic_year,
                'academic_year_label' => $student->academic_year_label,
                'university_number' => $student->university_number,
                'eligibility_status' => $student->eligibility_status,
            ],
            'university' => $student->university->only(['id', 'name']),
            'submitted_at' => $verification->submitted_at,
            'document' => [
                'type' => $verification->document_type,
                // What the signed link will serve: image (shown inline) or pdf (downloaded).
                ...$this->documentFormat($verification),
                // Relative signed path; the controller turns it into a full URL.
                'url_path' => URL::temporarySignedRoute(
                    'admin.verifications.document',
                    $expiresAt,
                    ['verification' => $verification->id, 'admin' => $viewer->id],
                    absolute: false,
                ),
                'expires_at' => $expiresAt,
            ],
            'hint' => config('verifications.review_hint'),
            'decision' => $verification->decision,
            'reason' => $verification->reason,
            'decided_by' => $verification->decider?->only(['id', 'full_name']),
            'decided_at' => $verification->decided_at,
            'next_id' => $this->nextPendingId($verification->id),
        ];
    }

    /**
     * mime + kind (image | pdf | other) of the stored file, from its real content when the
     * file is there, else from the stored extension. Same rule as the signed route: only
     * JPEG/PNG/WebP count as images.
     */
    public function documentFormat(VerificationRequest $verification): array
    {
        $path = (string) $verification->document_path;
        $mime = null;
        try {
            $disk = Storage::disk(config('verifications.document_disk'));
            if ($path !== '' && $disk->exists($path)) {
                $mime = $disk->mimeType($path) ?: null;
            }
        } catch (\Throwable) {
            $mime = null;
        }
        $mime ??= array_flip(config('verifications.allowed_mimes'))[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

        $kind = match (true) {
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) => 'image',
            $mime === 'application/pdf' => 'pdf',
            default => 'other',
        };

        return ['mime' => $mime, 'kind' => $kind];
    }

    /** Storage path of the document, for the signed download route. */
    public function documentPath(VerificationRequest $verification): string
    {
        $path = $verification->document_path;

        if (! $path || ! Storage::disk(config('verifications.document_disk'))->exists($path)) {
            throw AppError::admin('document_missing', 404);
        }

        return $path;
    }

    /**
     * Approve or reject, exactly once. The request row is locked for the whole
     * transaction, so two reviewers clicking at the same moment can't both decide.
     */
    public function decide(VerificationRequest $verification, array $data, Admin $actor): array
    {
        $decision = $data['decision'];
        $reason = $decision === VerificationRequest::REJECTED ? $data['reason'] : null;

        $verification = DB::transaction(function () use ($verification, $decision, $reason, $actor) {
            $verification = VerificationRequest::whereKey($verification->id)->lockForUpdate()->firstOrFail();

            if ($verification->decision !== null) {
                throw AppError::admin('verification_already_decided', 409, replace: ['date' => $verification->decided_at->toDateTimeString()], extra: ['decision' => $verification->decision]);
            }

            $verification->update([
                'decision' => $decision,
                'reason' => $reason,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            $student = Student::whereKey($verification->student_id)->lockForUpdate()->firstOrFail();
            $student->forceFill($decision === VerificationRequest::APPROVED
                ? ['eligibility_status' => 'verified', 'rejection_reason' => null]
                : ['eligibility_status' => 'rejected', 'rejection_reason' => $reason])->save();

            $this->audit->log($actor, 'verification.decided', 'verification_request', $verification->id, [
                'student_id' => $student->id,
                'decision' => $decision,
            ], $reason);

            // Notifications hook (no listeners yet); dispatched only after commit.
            VerificationDecided::dispatch($verification->id, $student->id, $decision, $reason);

            return $verification;
        });

        return [
            'id' => $verification->id,
            'status' => $verification->status(),
            'decision' => $verification->decision,
            'reason' => $verification->reason,
            'decided_at' => $verification->decided_at,
            'student' => ['id' => $verification->student_id, 'eligibility_status' => $verification->student()->value('eligibility_status')],
            'next_id' => $this->nextPendingId($verification->id),
            'pending_count' => VerificationRequest::whereNull('decision')->count(),
        ];
    }

    public function nextPendingId(?int $exceptId = null): ?int
    {
        return VerificationRequest::pending()
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            ->value('id');
    }
}
