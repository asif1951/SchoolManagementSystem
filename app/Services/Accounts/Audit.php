<?php

namespace App\Services\Accounts;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Audit trail lines of the Accounts module, with the old and new values. */
class Audit
{
    /** call after saving; $before is the record's attributes before the change (null when it was created) */
    public static function saved(Model $record, string $event, ?array $before, User $by): void
    {
        $now = array_diff_key($record->getAttributes(), array_flip(['created_at', 'updated_at']));

        if ($before === null) {
            AuditLog::record($record, $event, ['created' => $now], $by->id);

            return;
        }

        $changed = array_filter($now, fn ($v, $k) => ($before[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH);
        $changed && AuditLog::record($record, $event, ['old' => array_intersect_key($before, $changed), 'new' => $changed], $by->id);
    }

    public static function deleted(Model $record, string $event, User $by): void
    {
        AuditLog::record($record, $event, ['deleted' => $record->getAttributes()], $by->id);
    }
}
