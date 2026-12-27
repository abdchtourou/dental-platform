<?php

namespace App\Services\App;

use App\Models\CourseTaskDefinition;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\TaskImage;
use App\Services\Booking\CourseProgressService;
use App\Services\Waitlist\WaitlistService;
use App\Support\AppError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Student app: the tasks (cases) a student offers to patients inside a course.
 * Records of another student are a 404, never a 403.
 */
class StudentTaskService
{
    public function __construct(
        protected TaskImageProcessor $images,
        protected CourseProgressService $progress,
        protected StudentCreditService $credits,
        protected WaitlistService $waitlist,
    ) {}

    /**
     * @param  array{definition_id:int, description:string, required_patients:int}  $data
     * @param  list<UploadedFile>  $files
     */
    public function add(Student $student, int $subscriptionId, array $data, array $files = []): array
    {
        $subscription = $student->subscriptions()->whereKey($subscriptionId)->first() ?? throw AppError::notFound();
        $this->assertUsable($subscription);

        $definition = CourseTaskDefinition::whereKey($data['definition_id'])
            ->where('course_id', $subscription->course_id)
            ->first() ?? throw AppError::make('task_not_in_course', 422, 'definition_id');

        if ($subscription->tasks()->where('definition_id', $definition->id)->exists()) {
            throw AppError::make('task_already_added', 409, 'definition_id');
        }
        $this->assertRequiredPatients((int) $data['required_patients'], $definition, 0);

        // Decode and re-encode before opening the transaction (slow, and may refuse the file).
        $processed = array_map(fn (UploadedFile $f) => $this->images->process($f), $files);
        $paths = [];

        try {
            $task = DB::transaction(function () use ($subscription, $definition, $data, $processed, &$paths) {
                // Lock order (docs/booking_rules.md): subscription before task.
                $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                // A free course can change until its first task: it may have changed since the check above.
                if ((int) $subscription->course_id !== (int) $definition->course_id) {
                    throw AppError::make('task_not_in_course', 422, 'definition_id');
                }
                $task = Task::create([
                    'subscription_id' => $subscription->id,
                    'definition_id' => $definition->id,
                    'description' => $data['description'],
                    'required_patients' => (int) $data['required_patients'],
                    'filled_patients' => 0,
                    'status' => Task::OPEN,
                ]);
                $this->storeImages($task, $processed, $paths);

                $task->syncStatus();
                $this->progress->sync($subscription);
                $this->waitlist->offerOn($task); // patients may be waiting for it already

                return $task;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests passed the check above at the same time: the unique index
            // (subscription_id, definition_id) let only one insert through.
            $this->images->delete($paths);
            throw AppError::make('task_already_added', 409, 'definition_id');
        } catch (\Throwable $e) {
            $this->images->delete($paths);
            throw $e;
        }

        return $this->payload($task->id);
    }

    /** @param  array{description?:string, required_patients?:int}  $data */
    public function update(Student $student, int $taskId, array $data): array
    {
        $subscriptionId = $this->ownedTasks($student)->whereKey($taskId)->value('subscription_id') ?? throw AppError::notFound();

        DB::transaction(function () use ($student, $taskId, $data, $subscriptionId) {
            // Lock order (docs/booking_rules.md): subscription, then task. The booking flow locks
            // the same rows, so the seat count below can't change meanwhile.
            Subscription::whereKey($subscriptionId)->lockForUpdate()->firstOrFail();
            $task = $this->ownedTasks($student)->whereKey($taskId)->lockForUpdate()->first() ?? throw AppError::notFound();

            if (array_key_exists('description', $data)) {
                $task->description = $data['description'];
            }
            if (array_key_exists('required_patients', $data)) {
                $this->assertRequiredPatients((int) $data['required_patients'], $task->definition, $task->seatsInUse());
                $task->required_patients = (int) $data['required_patients'];
            }
            $task->save();

            $task->syncStatus();
            $this->progress->sync($task->subscription);
            $this->waitlist->offerOn($task);
        });

        return $this->payload($taskId);
    }

    public function delete(Student $student, int $taskId): array
    {
        $subscriptionId = $this->ownedTasks($student)->whereKey($taskId)->value('subscription_id') ?? throw AppError::notFound();

        $paths = DB::transaction(function () use ($student, $taskId, $subscriptionId) {
            Subscription::whereKey($subscriptionId)->lockForUpdate()->firstOrFail(); // lock order: subscription, task
            $task = $this->ownedTasks($student)->whereKey($taskId)->lockForUpdate()->first() ?? throw AppError::notFound();

            // Any booking at all, even a cancelled one, is history the patient and admins may need.
            if ($task->bookings()->exists()) {
                throw AppError::make('task_has_bookings', 409);
            }

            $paths = $task->images()->pluck('path')->all();
            $task->images()->delete();
            $subscription = $task->subscription;
            $this->waitlist->withdrawAll($task);
            $task->delete();
            $this->progress->sync($subscription);

            return $paths;
        });

        // Files go only once the rows are gone for good.
        $this->images->delete($paths);

        return ['deleted' => true, 'id' => $taskId];
    }

    /** @param  list<UploadedFile>  $files */
    public function addImages(Student $student, int $taskId, array $files): array
    {
        // 404 before doing any image work.
        $this->ownedTasks($student)->whereKey($taskId)->exists() || throw AppError::notFound();

        $processed = array_map(fn (UploadedFile $f) => $this->images->process($f), $files);
        $paths = [];

        try {
            DB::transaction(function () use ($student, $taskId, $processed, &$paths) {
                // Locked so two uploads at once can't take the task past the limit.
                $task = $this->ownedTasks($student)->whereKey($taskId)->lockForUpdate()->first() ?? throw AppError::notFound();

                $max = (int) config('tasks.images.max_per_task');
                if ($task->images()->count() + count($processed) > $max) {
                    throw AppError::make('too_many_images', 422, 'images', ['max' => $max]);
                }
                $this->storeImages($task, $processed, $paths);
            });
        } catch (\Throwable $e) {
            $this->images->delete($paths);
            throw $e;
        }

        return $this->payload($taskId);
    }

    public function deleteImage(Student $student, int $taskId, int $imageId): array
    {
        $path = DB::transaction(function () use ($student, $taskId, $imageId) {
            $task = $this->ownedTasks($student)->whereKey($taskId)->lockForUpdate()->first() ?? throw AppError::notFound();
            $image = $task->images()->whereKey($imageId)->first() ?? throw AppError::notFound();
            $image->delete();

            return $image->path;
        });

        $this->images->delete([$path]);

        return $this->payload($taskId);
    }

    // ---- helpers -----------------------------------------------------------------

    private function ownedTasks(Student $student): Builder
    {
        return Task::query()->whereIn('subscription_id', Subscription::select('id')->where('student_id', $student->id));
    }

    private function assertUsable(Subscription $subscription): void
    {
        if ($subscription->course_id === null) {
            throw AppError::make('course_not_chosen', 422);
        }
        if ($subscription->isExpired()) {
            throw AppError::make('subscription_expired', 422);
        }
        if ($subscription->held) {
            throw AppError::make('subscription_held', 422);
        }
    }

    /** Between max(1, seats in use) and the template's patients_per_task. */
    private function assertRequiredPatients(int $value, CourseTaskDefinition $definition, int $seatsInUse): void
    {
        $max = (int) $definition->patients_per_task;
        if ($value < 1 || $value > $max) {
            throw AppError::make('required_patients_out_of_range', 422, 'required_patients', ['max' => $max]);
        }
        if ($value < $seatsInUse) {
            throw AppError::make('required_patients_below_seats', 422, 'required_patients', ['seats' => $seatsInUse]);
        }
    }

    private function storeImages(Task $task, array $processed, array &$paths): void
    {
        foreach ($processed as $image) {
            $path = $this->images->store($image);
            $paths[] = $path;
            TaskImage::create(['task_id' => $task->id, 'path' => $path]);
        }
    }

    private function payload(int $taskId): array
    {
        $task = Task::whereKey($taskId)
            ->withSeatCounts()
            ->with(['definition:id,task_name,patients_per_task', 'images', 'subscription.student.university'])
            ->firstOrFail();

        return StudentCreditService::taskPayload($task, $this->waitlist->waitingByTreatment($task->subscription->student->university));
    }
}
