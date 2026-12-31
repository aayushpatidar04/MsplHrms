<?php

use App\Domain\Security\DataScope;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Payloads carry ids only, but a channel still opens only to people who could see the records themselves.
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->is_active && $user->id === $id);
Broadcast::channel('company.{id}', fn (User $user, int $id) => $user->allows('attendance.view') && (app(DataScope::class)->seesEveryone($user) || $user->dataScopes()->where(['scope_type' => 'company', 'scope_id' => $id])->exists()));
Broadcast::channel('branch.{id}', function (User $user, int $id) {
    $ids = app(DataScope::class)->branchIds($user);

    return $user->allows('attendance.view') && ($ids === null || ($user->dataScopes()->where(['scope_type' => 'branch', 'scope_id' => $id])->exists() && in_array($id, $ids, true)));
});
Broadcast::channel('department.{id}', function (User $user, int $id) {
    $scope = app(DataScope::class);

    if (! $user->allows('attendance.view') || $scope->seesEveryone($user)) {
        return $user->allows('attendance.view');
    }
    $people = Employee::query()->working()->where('department_id', $id)->pluck('id');

    // Only when every member of the department is inside the user's reach.
    return $people->isNotEmpty() && $people->every(fn ($e) => $scope->canSeeEmployee($user, (int) $e));
});
Broadcast::channel('team.{managerId}', fn (User $user, int $managerId) => $user->employee_id === $managerId);
