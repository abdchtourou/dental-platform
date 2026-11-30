<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminMfaRecoveryCode extends Model
{
    protected $guarded = ['*'];

    protected $casts = ['used_at' => 'datetime'];
}
