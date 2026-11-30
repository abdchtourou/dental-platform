<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalCondition extends Model
{
    protected $fillable = ['name'];
    public function patients()
    {
        return $this->belongsToMany(Patient::class, 'patient_conditions', 'condition_id', 'patient_id');
    }
}
