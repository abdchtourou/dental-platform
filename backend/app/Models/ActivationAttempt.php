<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivationAttempt extends Model
{
    protected $fillable = [
        'student_id', 'card_id', 'serial_input', 'method',
        'success', 'failure_code', 'counted', 'device_id', 'platform', 'ip',
    ];

    protected $casts = ['success' => 'boolean', 'counted' => 'boolean'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function card()
    {
        return $this->belongsTo(Card::class);
    }
}
