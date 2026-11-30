<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseTaskDefinition extends Model
{
    protected $fillable = ['course_id', 'task_name', 'patients_per_task', 'description'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class, 'definition_id');
    }
}