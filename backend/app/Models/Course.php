<?php

namespace App\Models;

use App\Models\Concerns\HasAcademicYear;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use HasAcademicYear;

    protected $fillable = ['university_id', 'name', 'academic_year', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function taskDefinitions()
    {
        return $this->hasMany(CourseTaskDefinition::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}
