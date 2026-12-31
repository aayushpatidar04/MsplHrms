<?php

namespace App\Domain\Integrations;

use App\Models\IncentiveScheme;
use App\Models\IncentiveTransaction;
use App\Models\Integration;
use App\Models\IntegrationLog;
use App\Models\IntegrationMapping;
use App\Models\IntegrationRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class IntegrationManager
{
    /** code => adapter class once written */
    public const ADAPTERS = [];

    private const PROVIDES = [
        'onehash_crm' => ['Sales activity', 'Leads created and converted', 'New customers', 'Sales performance'],
        'stms' => ['Service ticket activity', 'Response and resolution time', 'SLA achievement', 'Preventive maintenance', 'Customer satisfaction'],
        'sap_b1' => ['Sales revenue', 'Gross margin', 'Payment collection', 'Cost centres'],
        'pems' => ['Project assignments', 'Milestones', 'Task completion', 'Project expenses'],
        'biometric' => ['Raw attendance punches (push endpoint is ready: POST /api/v1/biometric/punches)'],
    ];

    public function adapter(Integration $integration): Adapter
    {
        $class = self::ADAPTERS[$integration->code] ?? null;

        return $class ? app($class) : new PendingAdapter(self::PROVIDES[$integration->code] ?? []);
    }

    public function sync(Integration $integration): void
    {
        if (! $integration->is_enabled) {
            return;
        }
        Cache::lock("integration.$integration->id", 600)->get(function () use ($integration) {
            $start = microtime(true);
            try {
                $result = $this->adapter($integration)->pull($integration, $integration->last_cursor);
                $count = $this->store($integration, $result['records']);
                $integration->update(['last_cursor' => $result['cursor'], 'last_success_at' => now(), 'last_error' => null]);
                $this->log($integration, 'pull', 'success', $count, null, $start);
            } catch (Throwable $e) {
                $integration->update(['last_error' => Str::limit($e->getMessage(), 500)]);
                $this->log($integration, 'pull', 'failed', 0, $e->getMessage(), $start);
            }
        });
    }

    /** Idempotent on (type, external id). Used by pulls and by the signed webhook. */
    public function store(Integration $integration, array $records): int
    {
        $count = 0;
        foreach ($records as $r) {
            $employeeId = empty($r['employee']) ? null : IntegrationMapping::query()->where(['integration_id' => $integration->id, 'entity' => 'employee', 'external_id' => (string) $r['employee']])->value('internal_id');
            $row = IntegrationRecord::query()->updateOrCreate(['integration_id' => $integration->id, 'record_type' => $r['type'], 'external_id' => (string) $r['id']], ['payload' => $r['data'] ?? [], 'employee_id' => $employeeId, 'record_date' => $r['date'] ?? null]);
            $r['type'] === 'sales_invoice' && $employeeId && $this->incentive($row);
            $count++;
        }

        return $count;
    }

    /** Invoices from SAP feed incentive transactions when the payload names a scheme. */
    private function incentive(IntegrationRecord $row): void
    {
        $scheme = IncentiveScheme::query()->where('code', $row->payload['scheme'] ?? '')->first();
        if ($scheme && $row->record_date) {
            IncentiveTransaction::query()->updateOrCreate(['incentive_scheme_id' => $scheme->id, 'employee_id' => $row->employee_id, 'reference' => $row->external_id], ['month' => $row->record_date->format('Y-m'), 'transaction_date' => $row->record_date, 'customer' => $row->payload['customer'] ?? null, 'revenue' => $row->payload['revenue'] ?? 0, 'gross_margin' => $row->payload['gross_margin'] ?? 0, 'collected' => $row->payload['collected'] ?? 0, 'source' => 'sap']);
            $row->update(['processed_at' => now()]);
        }
    }

    public function log(Integration $integration, string $direction, string $status, int $records, ?string $message, float $start): void
    {
        IntegrationLog::query()->create(['integration_id' => $integration->id, 'direction' => $direction, 'status' => $status, 'records' => $records, 'message' => $message ? Str::limit($message, 500) : null, 'duration_ms' => (int) ((microtime(true) - $start) * 1000)]);
    }
}
