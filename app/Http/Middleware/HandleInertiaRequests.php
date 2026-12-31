<?php

namespace App\Http\Middleware;

use App\Domain\Resources\Access;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\HrmsNotification;
use App\Models\WorkflowTask;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return parent::share($request) + [
            'flash' => fn () => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error')],
            'auth' => fn () => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'employee_id' => $user->employee_id, 'permissions' => $user->permissionNames(), 'roles' => $user->getRoleNames()] : null,
            'counts' => fn () => $user ? ['notifications' => HrmsNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(), 'approvals' => WorkflowTask::query()->where('assignee_id', $user->id)->where('status', 'pending')->count()] : null,
            'nav' => fn () => $user ? collect(config('hrms_resources'))->filter(fn ($d, $k) => app(Access::class)->mayList($user, $k))->map(fn ($d, $k) => ['key' => $k, 'label' => $d['label'], 'module' => $d['module']])->values() : [],
            'units' => fn () => $user && $user->allows('employees.view') ? ['companies' => Company::query()->get(['id', 'name']), 'branches' => Branch::query()->where('is_active', true)->get(['id', 'name', 'company_id']), 'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']), 'selected' => (object) $request->session()->get('unit', [])] : null,
        ];
    }
}
