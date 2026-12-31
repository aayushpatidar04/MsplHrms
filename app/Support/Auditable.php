<?php

namespace App\Support;

use App\Models\AuditLog;

/** Writes an audit row for every create, update and delete. Secrets are masked, never copied. */
trait Auditable
{
    private const SENSITIVE = ['password', 'two_factor_secret', 'remember_token', 'token', 'api_key_hash', 'credentials', 'webhook_secret'];

    public static function bootAuditable(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', [], $m->getAttributes()));
        static::updated(fn ($m) => $m->writeAudit('updated', array_intersect_key($m->getRawOriginal(), $m->getChanges()), $m->getChanges()));
        static::deleted(fn ($m) => $m->writeAudit('deleted', $m->getRawOriginal(), []));
    }

    protected function writeAudit(string $action, array $old, array $new): void
    {
        if (in_array($this->getTable(), config('hrms.audit_excluded_tables'), true)) {
            return;
        }
        $mask = function (array $values) {
            unset($values['created_at'], $values['updated_at']);
            foreach ($values as $key => $value) {
                if ($value !== null && (in_array($key, self::SENSITIVE, true) || in_array($key, $this->getHidden(), true))) {
                    $values[$key] = '[changed]';
                }
            }

            return $values;
        };
        $new = $mask($new);
        if ($action === 'updated' && $new === []) {
            return;
        }
        AuditLog::record($action, $this->getTable(), $this->getKey(), $mask($old), $new);
    }
}
