<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardTier extends Model
{
    protected $fillable = ['university_id', 'name', 'course_count', 'price', 'office_commission', 'validity_days'];

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class, 'tier_id');
    }
}
