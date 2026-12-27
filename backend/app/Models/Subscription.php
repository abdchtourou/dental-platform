<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    public const SOURCE_CARD = 'card';
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_FREE = 'free'; // the free course of a term (FreeCourseService)

    protected $fillable = [
        'student_id', 'course_id', 'source', 'card_id', 'manual_reason',
        'ticket_ref', 'term_id', 'expires_at', 'held', 'completed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
        'held' => 'boolean',
    ];

    public const STATE_UNASSIGNED = 'unassigned';
    public const STATE_ACTIVE = 'active';
    public const STATE_HELD = 'held';
    public const STATE_EXPIRED = 'expired';
    public const STATE_COMPLETED = 'completed';

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Course chosen, not expired, not held: tasks can be added and are shown to patients. */
    public function isUsable(): bool
    {
        return $this->course_id !== null && ! $this->isExpired() && ! $this->held;
    }

    /** One label for the app. Precedence: completed > expired > held > unassigned > active. */
    public function state(): string
    {
        return match (true) {
            $this->completed_at !== null => self::STATE_COMPLETED,
            $this->isExpired() => self::STATE_EXPIRED,
            $this->held => self::STATE_HELD,
            $this->course_id === null => self::STATE_UNASSIGNED,
            default => self::STATE_ACTIVE,
        };
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function card()
    {
        return $this->belongsTo(Card::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }
}
