<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TaskImage extends Model
{
    protected $fillable = ['task_id', 'path'];

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    public function url(): string
    {
        return Storage::disk(config('tasks.images.disk'))->url($this->path);
    }
}
