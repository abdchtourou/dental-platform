<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Office extends Model
{
    protected $fillable = ['university_id', 'name', 'deal_type', 'last_settlement_at'];

    protected $casts = ['last_settlement_at' => 'datetime'];

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    public function ledgerEntries()
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
