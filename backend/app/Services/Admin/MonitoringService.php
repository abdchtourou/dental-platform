<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\ActivationAttempt;
use App\Models\Admin;
use App\Models\FraudAlert;
use App\Models\Student;
use App\Support\Pagination;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the (future) activation service: the activation log and fraud
 * alerts. The lists may be empty until that service exists.
 */
class MonitoringService
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * Filters: success (bool), university_id (the student's current university),
     * device_id (uses the (device_id, created_at) index), from/to (dates, inclusive),
     * q (serial typed or scanned). Newest first. Never returns codes or hashes.
     */
    public function activationAttempts(array $params): array
    {
        $query = ActivationAttempt::query()
            ->with(['student:id,full_name', 'card:id,serial'])
            ->when(array_key_exists('success', $params), fn ($q) => $q->where('success', (bool) $params['success']))
            ->when($params['university_id'] ?? null, fn ($q, $id) => $q->whereIn('student_id', Student::select('id')->where('university_id', $id)))
            ->when($params['device_id'] ?? null, fn ($q, $device) => $q->where('device_id', $device))
            ->when($params['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($params['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where('serial_input', 'like', $term))
            ->orderByDesc('created_at')->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (ActivationAttempt $a) => [
            'id' => $a->id,
            'at' => $a->created_at,
            'student' => $a->student?->only(['id', 'full_name']),
            'serial_input' => $a->serial_input,
            'card_serial' => $a->card?->serial,
            'method' => $a->method,
            'success' => (bool) $a->success,
            'failure_code' => $a->failure_code,
            'device_id' => $a->device_id,
            'platform' => $a->platform, // android | ios | null (older app versions don't send it)
        ]);
    }

    public function fraudAlerts(array $params): array
    {
        $query = FraudAlert::query()
            ->with(['reviewer:id,full_name', 'student:id,full_name'])
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (FraudAlert $f) => $this->presentAlert($f))
            + ['open_count' => FraudAlert::where('status', 'open')->count()];
    }

    /** Marks an alert reviewed, exactly once (row lock: two reviewers can't both review it). */
    public function reviewAlert(FraudAlert $alert, ?string $note, Admin $actor): array
    {
        $alert = DB::transaction(function () use ($alert, $note, $actor) {
            $alert = FraudAlert::whereKey($alert->id)->lockForUpdate()->firstOrFail();

            if ($alert->status === 'reviewed') {
                throw AppError::admin('alert_already_reviewed', 409);
            }

            $alert->update(['status' => 'reviewed', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);

            $this->audit->log($actor, 'fraud_alert.reviewed', 'fraud_alert', $alert->id, [
                'type' => $alert->type,
                'severity' => $alert->severity,
            ], $note);

            return $alert;
        });

        return $this->presentAlert($alert->load(['reviewer:id,full_name', 'student:id,full_name']))
            + ['open_count' => FraudAlert::where('status', 'open')->count()];
    }

    private function presentAlert(FraudAlert $f): array
    {
        $subject = $f->subjectParts();

        return [
            'id' => $f->id,
            'type' => $f->type,
            'severity' => $f->severity,
            'details' => $f->details,
            'details_ar' => $this->arabicDetails($f, $subject),
            'student' => $f->student?->only(['id', 'full_name']),
            'subject' => $subject,
            'device_id' => ($subject['type'] ?? null) === 'device' ? $subject['value'] : null,
            'serial' => ($subject['type'] ?? null) === 'serial' ? $subject['value'] : null,
            'meta' => (object) ($f->meta ?? []),
            'auto_action' => $f->auto_action,
            'status' => $f->status,
            'reviewed_by' => $f->reviewer?->only(['id', 'full_name']),
            'reviewed_at' => $f->reviewed_at,
            'created_at' => $f->created_at,
        ];
    }

    /** Arabic sentence built from type + meta + subject (lang/ar/admin.php fraud.*). */
    private function arabicDetails(FraudAlert $f, ?array $subject): string
    {
        $meta = $f->meta ?? [];
        $value = $subject['value'] ?? '—';
        $replace = [
            'student' => $f->student?->full_name ?? ($f->student_id ? "#{$f->student_id}" : '—'),
            'device' => $value,
            'serial' => $value,
            'type' => $f->type,
            'failures' => $meta['failures'] ?? '—',
            'minutes' => $meta['window_minutes'] ?? '—',
            'hours' => $meta['window_hours'] ?? $meta['block_hours'] ?? '—',
            'students' => $meta['students'] ?? '—',
            'until' => isset($meta['frozen_until']) ? Carbon::parse($meta['frozen_until'])->format('Y-m-d H:i') : '—',
        ];

        $key = match ($f->type) {
            'device_frozen' => ($subject['type'] ?? null) === 'device' ? 'device_frozen_device' : 'device_frozen_student',
            'repeated_failures', 'device_many_failures', 'card_manual_blocked', 'same_card_multiple_accounts' => $f->type,
            default => 'other',
        };

        return trans("admin.fraud.{$key}", $replace, 'ar');
    }
}
