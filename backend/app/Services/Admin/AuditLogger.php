<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes audit_logs rows. Must be called inside the same DB transaction as the
 * operation it records, so the log and the change commit (or roll back) together.
 *
 * Never put secrets (activation/backup codes, passwords, tokens) in the payload.
 */
class AuditLogger
{
    // `code` = a card code typed or scanned by a student. Batch codes use the key `batch_code`.
    public const SECRET_KEYS = [
        'password', 'current_password', 'new_password', 'token',
        'code', 'activation_code', 'backup_code', 'activation_code_hash', 'backup_code_hash',
    ];

    public function log(
        Admin $actor,
        string $action,
        string $entity,
        ?int $entityId = null,
        array $payload = [],
        ?string $reason = null,
    ): AuditLog {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException("Audit log '{$action}' must be written inside a DB transaction");
        }

        return AuditLog::create([
            'actor_id' => $actor->id,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'payload' => $payload ? $this->scrub($payload) : null,
            'reason' => $reason,
        ]);
    }

    /**
     * Save a model that already has its new values filled in and log
     * {before, after} for the changed attributes only. No-op changes are not logged.
     */
    public function saveWithDiff(Admin $actor, Model $model, string $action, string $entity, ?string $reason = null): Model
    {
        $after = $model->getDirty();
        $before = array_intersect_key($model->getOriginal(), $after);

        $model->save();

        if ($after) {
            $this->log($actor, $action, $entity, $model->getKey(), ['before' => $before, 'after' => $after], $reason);
        }

        return $model;
    }

    private function scrub(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array($key, self::SECRET_KEYS, true)) {
                unset($payload[$key]);
            } elseif (is_array($value)) {
                $payload[$key] = $this->scrub($value);
            }
        }

        return $payload;
    }
}
