<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\Course;
use App\Models\Subscription;
use App\Services\Booking\CourseProgressService;
use App\Models\University;
use Illuminate\Support\Facades\DB;

class CourseService
{
    public function __construct(
        protected AuditLogger $audit,
        protected CourseProgressService $progress,
    ) {}

    public function listForUniversity(University $university)
    {
        return $university->courses()->with('taskDefinitions')->get();
    }

    public function create(University $university, array $data, Admin $actor): Course
    {
        return DB::transaction(function () use ($university, $data, $actor) {
            $course = $university->courses()->create([
                'name' => $data['name'],
                'academic_year' => $data['academic_year'],
                'description' => $data['description'] ?? null,
            ]);

            foreach ($data['tasks'] as $task) {
                $course->taskDefinitions()->create($this->taskFields($task));
            }

            $this->audit->log($actor, 'course.created', 'course', $course->id, $data + ['university_id' => $university->id]);

            return $course->refresh()->load('taskDefinitions');
        });
    }

    public function update(Course $course, array $data, Admin $actor): Course
    {
        $templatesBefore = $course->taskDefinitions()->orderBy('id')->pluck('id')->all();

        $course = DB::transaction(function () use ($course, $data, $actor) {
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();
            $audit = $data;

            // The year decides which students may pick the course; once a subscription uses it,
            // changing the year would put existing students on a course of the wrong year.
            if (isset($data['academic_year']) && $data['academic_year'] !== $course->academic_year) {
                if (Subscription::where('course_id', $course->id)->exists()) {
                    throw AppError::admin('course_in_use', 409, 'academic_year');
                }
                $audit['academic_year'] = ['before' => $course->academic_year, 'after' => $data['academic_year']];
            } else {
                unset($data['academic_year'], $audit['academic_year']);
            }

            $course->update(collect($data)->only(['academic_year', 'description', 'is_active'])->all());

            if (isset($data['tasks'])) {
                $keepIds = [];

                foreach ($data['tasks'] as $task) {
                    if (isset($task['id'])) {
                        $definition = $course->taskDefinitions()->findOrFail($task['id']);
                        $definition->update($this->taskFields($task));
                    } else {
                        $definition = $course->taskDefinitions()->create($this->taskFields($task));
                    }

                    $keepIds[] = $definition->id;
                }

                $removed = $course->taskDefinitions()
                    ->whereNotIn('id', $keepIds)
                    ->withCount('tasks')
                    ->get();

                if ($removed->contains(fn ($d) => $d->tasks_count > 0)) {
                    throw AppError::admin('task_in_use', 409, 'tasks');
                }

                $course->taskDefinitions()->whereNotIn('id', $keepIds)->delete();
            }

            $this->audit->log($actor, 'course.updated', 'course', $course->id, $audit);

            return $course->load('taskDefinitions');
        });

        // A template added or removed can complete or reopen the course for its students.
        // After the commit, one subscription per transaction (CourseProgressService::recomputeCourse).
        if ($course->taskDefinitions->pluck('id')->sort()->values()->all() !== collect($templatesBefore)->sort()->values()->all()) {
            $this->progress->recomputeCourse($course->id);
        }

        return $course;
    }

    private function taskFields(array $task): array
    {
        return [
            'task_name' => $task['task_name'],
            'patients_per_task' => $task['patients_per_task'],
            'description' => $task['description'] ?? null,
        ];
    }
}
