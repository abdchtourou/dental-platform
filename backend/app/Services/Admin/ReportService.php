<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Events\ReportActionTaken;
use App\Models\Admin;
use App\Models\PatientReport;
use App\Models\Student;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;

/**
 * Patient reports about students. Admin actions work at account level
 * (warn, hide the student's card, close). Hard rule: nothing here cancels,
 * deletes or edits a booking.
 */
class ReportService
{
    public const WARN = 'WARN';
    public const HIDE_CARD = 'HIDE_CARD';
    public const CLOSE = 'CLOSE';

    public function __construct(protected AuditLogger $audit) {}

    public function list(array $params): array
    {
        $query = PatientReport::query()
            ->with(['patient:id,full_name', 'student:id,full_name', 'booking:id,status'])
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (PatientReport $r) => [
            'id' => $r->id,
            'status' => $r->status,
            'type' => $r->type,
            'patient' => $r->patient->only(['id', 'full_name']),
            'student' => $r->student->only(['id', 'full_name']),
            'booking' => $r->booking->only(['id', 'status']),
            'actions_count' => count($r->actions ?? []),
            'last_action' => collect($r->actions ?? [])->last()['action'] ?? null,
            'created_at' => $r->created_at,
        ]) + ['open_count' => PatientReport::where('status', 'open')->count()];
    }

    public function show(PatientReport $report): array
    {
        $report->load([
            'patient:id,full_name,phone,city',
            'student:id,full_name,university_id,card_visibility',
            'student.university:id,name',
            'booking:id,task_id,status,expires_at,created_at',
            'booking.task:id,definition_id',
            'booking.task.definition:id,task_name',
            'booking.task.images:id,task_id,path',
        ]);
        $task = $report->booking->task;

        $actions = $report->actions ?? [];
        $admins = Admin::whereIn('id', array_column($actions, 'admin_id'))->pluck('full_name', 'id');

        return [
            'id' => $report->id,
            'status' => $report->status,
            'type' => $report->type,
            'note' => $report->note,
            'patient' => $report->patient->only(['id', 'full_name', 'phone', 'city']),
            'student' => [
                'id' => $report->student->id,
                'full_name' => $report->student->full_name,
                'university' => $report->student->university?->only(['id', 'name']),
                'card_visibility' => (bool) $report->student->card_visibility,
            ],
            'booking' => $report->booking->only(['id', 'status', 'expires_at', 'created_at']) + [
                // The booked task and its photos (ids for DELETE /admin/task-images/{id}).
                'task' => $task ? [
                    'id' => $task->id,
                    'task_name' => $task->definition?->task_name,
                    'images' => $task->images->map(fn ($image) => ['id' => $image->id, 'url' => $image->url()])->values()->all(),
                ] : null,
            ],
            'actions' => array_map(fn ($a) => $a + ['admin_name' => $admins[$a['admin_id']] ?? null], $actions),
            'created_at' => $report->created_at,
        ];
    }

    /**
     * WARN keeps the report open; HIDE_CARD hides the student's card and closes it;
     * CLOSE closes it. The report row is locked, so two admins acting at the same
     * moment can't both act on an open report.
     */
    public function act(PatientReport $report, string $action, Admin $actor): array
    {
        $report = DB::transaction(function () use ($report, $action, $actor) {
            $report = PatientReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($report->status === 'closed') {
                throw AppError::admin('report_closed', 409);
            }

            if ($action === self::HIDE_CARD) {
                Student::whereKey($report->student_id)->firstOrFail()->forceFill(['card_visibility' => false])->save();
            }

            $report->update([
                'actions' => [...($report->actions ?? []), ['action' => $action, 'admin_id' => $actor->id, 'at' => now()->toIso8601String()]],
                'status' => $action === self::WARN ? 'open' : 'closed',
            ]);

            $this->audit->log($actor, 'report.action_taken', 'patient_report', $report->id, [
                'action' => $action,
                'student_id' => $report->student_id,
                'report_status' => $report->status,
            ]);

            // Notifications hook (no listeners yet); dispatched only after commit.
            ReportActionTaken::dispatch($report->id, $action, $report->student_id, $report->patient_id, $actor->id);

            return $report;
        });

        return $this->show($report);
    }
}
