<?php

namespace Tests\Feature;

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Notifications\Outbox;
use App\Domain\Reports\ReportService;
use App\Domain\Resources\Registry;
use App\Events\RecordChanged;
use App\Exports\ReportExport;
use App\Models\DeviceToken;
use App\Models\Employee;
use App\Models\Integration;
use App\Models\NotificationDelivery;
use App\Models\OutboxEvent;
use App\Models\ReportRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    private function api(User $u): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($u->createToken('dev-'.$u->id)->plainTextToken);
    }

    public function test_every_resource_lists_exports_and_opens_its_form(): void
    {
        $admin = $this->person('system_admin');
        $this->actingAs($admin);
        foreach (array_keys(config('hrms_resources')) as $key) {
            $this->assertSame(200, $this->get("/r/$key?q=a")->status(), "list $key");
            $this->assertSame(200, $this->get("/r/$key/export")->baseResponse->getStatusCode(), "export $key");
            $create = $this->get("/r/$key/create")->status();
            $this->assertContains($create, [200, 403], "create $key");
        }
    }

    public function test_every_resource_respects_an_ordinary_employee(): void
    {
        $u = $this->person();
        $this->actingAs($u);
        foreach (config('hrms_resources') as $key => $d) {
            $open = $d['scope'] === 'public' || isset($d['self']) || (($p = Registry::PARENTS[$key] ?? null) && isset(config('hrms_resources')[$p[1]]['self']));
            $this->assertSame($open ? 200 : 403, $this->get("/r/$key")->status(), $key);
            $this->assertSame(403, $this->get("/r/$key/export")->baseResponse->getStatusCode(), "export $key");
        }
    }

    public function test_every_page_opens_for_an_administrator(): void
    {
        $u = $this->person('system_admin');
        $this->actingAs($u);
        foreach (['/', '/attendance', '/attendance/live', '/attendance/register', '/leave/calendar', '/kpi', '/kpi/team', '/kpi/review', '/kpi/assign', '/payroll', '/payslips', '/incentives', '/reports', '/approvals', '/notifications', '/org-chart', '/profile', '/admin/setup', '/admin/users', '/admin/roles', '/admin/settings', '/admin/integrations', '/search?q=sales'] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
    }

    public function test_every_report_builds_and_exports(): void
    {
        Storage::fake('local');
        $admin = $this->person('system_admin');
        $this->person('executive');
        foreach (array_keys(ReportService::REPORTS) as $key) {
            $this->assertSame(200, $this->actingAs($admin)->get("/reports/$key?month=2026-11")->status(), $key);
            $r = app(ReportService::class)->build($admin, $key, ['month' => '2026-11']);
            foreach (app(ReportService::class)->rows($r, 2) as $row) {
                $this->assertCount(count($r['columns']), $row, $key);
            }
        }
        foreach (['xlsx', 'pdf'] as $format) {
            $this->post('/reports/employee_master/export', ['format' => $format])->assertRedirect('/reports');
            $run = ReportRun::query()->latest('id')->first();
            $this->assertSame('ready', $run->status, (string) $run->error);
            Storage::disk('local')->assertExists($run->path);
        }
        $this->actingAs($this->person())->get('/reports/payroll_register')->assertForbidden();
        $this->assertSame([['T'], ['A'], ["'=1+1"]], (new ReportExport('T', ['A'], [['=1+1']]))->array());
    }

    public function test_api_login_me_and_error_format(): void
    {
        $u = $this->person();
        $r = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'Test-password-1', 'device_uuid' => 'phone-1', 'platform' => 'android'])->assertOk();
        $this->withToken($r->json('data.token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.employee.id', $u->employee_id)->assertHeader('X-Request-Id');
        $this->getJson('/api/v1/resources/employees/999999')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        $this->postJson('/api/v1/leave/requests', [])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION')->assertJsonStructure(['error' => ['fields' => ['leave_type_id']], 'request_id']);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($r->json('data.token'))->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_every_api_list_works(): void
    {
        $this->api($this->person('system_admin'));
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'api/v1/') && ! str_contains($route->uri(), '{')) {
                $this->assertSame(200, $this->getJson('/'.$route->uri())->status(), $route->uri());
            }
        }
    }

    public function test_idempotency_key_replays(): void
    {
        $u = $this->person();
        $this->api($u);
        $body = ['title' => 'Call customer', 'owner_id' => $u->employee_id, 'due_date' => '2027-01-10'];
        $a = $this->postJson('/api/v1/resources/tasks', $body, ['Idempotency-Key' => 'abcdefgh-1'])->assertCreated();
        $b = $this->postJson('/api/v1/resources/tasks', $body, ['Idempotency-Key' => 'abcdefgh-1'])->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($a->json('data.id'), $b->json('data.id'));
        $this->assertSame(1, DB::table('tasks')->count());
        $this->postJson('/api/v1/resources/tasks', ['title' => 'Other'] + $body, ['Idempotency-Key' => 'abcdefgh-1'])->assertStatus(422)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    }

    public function test_mobile_expense_is_safe_to_retry(): void
    {
        Storage::fake('local');
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        $this->api($u);
        $body = ['client_uuid' => (string) Str::uuid(), 'title' => 'Travel', 'items' => [['expense_category_id' => $this->id('expense_categories', 'HTL'), 'expense_date' => now('Asia/Kolkata')->toDateString(), 'description' => 'Hotel', 'amount' => '1800', 'receipt_path' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf')]]];
        $a = $this->post('/api/v1/expenses', $body, ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('pending_approval', $a->json('data.status'));
        $this->post('/api/v1/expenses', $body, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.id', $a->json('data.id'));
        $this->assertSame(1, DB::table('expense_claims')->count());
    }

    public function test_outbox_broadcasts_ids_only_and_rolls_back_with_the_change(): void
    {
        Event::fake([RecordChanged::class]);
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        try {
            DB::transaction(function () use ($u) {
                app(Outbox::class)->changed('attendance', 'attendance_days', 1, $u->employee_id);
                throw new \RuntimeException('undo');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, OutboxEvent::query()->count());
        app(Outbox::class)->changed('attendance', 'attendance_days', 7, $u->employee_id);
        Event::assertDispatched(RecordChanged::class, function ($e) use ($u) {
            $channels = array_map(fn ($c) => $c->name, $e->broadcastOn());

            return array_keys($e->broadcastWith()) === ['event_id', 'topic', 'type', 'id', 'at'] && in_array("private-user.$u->id", $channels, true) && in_array('private-team.'.$u->employee->refresh()->reporting_manager_id, $channels, true);
        });
        $this->assertNotNull(OutboxEvent::query()->first()->processed_at);
    }

    public function test_push_uses_fcm_v1_and_cleans_dead_tokens(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $path = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($path, json_encode(['project_id' => 'mspl', 'client_email' => 'a@b.c', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));
        config(['services.fcm.credentials' => $path]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'fcm.googleapis.com/*' => Http::sequence()->push(['name' => 'projects/mspl/messages/1'])->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)]);
        $u = $this->person();
        foreach (['a-good', 'b-dead'] as $t) {
            DeviceToken::query()->create(['user_id' => $u->id, 'device_uuid' => $t, 'platform' => 'android', 'token' => "token-$t"]);
        }
        app(Outbox::class)->notify('task.assigned', [$u->id], ['title' => 'Visit', 'date' => '01/01/2027'], '/r/tasks/1');
        $this->assertSame(['sent', 'failed'], NotificationDelivery::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame('UNREGISTERED', NotificationDelivery::query()->where('status', 'failed')->value('error'));
        $this->assertNull(DeviceToken::query()->where('device_uuid', 'b-dead')->value('token'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/projects/mspl/messages:send') && $r['message']['data']['link'] === '/r/tasks/1');
        unlink($path);
    }

    public function test_a_shared_phone_only_notifies_its_current_user(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $this->api($a)->postJson('/api/v1/devices/register', ['device_uuid' => 'p1', 'platform' => 'android', 'token' => 'T'])->assertCreated();
        $this->api($b)->postJson('/api/v1/devices/register', ['device_uuid' => 'p1', 'platform' => 'android', 'token' => 'T'])->assertCreated();
        $this->assertSame([$b->id], DeviceToken::query()->whereNotNull('token')->pluck('user_id')->all());
    }

    public function test_webhook_signature_and_disabled_adapter(): void
    {
        $i = Integration::query()->where('code', 'sap_b1')->firstOrFail();
        $i->update(['is_enabled' => true, 'webhook_secret' => str_repeat('s', 32)]);
        $body = json_encode(['records' => [['type' => 'sales_invoice', 'id' => '100', 'date' => '2026-11-10', 'data' => ['revenue' => 1]]]]);
        $send = fn (string $sig, int $ts) => $this->call('POST', '/api/v1/integrations/sap_b1/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_TIMESTAMP' => $ts, 'HTTP_X_SIGNATURE' => $sig], $body);
        $send('bad', time())->assertUnauthorized();
        $old = time() - 900;
        $send(hash_hmac('sha256', "$old.$body", str_repeat('s', 32)), $old)->assertUnauthorized();
        $now = time();
        $send(hash_hmac('sha256', "$now.$body", str_repeat('s', 32)), $now)->assertOk()->assertJsonPath('data.stored', 1);
        app(IntegrationManager::class)->sync($i);
        $this->assertStringContainsString('API documentation', $i->refresh()->last_error);
    }

    public function test_import_is_all_or_nothing(): void
    {
        $hr = $this->person('hr_admin');
        $csv = "code,name\nZ1,Zeta\n,Missing code\n";
        $this->actingAs($hr)->post('/r/skills/import', ['file' => UploadedFile::fake()->createWithContent('x.csv', "name,category\nUPS repair,Power\nBattery testing,Power\n")])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('skills')->count());
        $this->post('/r/designations/import', ['file' => UploadedFile::fake()->createWithContent('y.csv', $csv)])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('designations', ['code' => 'Z1']);
    }

    public function test_task_helpdesk_asset_policy_survey_and_training_flows(): void
    {
        Storage::fake('local');
        $hr = $this->person('hr_admin');
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->actingAs($m)->post('/r/tasks', ['title' => 'A', 'owner_id' => $u->employee_id, 'due_date' => '2099-01-01', 'recurrence' => 'weekly'])->assertSessionHasNoErrors();
        $task = DB::table('tasks')->value('id');
        $this->actingAs($u)->put("/r/tasks/$task", ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('2099-01-08', DB::table('tasks')->latest('id')->value('due_date'));
        $this->actingAs($hr)->post("/r/tasks/$task/actions/verify")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 'verified', 'verified_by' => $hr->id]);

        $this->post('/r/assets', ['asset_category_id' => $this->id('asset_categories', 'LAP'), 'branch_id' => $this->branch('MUM'), 'asset_code' => 'L1', 'name' => 'Laptop'])->assertSessionHasNoErrors();
        $asset = DB::table('assets')->value('id');
        $this->post("/r/assets/$asset/actions/assign", ['employee_id' => $u->employee_id])->assertSessionHasNoErrors();
        $as = DB::table('asset_assignments')->value('id');
        $this->actingAs($u)->post("/r/asset_assignments/$as/actions/acknowledge")->assertSessionHasNoErrors();
        $this->post("/r/asset_assignments/$as/actions/return")->assertForbidden();

        $this->actingAs($hr)->post('/r/policies', ['code' => 'P1', 'title' => 'Safety', 'version' => 1, 'content' => 'Be safe', 'effective_from' => '2026-01-01', 'status' => 'draft'])->assertSessionHasNoErrors();
        $policy = DB::table('policies')->value('id');
        $this->actingAs($u)->get("/policies/$policy")->assertNotFound();
        $this->actingAs($hr)->post("/r/policies/$policy/actions/publish")->assertSessionHasNoErrors();
        $this->actingAs($u)->get("/policies/$policy")->assertOk();
        $this->post("/policies/$policy/acknowledge")->assertSessionHasNoErrors();
        $this->post("/policies/$policy/acknowledge");
        $this->assertSame(1, DB::table('policy_acknowledgements')->count());

        $this->actingAs($hr)->post('/r/surveys', ['title' => 'Pulse', 'opens_on' => '2026-01-01', 'closes_on' => '2099-01-01', 'is_anonymous' => true, 'status' => 'open'])->assertSessionHasNoErrors();
        $this->post('/r/survey_questions', ['survey_id' => 1, 'question' => 'Happy?', 'type' => 'rating'])->assertRedirect();
        $s = DB::table('surveys')->value('id');
        $this->actingAs($u)->post("/surveys/$s", ['answers' => ['1' => '5']]);
        $this->post("/surveys/$s", ['answers' => ['1' => '1']]);
        $this->assertSame([1, null], [DB::table('survey_responses')->count(), DB::table('survey_responses')->value('employee_id')]);
        $this->actingAs($hr)->get("/surveys/$s")->assertInertia(fn ($p) => $p->where('results.hidden', true));
    }

    public function test_self_grants_are_refused(): void
    {
        $it = $this->person('it_admin');
        $u = $this->person();
        $row = fn (int $id, string $p) => ['user_id' => $id, 'permission' => $p, 'starts_at' => '2026-01-01 00:00', 'ends_at' => '2099-01-01 00:00', 'reason' => 'x'];
        $this->actingAs($it)->post('/r/temporary_permissions', $row($it->id, 'field.salary'))->assertSessionHasErrors('user_id');
        $this->post('/r/temporary_permissions', $row($u->id, 'field.salary'))->assertSessionHasErrors('permission');
        $this->get('/r/user_data_scopes/create')->assertForbidden();
        $m = $this->person('functional_manager');
        $this->actingAs($m)->post('/r/approval_delegations', ['delegator_id' => $it->id, 'delegate_id' => $u->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-05'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('approval_delegations', ['delegator_id' => $m->id, 'delegate_id' => $u->id]);
    }

    public function test_dashboards_for_every_level(): void
    {
        $head = $this->person('department_head');
        $m = $this->person('functional_manager', $head->employee);
        $u = $this->person('executive', $m->employee);
        foreach (['management' => 'management', 'hr_admin' => 'hr', 'finance_admin' => 'finance'] as $role => $level) {
            $this->actingAs($this->person($role))->get('/')->assertInertia(fn ($p) => $p->where('dash.level', $level)->has('dash.branches'));
        }
        $this->actingAs($m)->get('/')->assertInertia(fn ($p) => $p->where('dash.level', 'manager')->has('dash.team', 2)->missing('dash.payroll_trend'));
        $this->actingAs($u)->get('/')->assertInertia(fn ($p) => $p->where('dash.level', 'employee')->missing('dash.team')->missing('dash.cards'));
        $this->assertSame(3, Employee::query()->whereIn('id', [$head->employee_id, $m->employee_id, $u->employee_id])->count());
    }
}
