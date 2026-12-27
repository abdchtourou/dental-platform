<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An academic term. `starts_on` and `ends_on` are calendar days in the business timezone, both
 * included. Terms never overlap (TermService), so at most one is current.
 */
class Term extends Model
{
    protected $fillable = ['name_ar', 'starts_on', 'ends_on'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    public static function today(): string
    {
        return now(config('booking.business_timezone'))->toDateString();
    }

    /** $lock: keeps its dates unchanged until the caller's transaction ends. */
    public static function current(bool $lock = false): ?self
    {
        return self::query()
            ->whereDate('starts_on', '<=', self::today())
            ->whereDate('ends_on', '>=', self::today())
            ->when($lock, fn ($q) => $q->sharedLock())
            ->first();
    }

    /** Last second of the last day, in the app timezone: when the term's free courses expire. */
    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->ends_on->toDateString(), config('booking.business_timezone'))
            ->endOfDay()->startOfSecond()->setTimezone(config('app.timezone'));
    }

    public function state(): string
    {
        return match (true) {
            $this->ends_on->toDateString() < self::today() => 'ended',
            $this->starts_on->toDateString() > self::today() => 'upcoming',
            default => 'current',
        };
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}
