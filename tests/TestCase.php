<?php

namespace Tests;

use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Security\DataScope;
use App\Domain\Security\ReportingService;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeStatutoryDetail;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTask;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $seeder = MasterSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->flush();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    /** Employee with login. $role also grants organisation-wide reach to central roles. */
    protected function person(string $role = 'executive', ?Employee $manager = null, array $attributes = []): User
    {
        $level = ['management' => 1, 'department_head' => 2, 'functional_manager' => 3][$role] ?? 4;
        $employee = Employee::factory()->create($attributes + ['hierarchy_level' => $level]);
        $manager && app(ReportingService::class)->setManager($employee, $manager->id, '2022-04-01');
        $user = User::factory()->create(['employee_id' => $employee->id, 'name' => $employee->full_name]);
        $user->assignRole($role);
        in_array($role, ['management', 'hr_admin', 'finance_admin', 'payroll_admin', 'system_admin', 'auditor'], true) && $user->dataScopes()->create(['scope_type' => 'company_all']);
        app(DataScope::class)->forget();

        return $user->load('employee');
    }

    protected function branch(string $code): int
    {
        return Branch::query()->where('code', $code)->value('id');
    }

    protected function dept(string $code): int
    {
        return Department::query()->where('code', $code)->value('id');
    }

    protected function salary(Employee $e, string $ctc, string $structure = 'Standard', array $statutory = []): void
    {
        app(LifecycleService::class)->reviseSalary($e, $ctc, '2022-04-01', 'Test', DB::table('salary_structures')->where('name', $structure)->value('id'));
        EmployeeStatutoryDetail::query()->create(['employee_id' => $e->id] + $statutory);
    }

    protected function id(string $table, string $code): int
    {
        return DB::table($table)->where('code', $code)->value('id');
    }

    /** Walks a request through every step as whoever it is assigned to. */
    protected function approveAll(string $table, int $id): WorkflowInstance
    {
        $instance = WorkflowInstance::query()->where(['subject_type' => $table, 'subject_id' => $id])->latest('id')->firstOrFail();
        while ($task = WorkflowTask::query()->where('workflow_instance_id', $instance->id)->where('status', 'pending')->first()) {
            $this->actingAs($task->assignee)->post("/approvals/$task->id/approve")->assertSessionHasNoErrors()->assertRedirect();
        }

        return $instance->refresh();
    }
}
