<?php

namespace App\Http\Controllers;

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Lifecycle\LifecycleService;
use App\Jobs\SyncIntegration;
use App\Models\AppraisalCycle;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Integration;
use App\Models\User;
use App\Support\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class AdminController extends Controller
{
    private function allow(Request $request, string $permission): void
    {
        abort_unless($request->user()->allows($permission), 403);
    }

    public function users(Request $request): Response
    {
        $this->allow($request, 'access.view');

        return Inertia::render('admin/Users', [
            'users' => User::query()->with(['roles:id,name', 'employee', 'dataScopes'])->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))->orderBy('name')->paginate(25)->withQueryString()
                ->through(fn ($u) => $u->only(['id', 'name', 'email', 'is_active', 'last_login_at']) + ['two_factor' => (bool) $u->two_factor_confirmed_at, 'roles' => $u->roles->pluck('name'), 'employee' => $u->employee?->label(), 'scopes' => $u->dataScopes->map(fn ($s) => ['type' => $s->scope_type, 'id' => $s->scope_id])]),
            'roles' => collect(config('hrms.roles'))->map(fn ($r, $k) => ['name' => $k, 'label' => $r[0]])->values()->concat(Role::query()->whereNotIn('name', array_keys(config('hrms.roles')))->get()->map(fn ($r) => ['name' => $r->name, 'label' => Str::headline($r->name)])),
            'can' => ['edit' => $request->user()->allows('access.edit')],
            'scopeUnits' => ['branch' => Branch::query()->get(['id', 'name']), 'department' => DB::table('departments')->orderBy('name')->get(['id', 'name']), 'company' => Company::query()->get(['id', 'name']), 'job_function' => DB::table('job_functions')->get(['id', 'name'])],
        ]);
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $this->allow($request, 'access.edit');
        $d = $request->validate(['is_active' => 'required|boolean', 'roles' => 'array', 'roles.*' => 'exists:roles,name', 'scopes' => 'array', 'scopes.*.type' => 'required|in:company_all,company,branch,department,job_function,direct_reports,indirect_reports,team,self,employee', 'scopes.*.id' => 'nullable|integer']);
        $me = $request->user();
        abort_if($user->id === $me->id, 422, 'Someone else must change your own access.');
        $privileged = config('hrms.privileged_roles');
        $changed = array_merge(array_diff($d['roles'], $user->getRoleNames()->all()), array_diff($user->getRoleNames()->all(), $d['roles']));
        if (! $me->hasRole('system_admin')) {
            abort_if(array_intersect($changed, $privileged) !== [] || $user->hasAnyRole($privileged), 403, 'Only a System Administrator can change privileged logins.');
            abort_if(collect($d['scopes'])->contains('type', 'company_all'), 403, 'Only a System Administrator can grant organisation-wide access.');
        }
        DB::transaction(function () use ($user, $d) {
            $old = ['roles' => $user->getRoleNames()->all(), 'scopes' => $user->dataScopes()->get(['scope_type', 'scope_id'])->toArray()];
            $user->syncRoles($d['roles']);
            $user->dataScopes()->delete();
            foreach ($d['scopes'] as $s) {
                $user->dataScopes()->create(['scope_type' => $s['type'], 'scope_id' => $s['id'] ?? null]);
            }
            $user->forceFill(['is_active' => $d['is_active']])->save();
            if (! $d['is_active']) {
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            AuditLog::record('access_changed', 'users', $user->id, $old, Arr::only($d, ['roles', 'scopes', 'is_active']), 'access');
        });

        return back()->with('success', 'Access updated.');
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('system_admin') && $user->id !== $request->user()->id, 403);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        AuditLog::record('two_factor_reset', 'users', $user->id, module: 'access');

        return back()->with('success', 'Two-step sign-in was reset for '.$user->name.'.');
    }

    public function roles(Request $request): Response
    {
        $this->allow($request, 'access.view');

        return Inertia::render('admin/Roles', ['roles' => Role::query()->with('permissions:id,name')->withCount('users')->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'label' => config("hrms.roles.$r->name.0") ?? Str::headline($r->name), 'users' => $r->users_count, 'permissions' => $r->permissions->pluck('name')]),
            'modules' => config('hrms.modules'), 'actions' => config('hrms.actions'), 'fields' => config('hrms.field_permissions'), 'can' => ['edit' => $request->user()->hasRole('system_admin')]]);
    }

    public function saveRole(Request $request, ?Role $role = null): RedirectResponse
    {
        abort_unless($request->user()->hasRole('system_admin'), 403);
        $d = $request->validate(['name' => ($role ? 'nullable' : 'required|unique:roles,name').'|string|regex:/^[a-z][a-z_]{2,40}$/', 'permissions' => 'array', 'permissions.*' => 'exists:permissions,name']);
        abort_if($role?->name === 'system_admin', 422, 'The System Administrator role cannot be reduced.');
        $role ??= Role::query()->create(['name' => $d['name'], 'guard_name' => 'web']);
        $old = $role->permissions->pluck('name')->all();
        $role->syncPermissions($d['permissions'] ?? []);
        AuditLog::record('role_changed', 'roles', $role->id, ['permissions' => array_values(array_diff($old, $d['permissions'] ?? []))], ['permissions' => array_values(array_diff($d['permissions'] ?? [], $old))], 'access');

        return back()->with('success', 'Role saved.');
    }

    public function settings(Request $request): Response
    {
        $this->allow($request, 'settings.view');
        $company = $request->integer('company') ?: (int) Company::query()->value('id');
        $branch = $request->integer('branch') ?: null;

        return Inertia::render('admin/Settings', ['company' => $company, 'branch' => $branch, 'companies' => Company::query()->get(['id', 'name']), 'branches' => Branch::query()->where('company_id', $company)->get(['id', 'name']),
            'groups' => collect(config('hrms.settings'))->except('setup')->map(fn ($g, $name) => collect($g)->map(fn ($default, $key) => ['key' => $key, 'label' => Str::ucfirst(str_replace('_', ' ', $key)), 'value' => Setting::get("$name.$key", $company, $branch), 'default' => $default, 'type' => is_bool($default) ? 'boolean' : (is_int($default) ? 'integer' : 'string')])->values()), 'can' => ['edit' => $request->user()->allows('settings.edit')]]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->allow($request, 'settings.edit');
        $d = $request->validate(['company' => 'required|exists:companies,id', 'branch' => 'nullable|exists:branches,id', 'values' => 'required|array']);
        foreach ($d['values'] as $path => $value) {
            $default = config('hrms.settings.'.$path);
            abort_if($default === null || str_starts_with($path, 'setup.'), 422);
            // Switching off a payroll safeguard is an administrator's decision, not a routine setting.
            abort_if(str_starts_with($path, 'payroll.require_') && ! $value && ! $request->user()->hasRole('system_admin'), 403, 'Only a System Administrator can switch off payroll safeguards.');
            Setting::put($path, is_bool($default) ? (bool) $value : (is_int($default) ? (int) $value : (string) $value), (int) $d['company'], $d['branch'] ? (int) $d['branch'] : null);
        }

        return back()->with('success', 'Settings saved.');
    }

    public function setup(Request $request): Response
    {
        $this->allow($request, 'settings.edit');
        $steps = [
            ['title' => 'Company details', 'text' => 'Name, PAN, TAN, PF and ESIC codes, financial year.', 'link' => '/r/companies', 'done' => Company::query()->whereNotNull('pan')->exists()],
            ['title' => 'Branches', 'text' => 'Address, state and GPS position with radius for attendance.', 'link' => '/r/branches', 'done' => Branch::query()->where('is_active', true)->whereNull('latitude')->doesntExist()],
            ['title' => 'Departments and heads', 'text' => 'Heads receive approvals for their department and branch.', 'link' => '/r/departments', 'done' => DB::table('departments')->whereNotNull('head_employee_id')->exists() || DB::table('department_branch')->whereNotNull('head_employee_id')->exists()],
            ['title' => 'KPI software data', 'text' => 'Run "php artisan kpi:import" on the server to bring people, KPIs and history across.', 'link' => '/kpi/team', 'done' => DB::table('kpi_sheets')->where('source', 'legacy')->exists()],
            ['title' => 'Employees', 'text' => 'Joining dates, designations, grades and reporting managers.', 'link' => '/r/employees', 'done' => DB::table('employees')->whereIn('status', ['active', 'confirmed', 'probation'])->whereNull('joining_date')->doesntExist() && DB::table('employees')->exists()],
            ['title' => 'Shifts and holidays', 'text' => 'Check timings, weekly offs and the holiday list for each state.', 'link' => '/r/shifts', 'done' => DB::table('holidays')->exists()],
            ['title' => 'Leave policies', 'text' => 'Annual quota, accrual and carry forward.', 'link' => '/r/leave_policies', 'done' => DB::table('leave_policies')->exists()],
            ['title' => 'Statutory tables', 'text' => 'Confirm each rate against the official notification. Payroll cannot be approved until this is done.', 'link' => '/r/statutory_rules', 'done' => DB::table('statutory_rules')->whereNull('verified_at')->doesntExist()],
            ['title' => 'Approval workflows', 'text' => 'Check who approves what and the escalation times.', 'link' => '/r/workflow_definitions', 'done' => DB::table('workflow_definitions')->exists()],
            ['title' => 'Notifications', 'text' => 'Wording and channels for each event.', 'link' => '/r/notification_templates', 'done' => DB::table('notification_templates')->exists()],
        ];

        return Inertia::render('admin/Setup', ['steps' => $steps]);
    }

    public function integrations(Request $request): Response
    {
        $this->allow($request, 'integrations.view');

        return Inertia::render('admin/Integrations', ['items' => Integration::query()->orderBy('id')->get()->map(fn ($i) => $i->only(['id', 'code', 'name', 'base_url', 'is_enabled', 'sync_cron', 'last_success_at', 'last_error']) + ['has_credentials' => (bool) $i->credentials, 'adapter' => app(IntegrationManager::class)->adapter($i)->describe(), 'logs' => DB::table('integration_logs')->where('integration_id', $i->id)->latest('id')->limit(5)->get()]),
            'can' => ['edit' => $request->user()->allows('integrations.edit')]]);
    }

    public function saveIntegration(Request $request, Integration $integration): RedirectResponse
    {
        $this->allow($request, 'integrations.edit');
        $d = $request->validate(['base_url' => 'nullable|url:https', 'credentials' => 'nullable|string|max:4000', 'webhook_secret' => 'nullable|string|min:20|max:200', 'is_enabled' => 'boolean', 'sync_cron' => 'nullable|string|max:50']);
        $integration->update(array_filter($d, fn ($v, $k) => ! (in_array($k, ['credentials', 'webhook_secret'], true) && ! $v), ARRAY_FILTER_USE_BOTH));

        return back()->with('success', 'Integration saved.');
    }

    public function syncIntegration(Request $request, Integration $integration): RedirectResponse
    {
        $this->allow($request, 'integrations.edit');
        SyncIntegration::dispatch($integration->id);

        return back()->with('success', 'Synchronisation started.');
    }

    public function openAppraisals(Request $request, AppraisalCycle $cycle, LifecycleService $lifecycle): RedirectResponse
    {
        $this->allow($request, 'appraisal.create');

        return back()->with('success', $lifecycle->openAppraisals($cycle).' appraisals opened with KPI averages filled in.');
    }
}
