<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientReport extends Model
{
    protected $fillable = ['booking_id', 'patient_id', 'student_id', 'type', 'note', 'status', 'actions'];

    protected $casts = ['actions' => 'array'];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
