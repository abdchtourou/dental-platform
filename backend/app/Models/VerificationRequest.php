<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationRequest extends Model
{
    protected $fillable = [
        'student_id', 'document_type', 'document_path', 'submitted_at',
        'decided_by', 'decided_at', 'decision', 'reason',
    ];

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    // The storage path is internal; clients only ever get a signed link.
    protected $hidden = ['document_path'];

    protected $casts = [
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function status(): string
    {
        return $this->decision ?? self::PENDING;
    }

    /** Pending queue order: oldest first. */
    public function scopePending($query)
    {
        return $query->whereNull('decision')->orderBy('submitted_at')->orderBy('id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function decider()
    {
        return $this->belongsTo(Admin::class, 'decided_by');
    }
}
