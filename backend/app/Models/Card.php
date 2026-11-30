<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Card extends Model
{
    public const STATUS_CONSUMED = 'consumed';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_NOT_YET_DELIVERED = 'not_yet_delivered';
    public const STATUS_READY = 'ready_to_activate';

    protected $fillable = [
        'batch_id', 'serial_no', 'serial', 'activation_code_hash',
        'backup_code_hash', 'activated_by', 'activated_at', 'activation_method',
    ];

    protected $hidden = ['activation_code_hash', 'backup_code_hash'];

    protected $casts = ['activated_at' => 'datetime'];

    /**
     * Status by priority: consumed → disabled → not_yet_delivered → ready_to_activate.
     * Activated cards stay valid even if their batch is disabled later.
     * Shared with the future activation service.
     */
    public function status(): string
    {
        return match (true) {
            $this->activated_at !== null => self::STATUS_CONSUMED,
            $this->batch->state === Batch::DISABLED => self::STATUS_DISABLED,
            ! $this->batch->allowsActivation() => self::STATUS_NOT_YET_DELIVERED,
            default => self::STATUS_READY,
        };
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function activator()
    {
        return $this->belongsTo(Student::class, 'activated_by');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}
