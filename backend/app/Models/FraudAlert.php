<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FraudAlert extends Model
{
    protected $fillable = ['type', 'student_id', 'subject', 'severity', 'details', 'meta', 'auto_action', 'status', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime', 'meta' => 'array'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    /** "device:abc" => ['type' => 'device', 'value' => 'abc'] (student | device | serial), or null. */
    public function subjectParts(): ?array
    {
        if (! $this->subject || ! str_contains($this->subject, ':')) {
            return null;
        }
        [$type, $value] = explode(':', $this->subject, 2);

        return ['type' => $type, 'value' => $value];
    }

    public function reviewer()
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
