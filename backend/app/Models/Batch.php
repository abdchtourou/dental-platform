<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    public const PENDING_APPROVAL = 'pending_approval';
    public const GENERATING = 'generating';
    public const GENERATED = 'generated';
    public const PRINTED = 'printed';
    public const DELIVERED = 'delivered';
    public const DISABLED = 'disabled';

    /**
     * Lifecycle: pending_approval → generating → generated → printed → delivered.
     * Disable is possible from every stage except `generating` (the job is running).
     */
    public const TRANSITIONS = [
        self::PENDING_APPROVAL => [self::GENERATING, self::DISABLED],
        self::GENERATING => [self::GENERATED],
        self::GENERATED => [self::PRINTED, self::DISABLED],
        self::PRINTED => [self::DELIVERED, self::DISABLED],
        self::DELIVERED => [self::DISABLED],
        self::DISABLED => [],
    ];

    /** What the admin should do next, per state (null = nothing). */
    public const NEXT_ACTION = [
        self::PENDING_APPROVAL => 'approve',
        self::GENERATING => 'wait_for_generation',
        self::GENERATED => 'export',
        self::PRINTED => 'deliver',
        self::DELIVERED => null,
        self::DISABLED => null,
    ];

    protected $fillable = [
        'code', 'university_id', 'tier_id', 'office_id', 'quantity', 'serial_start',
        'state', 'exported_at', 'export_downloaded_at', 'delivered_at', 'disabled_at', 'created_by', 'approved_by',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'serial_start' => 'integer',
        'exported_at' => 'datetime',
        'export_downloaded_at' => 'datetime',
        'delivered_at' => 'datetime',
        'disabled_at' => 'datetime',
    ];

    public function serialEnd(): int
    {
        return $this->serial_start + $this->quantity - 1;
    }

    public static function formatSerial(string $prefix, int $serialNo): string
    {
        return sprintf('%s-%0'.config('cards.serial_digits').'d', $prefix, $serialNo);
    }

    public static function codeFor(int $id): string
    {
        return sprintf('B-%04d', $id);
    }

    public function canTransitionTo(string $state): bool
    {
        return in_array($state, self::TRANSITIONS[$this->state] ?? [], true);
    }

    public function assertCanTransitionTo(string $state): void
    {
        if (! $this->canTransitionTo($state)) {
            throw \App\Support\AppError::admin('invalid_batch_state', 409, replace: ['code' => $this->code], extra: ['stage' => $this->state]);
        }
    }

    /** Cards are only activatable while their batch is at an office. */
    public function allowsActivation(): bool
    {
        return $this->state === self::DELIVERED;
    }

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function tier()
    {
        return $this->belongsTo(CardTier::class, 'tier_id');
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function cards()
    {
        return $this->hasMany(Card::class);
    }

    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }
}
