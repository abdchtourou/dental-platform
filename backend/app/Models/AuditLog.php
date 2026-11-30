<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = ['actor_id', 'action', 'entity', 'entity_id', 'payload', 'reason'];

    protected $casts = ['payload' => 'array'];

    public function actor()
    {
        return $this->belongsTo(Admin::class, 'actor_id');
    }
}
