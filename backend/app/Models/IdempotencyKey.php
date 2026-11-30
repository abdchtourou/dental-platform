<?php

namespace App\Models;

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    use MassPrunable;

    protected $fillable = ['owner_type', 'owner_id', 'key', 'method', 'path', 'request_hash', 'status_code', 'response_body'];

    protected $casts = ['status_code' => 'integer'];

    /** Keys are only needed for retries; drop them after a day (php artisan model:prune). */
    public function prunable()
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
