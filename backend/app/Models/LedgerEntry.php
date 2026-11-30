<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    public const DELIVERY = 'delivery';
    public const ACTIVATION = 'activation';
    public const PAYMENT = 'payment';
    public const ADJUSTMENT = 'adjustment';

    /**
     * Sign convention: positive = the office owes us more, negative = less.
     * A delivery to a prepaid office is positive, a payment is negative, an
     * adjustment can be either. Balance = SUM(amount); never stored.
     */
    protected $fillable = ['office_id', 'type', 'amount', 'ref', 'receipt_no', 'note', 'created_by'];

    protected $casts = ['amount' => 'integer'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Ledger entries are append-only'));
        static::deleting(fn () => throw new \LogicException('Ledger entries are append-only'));
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
