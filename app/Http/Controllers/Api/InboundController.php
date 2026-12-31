<?php

namespace App\Http\Controllers\Api;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Integrations\IntegrationManager;
use App\Models\AttendancePunch;
use App\Models\BiometricDevice;
use App\Models\BiometricEmployeeMap;
use App\Models\Integration;
use App\Support\BusinessRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

/** Machine-to-machine endpoints. */
class InboundController extends ApiController
{
    /** Body signed with HMAC-SHA256: X-Signature = hex(hmac(timestamp + "." + body)), X-Timestamp within five minutes. */
    public function webhook(Request $request, IntegrationManager $manager, string $code): JsonResponse
    {
        $start = microtime(true);
        $integration = Integration::query()->where('code', $code)->where('is_enabled', true)->first();
        $timestamp = (string) $request->header('X-Timestamp');
        $valid = $integration?->webhook_secret && abs(time() - (int) $timestamp) <= 300
            && hash_equals(hash_hmac('sha256', "$timestamp.".$request->getContent(), $integration->webhook_secret), (string) $request->header('X-Signature'));
        abort_unless($valid, 401, 'Invalid signature.');
        $records = $request->validate(['records' => 'required|array|max:500', 'records.*.type' => 'required|string|max:50', 'records.*.id' => 'required|max:100', 'records.*.employee' => 'nullable|max:100', 'records.*.date' => 'nullable|date_format:Y-m-d', 'records.*.data' => 'nullable|array'])['records'];
        $count = $manager->store($integration, $records);
        $manager->log($integration, 'webhook', 'success', $count, null, $start);

        return $this->ok(['stored' => $count]);
    }

    /** Punches pushed by a biometric device or its middleware. Safe to resend. */
    public function biometric(Request $request, AttendanceService $attendance): JsonResponse
    {
        $device = BiometricDevice::query()->where('serial_number', (string) $request->header('X-Device-Serial'))->where('is_active', true)->first();
        abort_unless($device?->api_key_hash && hash_equals($device->api_key_hash, hash('sha256', (string) $request->header('X-Device-Key'))), 401, 'Unknown device.');
        $punches = $request->validate(['punches' => 'required|array|max:1000', 'punches.*.user_id' => 'required|max:50', 'punches.*.time' => 'required|date_format:Y-m-d H:i:s', 'punches.*.type' => 'nullable|in:in,out'])['punches'];
        $map = BiometricEmployeeMap::query()->with('employee')->where('biometric_device_id', $device->id)->get()->keyBy('device_user_id');
        $result = ['accepted' => 0, 'unmapped' => [], 'errors' => []];
        foreach ($punches as $p) {
            $employee = $map[(string) $p['user_id']]->employee ?? null;
            if (! $employee) {
                $result['unmapped'][] = (string) $p['user_id'];

                continue;
            }
            $at = CarbonImmutable::parse($p['time'], $device->branch->timezone ?? config('hrms.timezone'));
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_OID, "$device->serial_number|{$p['user_id']}|{$p['time']}")->toString();
            // Devices without in/out keys: odd punches of the work date are IN, even ones OUT.
            $date = $attendance->workDateFor($employee, $at->utc());
            $type = $p['type'] ?? (AttendancePunch::query()->where('employee_id', $employee->id)->where('source', 'biometric')->where('uuid', '!=', $uuid)->where('punched_at', '>=', CarbonImmutable::parse($date, config('hrms.timezone'))->utc())->where('punched_at', '<', $at->utc())->count() % 2 === 0 ? 'in' : 'out');
            try {
                $attendance->punch($employee, ['uuid' => $uuid, 'type' => $type, 'source' => 'biometric', 'device_uuid' => $device->serial_number, 'device_time' => $at->utc()->toIso8601String()]);
                $result['accepted']++;
            } catch (BusinessRuleException $e) {
                $result['errors'][] = "{$p['user_id']} {$p['time']}: {$e->getMessage()}";
            }
        }
        $device->update(['last_sync_at' => now()]);
        $result['unmapped'] = array_values(array_unique($result['unmapped']));

        return $this->ok($result);
    }
}
