<?php

use App\Http\Controllers\Api\InboundController;
use App\Http\Controllers\Api\ResourceApiController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\WorkController;
use App\Http\Middleware\EnsureAccountReady;
use App\Http\Middleware\Idempotent;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function () {
    Route::post('auth/login', [SessionController::class, 'login'])->middleware('throttle:200,1');
    Route::post('auth/forgot-password', [SessionController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('integrations/{code}/webhook', [InboundController::class, 'webhook'])->middleware('throttle:120,1');
    Route::post('biometric/punches', [InboundController::class, 'biometric'])->middleware('throttle:120,1');

    Route::middleware(['auth:sanctum', EnsureAccountReady::class, 'throttle:api', Idempotent::class])->group(function () {
        Route::post('auth/logout', [SessionController::class, 'logout']);
        Route::get('me', [SessionController::class, 'me']);
        Route::get('dashboard', [SessionController::class, 'dashboard']);
        Route::post('devices/register', [SessionController::class, 'registerDevice']);
        Route::delete('devices/{id}', [SessionController::class, 'removeDevice'])->whereNumber('id');

        Route::post('attendance/{direction}', [WorkController::class, 'punch'])->whereIn('direction', ['check-in', 'check-out', 'break-start', 'break-end']);
        Route::get('attendance/history', [WorkController::class, 'attendance']);
        Route::get('leave/balance', [WorkController::class, 'leaveBalance']);
        // Create-and-submit shortcuts and their lists
        foreach (['attendance/regularizations' => 'attendance_regularizations', 'attendance/outdoor-duties' => 'outdoor_duties', 'leave/requests' => 'leave_requests', 'loans' => 'loans', 'assets/requests' => 'asset_requests', 'resignations' => 'resignations'] as $path => $resource) {
            Route::post($path, [WorkController::class, 'request'])->defaults('resource', $resource);
            Route::get($path, [ResourceApiController::class, 'index'])->defaults('resource', $resource);
        }
        Route::get('approvals/pending', [WorkController::class, 'approvals']);
        Route::post('approvals/{task}/{action}', [WorkController::class, 'decide'])->whereNumber('task')->whereIn('action', ['approve', 'reject', 'return', 'clarify']);
        Route::get('notifications', [WorkController::class, 'notifications']);
        Route::patch('notifications/{id}/read', [WorkController::class, 'read'])->whereNumber('id');
        Route::post('notifications/read-all', [WorkController::class, 'read']);
        Route::get('payroll/payslips', [WorkController::class, 'payslips']);
        Route::get('payroll/payslips/{id}', [WorkController::class, 'payslip'])->whereNumber('id');
        Route::get('kpi/my-performance', [WorkController::class, 'kpi']);
        Route::post('kpi/entries', [WorkController::class, 'kpiEntries']);
        Route::get('kpi/review', [WorkController::class, 'kpiReview']);
        Route::post('kpi/review', [WorkController::class, 'kpiDecide']);
        Route::post('expenses', [WorkController::class, 'expense']);
        foreach (['expenses' => 'expense_claims', 'incentives' => 'incentive_payouts', 'tasks' => 'tasks', 'announcements' => 'announcements', 'helpdesk/tickets' => 'tickets', 'documents' => 'employee_documents', 'assets' => 'asset_assignments', 'trainings' => 'training_nominations'] as $path => $resource) {
            Route::get($path, [ResourceApiController::class, 'index'])->defaults('resource', $resource);
        }
        Route::get('team/attendance', [WorkController::class, 'teamAttendance']);
        Route::get('team/performance', [WorkController::class, 'teamPerformance']);

        // Every record type of all 30 modules
        Route::get('resources', [ResourceApiController::class, 'catalogue']);
        Route::get('lookup/{table}', [ResourceApiController::class, 'lookup']);
        Route::prefix('resources/{resource}')->group(function () {
            Route::get('/', [ResourceApiController::class, 'index']);
            Route::post('/', [ResourceApiController::class, 'store']);
            Route::get('form', [ResourceApiController::class, 'form']);
            Route::get('{id}', [ResourceApiController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], '{id}', [ResourceApiController::class, 'update'])->whereNumber('id');
            Route::post('{id}/submit', [ResourceApiController::class, 'submit'])->whereNumber('id');
            Route::post('{id}/withdraw', [ResourceApiController::class, 'withdraw'])->whereNumber('id');
            Route::post('{id}/actions/{action}', [ResourceApiController::class, 'action'])->whereNumber('id');
        });
    });
});
