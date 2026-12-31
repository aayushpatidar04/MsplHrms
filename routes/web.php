<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResourceController;
use App\Http\Middleware\EnsureAccountReady;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:200,1');
    Route::get('two-factor', [AuthController::class, 'twoFactor'])->name('two-factor');
    Route::post('two-factor', [AuthController::class, 'verifyTwoFactor'])->middleware('throttle:60,1');
    Route::get('forgot-password', [AuthController::class, 'forgot']);
    Route::post('forgot-password', [AuthController::class, 'sendLink'])->middleware('throttle:5,1');
    Route::get('reset-password/{token}', [AuthController::class, 'reset'])->name('password.reset');
    Route::post('reset-password', [AuthController::class, 'storeReset'])->middleware('throttle:5,1');
});

Route::middleware(['auth', EnsureAccountReady::class])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [HomeController::class, 'dashboard'])->name('home');
    Route::post('unit', [HomeController::class, 'unit']);
    Route::get('search', [HomeController::class, 'search']);
    Route::get('org-chart', [HomeController::class, 'orgChart']);
    Route::get('notifications', [HomeController::class, 'notifications']);
    Route::post('notifications/read/{id?}', [HomeController::class, 'readNotification'])->whereNumber('id');
    Route::get('policies/{id}', [HomeController::class, 'policy'])->whereNumber('id');
    Route::post('policies/{id}/acknowledge', [HomeController::class, 'acknowledgePolicy'])->whereNumber('id');
    Route::get('surveys/{id}', [HomeController::class, 'survey'])->whereNumber('id');
    Route::post('surveys/{id}', [HomeController::class, 'answerSurvey'])->whereNumber('id');

    Route::controller(ProfileController::class)->prefix('profile')->group(function () {
        Route::get('/', 'show')->name('profile');
        Route::put('password', 'password');
        Route::post('two-factor', 'enableTwoFactor')->middleware('throttle:10,1');
        Route::delete('two-factor', 'disableTwoFactor');
        Route::delete('devices/{id}', 'revokeDevice')->whereNumber('id');
        Route::put('preferences', 'preferences');
    });

    Route::controller(ApprovalController::class)->prefix('approvals')->group(function () {
        Route::get('/', 'index');
        Route::post('bulk', 'bulkApprove');
        Route::post('{task}/delegate', 'delegate')->whereNumber('task');
        Route::post('{task}/{action}', 'act')->whereNumber('task')->whereIn('action', ['approve', 'reject', 'return', 'clarify']);
    });

    Route::controller(AttendanceController::class)->group(function () {
        Route::get('attendance', 'index');
        Route::post('attendance/punch', 'punch');
        Route::get('attendance/live', 'live');
        Route::get('attendance/register', 'register');
        Route::post('attendance/{action}', 'lock')->whereIn('action', ['lock', 'unlock']);
        Route::get('leave/calendar', 'leaveCalendar');
    });

    Route::controller(KpiController::class)->prefix('kpi')->group(function () {
        Route::get('/', 'mine');
        Route::post('entries', 'entries');
        Route::post('entries/{id}/seen', 'noteSeen')->whereNumber('id');
        Route::get('review', 'review');
        Route::post('review', 'decide');
        Route::get('team', 'team');
        Route::get('assign', 'assignForm');
        Route::post('assign', 'assign');
        Route::get('previous', 'previous');
        Route::get('sheets/{id}', 'sheet')->whereNumber('id');
        Route::put('sheets/{id}/lines', 'updateLines')->whereNumber('id');
        Route::post('sheets/{id}/status', 'status')->whereNumber('id');
        Route::get('sheets/{id}/export', 'export')->whereNumber('id');
    });

    Route::controller(PayrollController::class)->group(function () {
        Route::get('payroll', 'index');
        Route::post('payroll', 'open');
        Route::get('payroll/{id}', 'show')->whereNumber('id');
        Route::post('payroll/{id}/{action}', 'action')->whereNumber('id')->whereIn('action', ['calculate', 'verify', 'submit', 'publish']);
        Route::get('payroll/{id}/bank-file', 'bankFile')->whereNumber('id');
        Route::get('payslips', 'payslips');
        Route::get('payslips/{id}', 'payslip')->whereNumber('id');
        Route::get('payslips/{id}/pdf', 'pdf')->whereNumber('id');
        Route::get('incentives', 'incentives');
        Route::post('incentives/run', 'runIncentives');
    });

    Route::controller(ReportController::class)->prefix('reports')->group(function () {
        Route::get('/', 'index');
        Route::get('files/{id}', 'download')->whereNumber('id');
        Route::get('{key}', 'show');
        Route::post('{key}/export', 'export');
    });

    Route::controller(AdminController::class)->prefix('admin')->group(function () {
        Route::get('setup', 'setup');
        Route::get('users', 'users');
        Route::put('users/{user}', 'updateUser');
        Route::post('users/{user}/reset-two-factor', 'resetTwoFactor');
        Route::get('roles', 'roles');
        Route::post('roles/{role?}', 'saveRole');
        Route::get('settings', 'settings');
        Route::post('settings', 'saveSettings');
        Route::get('integrations', 'integrations');
        Route::put('integrations/{integration}', 'saveIntegration');
        Route::post('integrations/{integration}/sync', 'syncIntegration');
        Route::post('appraisal-cycles/{cycle}/open', 'openAppraisals');
    });

    Route::controller(FileController::class)->prefix('files')->name('files.')->group(function () {
        Route::get('download', 'download')->middleware('signed')->name('download');
        Route::get('attachments/{id}', 'attachment')->whereNumber('id')->name('attachment');
        Route::get('kpi-proof/{entry}/{index}', 'proof')->whereNumber(['entry', 'index'])->name('proof');
        Route::get('letters/{id}', 'letter')->whereNumber('id')->name('letter');
        Route::get('{resource}/{id}/{column}', 'record')->whereNumber('id')->name('record');
    });

    Route::get('lookup/{table}', [ResourceController::class, 'lookup']);
    Route::controller(ResourceController::class)->prefix('r/{resource}')->group(function () {
        Route::get('/', 'index');
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::get('export', 'export');
        Route::get('import-template', 'importTemplate');
        Route::post('import', 'import');
        Route::post('filters', 'saveFilter');
        Route::post('bulk-deactivate', 'bulkDeactivate');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::get('{id}/edit', 'edit')->whereNumber('id');
        Route::match(['put', 'post'], '{id}', 'update')->whereNumber('id');
        Route::post('{id}/deactivate', 'deactivate')->whereNumber('id');
        Route::post('{id}/submit', 'submit')->whereNumber('id');
        Route::post('{id}/withdraw', 'withdraw')->whereNumber('id');
        Route::post('{id}/comments', 'comment')->whereNumber('id');
        Route::post('{id}/attachments', 'attach')->whereNumber('id');
        Route::post('{id}/actions/{action}', 'action')->whereNumber('id');
    });
});
