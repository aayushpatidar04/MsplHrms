<?php

namespace Tests\Concurrency;

use App\Domain\Leave\LeaveService;
use App\Models\AttendancePunch;
use App\Models\LeaveBalance;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveRequest;
use App\Models\WorkflowTask;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Real parallel processes against committed data. Run with: php artisan test tests/Concurrency */
class RaceTest extends TestCase
{
    /** Committed data instead of a wrapping transaction, so other processes can see it. */
    public function refreshDatabase(): void
    {
        $this->artisan('migrate:fresh', ['--seeder' => $this->seeder, '--drop-views' => true]);
        RefreshDatabaseState::$migrated = false;
    }

    /** @param list<list<string>> $commands @return list<string> */
    private function race(array $commands): array
    {
        $env = ['START_AT' => (string) (microtime(true) + 1.5), 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_DATABASE' => 'hrms_test', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'log', 'CACHE_STORE' => 'redis', 'MAIL_MAILER' => 'array'];
        $processes = array_map(fn ($c) => tap(new Process(['php', __DIR__.'/worker.php', ...$c], base_path(), $env))->start(), $commands);

        return array_map(function (Process $p) {
            $p->wait();

            return trim($p->getOutput().$p->getErrorOutput());
        }, $processes);
    }

    public function test_parallel_leave_requests_cannot_overdraw_and_double_approval_debits_once(): void
    {
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $type = $this->id('leave_types', 'CL');
        $year = app(LeaveService::class)->year('2027-01-05', 1);
        app(LeaveService::class)->post($u->employee_id, $type, $year, 'opening', '2', 'OPEN', '2026-04-01');
        $ids = [];
        foreach (['2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08', '2027-01-12', '2027-01-13'] as $d) {
            $ids[] = LeaveRequest::query()->create(['employee_id' => $u->employee_id, 'leave_type_id' => $type, 'from_date' => $d, 'to_date' => $d, 'reason' => 'x', 'status' => 'draft'])->id;
        }
        $out = $this->race(array_map(fn ($id) => ['submit', (string) $id], $ids));
        $this->assertSame(['LEAVE_BALANCE' => 4, 'ok' => 2], collect($out)->countBy()->sortKeys()->all());
        $this->assertSame('2.00', LeaveBalance::query()->value('pending'));

        $hr = $this->person('hr_admin');
        $task = WorkflowTask::query()->where('status', 'pending')->firstOrFail();
        $out = $this->race(array_fill(0, 5, ['approve', (string) $task->id, (string) $m->id]));
        $this->assertSame(['ALREADY_DECIDED' => 4, 'ok' => 1], collect($out)->countBy()->sortKeys()->all());
        $final = WorkflowTask::query()->where('assignee_id', $hr->id)->firstOrFail();
        $this->race(array_fill(0, 5, ['approve', (string) $final->id, (string) $hr->id]));
        $this->assertSame(1, LeaveLedgerEntry::query()->where('entry_type', 'debit')->count());
        $this->assertSame('1.00', LeaveBalance::query()->value('balance'));
    }

    public function test_parallel_punches_create_one_row(): void
    {
        $u = $this->person();
        $this->race(array_fill(0, 6, ['punch', (string) $u->employee_id]));
        $this->assertSame(1, AttendancePunch::query()->count());
    }
}
