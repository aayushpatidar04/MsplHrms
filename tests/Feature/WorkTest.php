<?php

namespace Tests\Feature;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Leave\LeaveService;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\LeaveBalance;
use App\Models\LeaveLedgerEntry;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkTest extends TestCase
{
    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Asia/Kolkata');
    }

    private function punchAt(User $u, string $type, string $local, array $extra = []): AttendancePunch
    {
        $this->travelTo($this->at($local));

        return app(AttendanceService::class)->punch($u->employee, $extra + ['uuid' => (string) Str::uuid(), 'type' => $type, 'source' => 'web']);
    }

    private function day(User $u, string $date): ?AttendanceDay
    {
        return AttendanceDay::query()->where('employee_id', $u->employee_id)->where('work_date', $date)->first();
    }

    /** Wednesday 6 January 2027, general shift 09:30-18:30, grace 10 minutes. */
    #[DataProvider('days')]
    public function test_attendance_calculation(array $punches, string $status, int $worked, int $late, int $early, string $payable): void
    {
        $u = $this->person();
        foreach ($punches as [$type, $time]) {
            $this->punchAt($u, $type, "2027-01-06 $time");
        }
        $this->travelTo($this->at('2027-01-07 05:30'));
        $d = app(AttendanceService::class)->calculate($u->employee, '2027-01-06');
        $this->assertSame([$status, $worked, $late, $early, $payable], [$d->status, $d->worked_minutes, $d->late_minutes, $d->early_minutes, $d->payable_fraction]);
    }

    public static function days(): array
    {
        return [
            'full day' => [[['in', '09:25'], ['out', '18:35']], 'present', 550, 0, 0, '1.00'],
            'inside grace' => [[['in', '09:40'], ['out', '18:30']], 'present', 530, 0, 0, '1.00'],
            'late counts from shift start' => [[['in', '09:55'], ['out', '18:30']], 'present', 515, 25, 0, '1.00'],
            'left early' => [[['in', '09:30'], ['out', '17:45']], 'present', 495, 0, 45, '1.00'],
            'half day' => [[['in', '09:30'], ['out', '14:00']], 'half_day', 270, 0, 270, '0.50'],
            'too short' => [[['in', '09:30'], ['out', '11:00']], 'absent', 90, 0, 450, '0.00'],
            'break is deducted' => [[['in', '09:30'], ['break_out', '13:00'], ['break_in', '13:45'], ['out', '18:30']], 'present', 495, 0, 0, '1.00'],
            'two spells' => [[['in', '09:30'], ['out', '13:00'], ['in', '14:00'], ['out', '18:45']], 'present', 495, 0, 0, '1.00'],
            'forgot to punch out' => [[['in', '09:30']], 'missing_punch', 0, 0, 0, '0.00'],
            'nothing' => [[], 'absent', 0, 0, 0, '0.00'],
        ];
    }

    public function test_night_shift_belongs_to_the_day_it_started(): void
    {
        $u = $this->person();
        ShiftRoster::query()->create(['employee_id' => $u->employee_id, 'shift_id' => $this->id('shifts', 'NGT'), 'effective_from' => '2027-01-01']);
        $this->punchAt($u, 'in', '2027-01-06 21:55');
        $this->punchAt($u, 'out', '2027-01-07 06:35');
        $d = $this->day($u, '2027-01-06');
        $this->assertSame(['present', 520, 10], [$d->status, $d->worked_minutes, $d->overtime_minutes]);
        $this->assertNull($this->day($u, '2027-01-07'));
    }

    public function test_weekly_off_state_holiday_and_second_saturday(): void
    {
        $s = app(AttendanceService::class);
        $mum = $this->person()->employee;
        $amd = $this->person('executive', null, ['branch_id' => $this->branch('AMD')])->employee;
        DB::table('holidays')->insert(['company_id' => 1, 'state' => 'Gujarat', 'name' => 'Uttarayan', 'holiday_date' => '2027-01-14', 'type' => 'state']);
        $this->assertSame('weekly_off', $s->dayType($mum, '2027-01-10'));
        $this->assertSame('working', $s->dayType($mum, '2027-01-14'));
        $this->assertSame('holiday', $s->dayType($amd, '2027-01-14'));
        $this->assertTrue(AttendanceService::isWeeklyOff(['sat2'], CarbonImmutable::parse('2027-01-09')));
        $this->assertFalse(AttendanceService::isWeeklyOff(['sat2'], CarbonImmutable::parse('2027-01-16')));
    }

    public function test_duplicate_and_replayed_punches(): void
    {
        $u = $this->person();
        $a = $this->punchAt($u, 'in', '2027-01-06 09:30:00');
        $b = $this->punchAt($u, 'in', '2027-01-06 09:30:40');
        $this->assertSame($a->id, $b->id);
        $c = $this->punchAt($u, 'in', '2027-01-06 12:00', ['uuid' => $a->uuid]);
        $this->assertSame($a->id, $c->id);
        $this->assertSame(1, AttendancePunch::query()->count());
    }

    public function test_offline_punch_waits_for_verification(): void
    {
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $token = $u->createToken('d')->plainTextToken;
        $this->travelTo($this->at('2027-01-06 15:00'));
        $this->withToken($token)->postJson('/api/v1/attendance/check-in', ['uuid' => (string) Str::uuid(), 'offline' => true, 'device_time' => $this->at('2027-01-06 09:31')->toIso8601String()])->assertCreated()->assertJsonPath('data.punch.verification_status', 'pending');
        $this->assertSame('absent', $this->day($u, '2027-01-06')->status);
        $this->withToken($token)->postJson('/api/v1/attendance/check-in', ['uuid' => (string) Str::uuid(), 'offline' => true, 'device_time' => $this->at('2027-01-01 09:31')->toIso8601String()])->assertStatus(422)->assertJsonPath('error.code', 'OFFLINE_TOO_OLD');
        $p = AttendancePunch::query()->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($u)->post("/r/attendance_punches/$p->id/actions/accept")->assertForbidden();
        $this->actingAs($m)->post("/r/attendance_punches/$p->id/actions/accept")->assertSessionHasNoErrors();
        $this->assertSame('present', $this->day($u, '2027-01-06')->status);
    }

    public function test_geofence(): void
    {
        DB::table('branches')->where('code', 'MUM')->update(['latitude' => 18.9402, 'longitude' => 72.8356, 'geofence_radius_m' => 200]);
        Setting::put('attendance.require_geofence', true, 1);
        $u = $this->person();
        $this->assertSame('inside', $this->punchAt($u, 'in', '2027-01-06 09:30', ['latitude' => 18.9405, 'longitude' => 72.8358, 'accuracy' => 20])->geofence_status);
        $this->expectExceptionMessage('outside the approved work location');
        $this->punchAt($u, 'out', '2027-01-06 18:30', ['latitude' => 19.1, 'longitude' => 72.9, 'accuracy' => 20]);
    }

    public function test_regularization_recalculates_after_two_approvals(): void
    {
        $this->person('hr_admin');
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->punchAt($u, 'in', '2027-01-06 09:30');
        $this->travelTo($this->at('2027-01-07 10:00'));
        $this->actingAs($u)->post('/r/attendance_regularizations', ['work_date' => '2027-01-06', 'requested_out' => '18:30', 'reason' => 'Forgot'])->assertSessionHasNoErrors();
        $id = DB::table('attendance_regularizations')->value('id');
        $this->post("/r/attendance_regularizations/$id/submit")->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->approveAll('attendance_regularizations', $id)->status);
        $d = $this->day($u, '2027-01-06');
        $this->assertSame(['present', 540, true], [$d->status, $d->worked_minutes, $d->is_regularized]);
        $this->assertSame(1, AttendancePunch::query()->count(), 'Raw punches stay as they were.');
    }

    private function leave(User $u, string $code, string $from, string $to, array $extra = []): int
    {
        $this->actingAs($u)->post('/r/leave_requests', $extra + ['leave_type_id' => $this->id('leave_types', $code), 'from_date' => $from, 'to_date' => $to, 'reason' => 'Personal'])->assertSessionHasNoErrors();

        return DB::table('leave_requests')->where('employee_id', $u->employee_id)->max('id');
    }

    private function credit(User $u, string $code, string $days, int $year = 2026): void
    {
        app(LeaveService::class)->post($u->employee_id, $this->id('leave_types', $code), $year, 'opening', $days, "OPEN-$year", '2026-04-01');
    }

    private function balance(User $u, string $code): array
    {
        $b = LeaveBalance::query()->where(['employee_id' => $u->employee_id, 'leave_type_id' => $this->id('leave_types', $code), 'year' => 2026])->first();

        return [$b->balance, $b->pending];
    }

    public function test_leave_life_cycle_and_ledger(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $this->person('hr_admin');
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        $this->credit($u, 'PL', '5');
        // Thursday to Monday: the Sunday is not counted.
        $id = $this->leave($u, 'PL', '2027-01-07', '2027-01-11');
        $this->post("/r/leave_requests/$id/submit")->assertSessionHasNoErrors();
        $this->assertSame(['5.00', '4.00'], $this->balance($u, 'PL'));
        $this->approveAll('leave_requests', $id);
        $this->assertSame(['1.00', '0.00'], $this->balance($u, 'PL'));
        $this->assertSame('-4.00', LeaveLedgerEntry::query()->where('entry_type', 'debit')->value('days'));
        $this->travelTo($this->at('2027-01-08 10:00'));
        $this->assertSame('leave', app(AttendanceService::class)->calculate($u->employee, '2027-01-07')->status);
        // HR cancels: the debit is reversed, not removed.
        $this->actingAs($this->person('hr_admin'))->post("/r/leave_requests/$id/withdraw")->assertSessionHasNoErrors();
        $this->assertSame(['5.00', '0.00'], $this->balance($u, 'PL'));
        $this->assertSame(3, LeaveLedgerEntry::query()->count());
    }

    public function test_leave_rules(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        $this->credit($u, 'CL', '1');
        $submit = fn (int $id) => $this->post("/r/leave_requests/$id/submit");
        $submit($this->leave($u, 'CL', '2027-01-07', '2027-01-08'))->assertSessionHasErrors('leave_type_id');
        $submit($this->leave($u, 'CL', '2027-01-10', '2027-01-10'))->assertSessionHasErrors('from_date');
        $submit($this->leave($u, 'ML', '2027-01-07', '2027-01-08'))->assertSessionHasErrors('leave_type_id');
        $submit($this->leave($u, 'CL', '2027-01-07', '2027-01-07', ['is_half_day' => 1, 'half_day_session' => 'first']))->assertSessionHasNoErrors();
        $submit($this->leave($u, 'CL', '2027-01-07', '2027-01-07', ['is_half_day' => 1, 'half_day_session' => 'first']))->assertSessionHasErrors('from_date');
        $submit($this->leave($u, 'CL', '2027-01-07', '2027-01-07', ['is_half_day' => 1, 'half_day_session' => 'second']))->assertSessionHasNoErrors();
        $this->assertSame(['1.00', '1.00'], $this->balance($u, 'CL'));
    }

    public function test_accrual_is_posted_once_and_year_end_carries_forward(): void
    {
        $u = $this->person();
        $s = app(LeaveService::class);
        $s->accrue('2027-01-01');
        $s->accrue('2027-01-15');
        $this->assertSame('1.50', $this->balance($u, 'PL')[0]);
        $this->credit($u, 'PL', '40');
        $s->closeYear(2026);
        $s->closeYear(2026);
        $this->assertSame('0.00', $this->balance($u, 'PL')[0]);
        $this->assertSame('30.00', LeaveBalance::query()->where(['employee_id' => $u->employee_id, 'leave_type_id' => $this->id('leave_types', 'PL'), 'year' => 2027])->value('balance'));
    }

    public function test_rejection_needs_a_reason_and_releases_the_hold(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->credit($u, 'CL', '2');
        $id = $this->leave($u, 'CL', '2027-01-07', '2027-01-07');
        $this->post("/r/leave_requests/$id/submit");
        $task = WorkflowTask::query()->firstOrFail();
        $this->assertSame($m->id, $task->assignee_id);
        $this->post("/approvals/$task->id/approve")->assertSessionHasErrors();
        $this->actingAs($m)->post("/approvals/$task->id/reject")->assertSessionHasErrors('comments');
        $this->post("/approvals/$task->id/reject", ['comments' => 'Month end'])->assertSessionHasNoErrors();
        $this->assertSame(['2.00', '0.00'], $this->balance($u, 'CL'));
        $this->post("/approvals/$task->id/approve")->assertSessionHasErrors();
        $this->assertDatabaseHas('hrms_notifications', ['user_id' => $u->id, 'event' => 'workflow.rejected']);
    }

    public function test_return_resubmit_and_withdraw(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->credit($u, 'CL', '2');
        $id = $this->leave($u, 'CL', '2027-01-07', '2027-01-07');
        $this->post("/r/leave_requests/$id/submit");
        $this->put("/r/leave_requests/$id", ['reason' => 'changed'])->assertForbidden();
        $this->actingAs($m)->post('/approvals/'.WorkflowTask::query()->latest('id')->value('id').'/return', ['comments' => 'Wrong date']);
        $this->actingAs($u)->put("/r/leave_requests/$id", ['from_date' => '2027-01-08', 'to_date' => '2027-01-08'])->assertSessionHasNoErrors();
        $this->post("/r/leave_requests/$id/submit")->assertSessionHasNoErrors();
        $this->post("/r/leave_requests/$id/withdraw")->assertSessionHasNoErrors();
        $this->assertSame(['2.00', '0.00'], $this->balance($u, 'CL'));
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'cancelled']);
    }

    public function test_delegation_reminder_escalation_and_vacant_manager(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $boss = $this->person('management');
        $m = $this->person('functional_manager', $boss->employee);
        $deputy = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        DB::table('approval_delegations')->insert(['delegator_id' => $m->id, 'delegate_id' => $deputy->id, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-10', 'is_active' => true]);
        $this->credit($u, 'CL', '3');
        $id = $this->leave($u, 'CL', '2027-01-20', '2027-01-20');
        $this->post("/r/leave_requests/$id/submit");
        $task = WorkflowTask::query()->firstOrFail();
        $this->assertSame([$deputy->id, $m->id], [$task->assignee_id, $task->original_assignee_id]);
        $this->travel(25)->hours();
        $this->artisan('hrms:chase')->assertSuccessful();
        $this->assertDatabaseHas('hrms_notifications', ['user_id' => $deputy->id, 'event' => 'workflow.reminder']);
        $this->travel(24)->hours();
        $this->artisan('hrms:chase');
        $this->artisan('hrms:chase');
        $this->assertSame(1, WorkflowTask::query()->where('assignee_id', $boss->id)->count());
        $this->assertDatabaseHas('workflow_instances', ['subject_id' => $id, 'status' => 'escalated']);
        // No manager at all: management receives it.
        $orphan = $this->person();
        $this->credit($orphan, 'CL', '3');
        $this->post('/r/leave_requests/'.$this->leave($orphan, 'CL', '2027-01-20', '2027-01-20').'/submit')->assertSessionHasNoErrors();
        $this->assertSame($boss->id, WorkflowTask::query()->latest('id')->value('assignee_id'));
    }

    public function test_used_workflow_versions_are_frozen(): void
    {
        $this->travelTo($this->at('2027-01-04 10:00'));
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        $this->credit($u, 'CL', '3');
        $this->post('/r/leave_requests/'.$this->leave($u, 'CL', '2027-01-20', '2027-01-20').'/submit');
        $d = DB::table('workflow_definitions')->where('request_type', 'leave')->first();
        $step = DB::table('workflow_steps')->where('workflow_definition_id', $d->id)->value('id');
        $admin = $this->person('system_admin');
        $this->actingAs($admin)->put("/r/workflow_steps/$step", ['deadline_hours' => 5])->assertSessionHasErrors();
        $this->post("/r/workflow_definitions/$d->id/actions/new_version")->assertSessionHasNoErrors();
        $this->assertSame([1, 2], DB::table('workflow_definitions')->where('request_type', 'leave')->orderBy('version')->pluck('version')->all());
        $this->assertSame(0, (int) DB::table('workflow_definitions')->where('id', $d->id)->value('is_active'));
    }

    public function test_biometric_push_is_authenticated_and_idempotent(): void
    {
        $u = $this->person();
        $device = DB::table('biometric_devices')->insertGetId(['branch_id' => $this->branch('MUM'), 'serial_number' => 'SN1', 'name' => 'Gate', 'api_key_hash' => hash('sha256', 'secret-key')]);
        DB::table('biometric_employee_maps')->insert(['employee_id' => $u->employee_id, 'biometric_device_id' => $device, 'device_user_id' => '17']);
        $body = ['punches' => [['user_id' => '17', 'time' => '2027-01-06 09:28:00'], ['user_id' => '17', 'time' => '2027-01-06 18:40:00'], ['user_id' => '99', 'time' => '2027-01-06 09:00:00']]];
        $this->postJson('/api/v1/biometric/punches', $body, ['X-Device-Serial' => 'SN1', 'X-Device-Key' => 'bad'])->assertUnauthorized();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/v1/biometric/punches', $body, ['X-Device-Serial' => 'SN1', 'X-Device-Key' => 'secret-key'])->assertOk()->assertJsonPath('data.unmapped', ['99'])->assertJsonPath('data.accepted', 2);
        }
        $this->assertSame(['in', 'out'], AttendancePunch::query()->orderBy('punched_at')->pluck('punch_type')->all());
        $this->assertSame('present', $this->day($u, '2027-01-06')->status);
    }

    public function test_locked_month_refuses_changes(): void
    {
        $u = $this->person();
        $hr = $this->person('hr_admin');
        $this->travelTo($this->at('2027-02-02 10:00'));
        $this->actingAs($hr)->post('/attendance/lock', ['company_id' => 1, 'month' => '2027-02'])->assertSessionHasErrors('month');
        $this->post('/attendance/lock', ['company_id' => 1, 'month' => '2027-01'])->assertSessionHasNoErrors();
        $this->assertSame(31, AttendanceDay::query()->where('employee_id', $u->employee_id)->where('is_locked', true)->count());
        $id = $this->actingAs($u)->post('/r/attendance_regularizations', ['work_date' => '2027-01-06', 'requested_in' => '09:30', 'reason' => 'x']) ? DB::table('attendance_regularizations')->value('id') : 0;
        $this->post("/r/attendance_regularizations/$id/submit")->assertSessionHasErrors();
    }
}
