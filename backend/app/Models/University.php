<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class University extends Model
{
    protected $fillable = [
        'name', 'city', 'logo_url', 'prefix',
        'default_validity_days', 'accepts_activation',
    ];

    protected $casts = [
        'prefix_locked' => 'boolean',
        'accepts_activation' => 'boolean',
    ];

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    public function students()
    {
        return $this->hasMany(Student::class);
    }

    public function cardTiers()
    {
        return $this->hasMany(CardTier::class);
    }

    public function offices()
    {
        return $this->hasMany(Office::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    public function cards()
    {
        return $this->hasManyThrough(Card::class, Batch::class);
    }

    /** Batches waiting for print (generated) or for delivery (printed): the journey shows their codes. */
    public function waitingBatches()
    {
        return $this->hasMany(Batch::class)
            ->whereIn('state', [Batch::GENERATED, Batch::PRINTED])
            ->select(['id', 'university_id', 'code', 'state'])
            ->orderBy('id');
    }
}
