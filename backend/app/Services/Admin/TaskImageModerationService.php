<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\Task;
use App\Models\TaskImage;
use App\Services\App\TaskImageProcessor;
use Illuminate\Support\Facades\DB;

/** Admins remove an inappropriate task photo. Nothing else about the task changes. */
class TaskImageModerationService
{
    public function __construct(protected AuditLogger $audit, protected TaskImageProcessor $images) {}

    public function remove(TaskImage $image, string $reason, Admin $actor): array
    {
        $removed = DB::transaction(function () use ($image, $reason, $actor) {
            // The task row is locked like every other photo change (docs/booking_rules.md lock order).
            $task = Task::whereKey($image->task_id)->with('subscription:id,student_id')->lockForUpdate()->firstOrFail();
            $image = TaskImage::whereKey($image->id)->lockForUpdate()->firstOrFail();
            $image->delete();

            $this->audit->log($actor, 'task_image.removed', 'task_image', $image->id, [
                'task_id' => $task->id,
                'student_id' => $task->subscription->student_id,
                'remaining_photos' => $task->images()->count(),
            ], $reason);

            return ['path' => $image->path, 'task_id' => $task->id, 'student_id' => $task->subscription->student_id];
        });

        // The file goes once the row is gone for good.
        $this->images->delete([$removed['path']]);

        return ['removed' => true, 'id' => $image->id, 'task_id' => $removed['task_id'], 'student_id' => $removed['student_id']];
    }
}
