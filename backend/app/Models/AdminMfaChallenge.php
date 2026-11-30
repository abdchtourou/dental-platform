<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminMfaChallenge extends Model
{
    protected $guarded = ['*'];

    protected $casts = ['expires_at' => 'datetime', 'locked_at' => 'datetime', 'used_at' => 'datetime', 'failed_attempts' => 'integer'];

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }
}
