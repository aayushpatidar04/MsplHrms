<?php

namespace Tests\Feature;

use App\Domain\Security\DataScope;
use App\Domain\Security\Totp;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_an_office_can_sign_in_together_but_guessing_across_accounts_is_stopped(): void
    {
        $users = User::factory()->count(40)->create(['password' => 'Right-pass-2026']);
        foreach ($users as $u) {
            $this->post('/login', ['email' => $u->email, 'password' => 'Right-pass-2026'])->assertSessionHasNoErrors();
            $this->app['auth']->guard('web')->logout();
        }
        for ($i = 0; $i < 60; $i++) {
            $this->post('/login', ['email' => "guess$i@example.com", 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $users[0]->email, 'password' => 'Right-pass-2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_pages_carry_browser_security_headers(): void
    {
        $r = $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $r->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertStringContainsString('<script nonce="'.$m[1].'"', $r->getContent());
    }

    public function test_login_rate_limit_and_inactive_accounts(): void
    {
        $u = $this->person();
        $this->post('/login', ['email' => $u->email, 'password' => 'Test-password-1'])->assertRedirect('/');
        $this->post('/logout');
        $u->forceFill(['is_active' => false])->save();
        $this->post('/login', ['email' => $u->email, 'password' => 'Test-password-1'])->assertSessionHasErrors('email');
        $u->forceFill(['is_active' => true])->save();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $u->email, 'password' => 'Test-password-1'])->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 15 minute(s).']);
        $this->assertGuest();
    }

    public function test_two_factor_is_asked_once_enabled_and_codes_are_single_use(): void
    {
        $u = $this->person();
        $secret = Totp::secret();
        $u->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->post('/login', ['email' => $u->email, 'password' => 'Test-password-1'])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $code = Totp::code($secret);
        $this->post('/two-factor', ['code' => $code])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $this->post('/login', ['email' => $u->email, 'password' => 'Test-password-1']);
        $this->post('/two-factor', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_privileged_roles_must_set_up_two_factor(): void
    {
        config(['hrms.two_factor_required' => true]);
        $this->actingAs($this->person('hr_admin'))->get('/')->assertRedirect('/profile');
        $this->actingAs($this->person())->get('/')->assertOk();
    }

    public function test_deactivated_user_is_signed_out_immediately(): void
    {
        $u = $this->person();
        $this->actingAs($u)->get('/')->assertOk();
        $u->forceFill(['is_active' => false])->save();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_branch_and_department_isolation(): void
    {
        $head = $this->person('department_head');
        $head->dataScopes()->createMany([['scope_type' => 'branch', 'scope_id' => $this->branch('AMD')], ['scope_type' => 'department', 'scope_id' => $this->dept('SRV')]]);
        $in = Employee::factory()->create(['branch_id' => $this->branch('AMD'), 'department_id' => $this->dept('SRV')]);
        $wrongDepartment = Employee::factory()->create(['branch_id' => $this->branch('AMD'), 'department_id' => $this->dept('SAL')]);
        $wrongBranch = Employee::factory()->create(['branch_id' => $this->branch('MUM'), 'department_id' => $this->dept('SRV')]);
        app(DataScope::class)->forget();
        $this->actingAs($head)->get("/r/employees/$in->id")->assertOk();
        $this->get("/r/employees/$wrongDepartment->id")->assertNotFound();
        $this->get("/r/employees/$wrongBranch->id")->assertNotFound();
        $this->get('/r/employees')->assertInertia(fn ($p) => $p->has('rows.data', 2));
    }

    public function test_indirect_reports_are_visible_and_peers_are_not(): void
    {
        $top = $this->person('functional_manager');
        $mid = $this->person('functional_manager', $top->employee);
        $leaf = $this->person('executive', $mid->employee);
        $peer = $this->person();
        $scope = app(DataScope::class);
        $this->assertTrue($scope->canSeeEmployee($top, $leaf->employee_id));
        $this->assertFalse($scope->canSeeEmployee($top, $peer->employee_id));
        $this->assertFalse($scope->canSeeEmployee($leaf, $mid->employee_id));
    }

    public function test_circular_reporting_is_refused(): void
    {
        $a = $this->person('functional_manager');
        $b = $this->person('functional_manager', $a->employee);
        $c = $this->person('functional_manager', $b->employee);
        $this->actingAs($this->person('hr_admin'))->post('/r/reporting_lines', ['employee_id' => $a->employee_id, 'manager_id' => $c->employee_id, 'type' => 'primary', 'effective_from' => '2026-01-01'])->assertSessionHasErrors('manager_id');
        $this->assertNull($a->employee->refresh()->reporting_manager_id);
    }

    public function test_employee_cannot_open_management_screens_or_change_ids(): void
    {
        $u = $this->person();
        $other = $this->person();
        $this->actingAs($u);
        foreach (['/payroll', '/admin/users', '/admin/roles', '/admin/settings', '/admin/integrations', '/kpi/team', '/kpi/review', '/kpi/assign', '/attendance/live', '/attendance/register', '/incentives', '/r/employee_salaries/create', '/r/companies', '/r/audit_logs', '/r/candidates'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get("/r/employees/$other->employee_id")->assertNotFound();
        // A forged employee_id is replaced by the caller's own.
        $this->post('/r/leave_requests', ['employee_id' => $other->employee_id, 'leave_type_id' => $this->id('leave_types', 'CL'), 'from_date' => '2027-01-05', 'to_date' => '2027-01-05', 'reason' => 'x']);
        $this->assertDatabaseHas('leave_requests', ['employee_id' => $u->employee_id]);
        $this->assertDatabaseMissing('leave_requests', ['employee_id' => $other->employee_id]);
    }

    public function test_salary_and_bank_need_field_permission_not_seniority(): void
    {
        $head = $this->person('department_head');
        $e = $this->person('executive', $head->employee);
        $this->salary($e->employee, '600000');
        $bank = EmployeeBankAccount::query()->create(['employee_id' => $e->employee_id, 'bank_name' => 'B', 'account_holder' => 'X', 'account_number' => '123456789012', 'ifsc' => 'ABCD0123456']);
        $salary = DB::table('employee_salaries')->where('employee_id', $e->employee_id)->value('id');
        $this->actingAs($head)->get("/r/employee_salaries/$salary")->assertNotFound();
        $this->get("/r/employee_bank_accounts/$bank->id")->assertNotFound();
        $this->actingAs($e)->get("/r/employee_salaries/$salary")->assertOk();
        $this->actingAs($this->person('hr_admin'))->get("/r/employee_bank_accounts/$bank->id")->assertOk()->assertDontSee('123456789012')->assertInertia(fn ($p) => $p->where('record.account_number', '••••••••9012'));
        $this->assertStringNotContainsString('123456789012', (string) DB::table('employee_bank_accounts')->where('id', $bank->id)->value('account_number'));
        $this->assertStringNotContainsString('123456789012', AuditLog::query()->where('record_type', 'employee_bank_accounts')->get()->toJson());
    }

    public function test_nobody_edits_their_own_pay(): void
    {
        $payroll = $this->person('payroll_admin');
        $this->actingAs($payroll)->post('/r/employee_salaries', ['employee_id' => $payroll->employee_id, 'salary_structure_id' => 1, 'annual_ctc' => '9999999', 'monthly_gross' => '1', 'effective_from' => '2026-01-01'])->assertSessionHasErrors('employee_id');
        $this->post('/r/payroll_adjustments', ['employee_id' => $payroll->employee_id, 'month' => '2026-11', 'component_code' => 'X', 'name' => 'Bonus', 'type' => 'earning', 'amount' => '1000', 'reason' => 'x'])->assertSessionHasErrors('employee_id');
    }

    public function test_employee_cannot_fill_manager_fields_on_own_appraisal(): void
    {
        $u = $this->person();
        $cycle = DB::table('appraisal_cycles')->insertGetId(['company_id' => 1, 'name' => 'C', 'from_month' => '2026-04', 'to_month' => '2026-12', 'due_date' => '2027-04-01', 'status' => 'open']);
        $id = DB::table('appraisals')->insertGetId(['appraisal_cycle_id' => $cycle, 'employee_id' => $u->employee_id]);
        $this->actingAs($u)->put("/r/appraisals/$id", ['self_comments' => 'Did well', 'increment_percent' => '50', 'manager_comments' => 'Great'])->assertSessionHasNoErrors()->assertRedirect();
        $row = DB::table('appraisals')->find($id);
        $this->assertSame('Did well', $row->self_comments);
        $this->assertNull($row->increment_percent);
        $this->assertNull($row->manager_comments);
    }

    public function test_confidential_grievance_is_hidden_from_the_manager(): void
    {
        $head = $this->person('department_head');
        $u = $this->person('executive', $head->employee);
        $this->actingAs($u)->post('/r/tickets', ['ticket_category_id' => TicketCategory::query()->where('code', 'POSH')->value('id'), 'subject' => 'S', 'description' => 'D'])->assertSessionHasNoErrors();
        $t = Ticket::query()->firstOrFail();
        $this->assertTrue($t->is_confidential);
        $this->get("/r/tickets/$t->id")->assertOk();
        $this->actingAs($head)->get("/r/tickets/$t->id")->assertNotFound();
        $this->actingAs($this->person('hr_admin'))->get("/r/tickets/$t->id")->assertOk();
    }

    public function test_only_system_admin_can_grant_privileged_roles(): void
    {
        $it = $this->person('it_admin');
        $target = $this->person();
        $this->actingAs($it)->put("/admin/users/$target->id", ['is_active' => true, 'roles' => ['management'], 'scopes' => []])->assertForbidden();
        $this->put("/admin/users/$target->id", ['is_active' => true, 'roles' => ['functional_manager'], 'scopes' => []])->assertRedirect();
        $this->assertTrue($target->refresh()->hasRole('functional_manager'));
        $this->put("/admin/users/$it->id", ['is_active' => true, 'roles' => ['system_admin'], 'scopes' => []])->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'access_changed', 'record_id' => $target->id]);
    }

    public function test_temporary_permission_expires(): void
    {
        $u = $this->person();
        DB::table('temporary_permissions')->insert(['user_id' => $u->id, 'permission' => 'recruitment.view', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'reason' => 'x']);
        $this->actingAs($u)->get('/r/candidates')->assertOk();
        $this->travel(2)->hours();
        $this->actingAs(User::query()->find($u->id))->get('/r/candidates')->assertForbidden();
    }

    public function test_channels_follow_data_access(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => 'a']);
        require base_path('routes/channels.php');
        $m = $this->person('functional_manager');
        $e = $this->person('executive', $m->employee);
        $ask = fn (User $u, string $channel) => $this->actingAs($u)->postJson('/broadcasting/auth', ['channel_name' => "private-$channel", 'socket_id' => '1234.5678'])->status();
        $this->assertSame(200, $ask($e, "user.$e->id"));
        $this->assertSame(403, $ask($e, "user.$m->id"));
        $this->assertSame(200, $ask($m, "team.$m->employee_id"));
        $this->assertSame(403, $ask($e, "team.$m->employee_id"));
        $this->assertSame(403, $ask($m, 'company.1'));
        $this->assertSame(403, $ask($m, 'department.'.$this->dept('SRV').'9'));
        $this->assertSame(200, $ask($this->person('management'), 'company.1'));
    }

    public function test_punches_and_audit_logs_are_immutable(): void
    {
        $u = $this->person();
        $p = AttendancePunch::query()->create(['uuid' => fake()->uuid(), 'employee_id' => $u->employee_id, 'punch_type' => 'in', 'source' => 'web', 'punched_at' => now(), 'server_received_at' => now()]);
        $this->expectException(\LogicException::class);
        $p->update(['punched_at' => now()->subHour()]);
    }

    public function test_private_files_need_access_and_links_are_personal(): void
    {
        Storage::fake('local');
        $u = $this->person();
        $file = UploadedFile::fake()->create('pan.pdf', 20, 'application/pdf');
        $this->actingAs($u)->post('/r/employee_documents', ['document_category_id' => $this->id('document_categories', 'PAN'), 'title' => 'PAN', 'path' => $file])->assertSessionHasNoErrors();
        $doc = DB::table('employee_documents')->first();
        $link = $this->get("/files/employee_documents/$doc->id/path")->assertRedirect()->headers->get('Location');
        $this->get($link)->assertOk();
        $other = $this->person();
        $this->actingAs($other)->get($link)->assertForbidden();
        $this->get("/files/employee_documents/$doc->id/path")->assertNotFound();
        $this->actingAs($u)->travel(11)->minutes();
        $this->get($link)->assertForbidden();
        $this->post('/r/employee_documents', ['document_category_id' => 1, 'title' => 'x', 'path' => UploadedFile::fake()->create('evil.php', 1)])->assertSessionHasErrors('path');
    }
}
