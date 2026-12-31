<?php

namespace App\Models\Concerns;

use App\Support\Correlation;
use LogicException;

/** Append-only. */
trait AuditLogBehaviour
{
    protected static function bootAuditLogBehaviour(): void
    {
        static::updating(fn () => throw new LogicException('Audit logs cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit logs cannot be deleted from the application.'));
    }

    public static function record(string $action, ?string $type = null, int|string|null $id = null, array $old = [], array $new = [], ?string $module = null): void
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        static::query()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => $module ?? $type,
            'record_type' => $type,
            'record_id' => $id,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 500) ?: null,
            'correlation_id' => Correlation::id(),
        ]);
    }
}
