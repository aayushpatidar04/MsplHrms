<?php

use App\Domain\Attendance\AttendanceService;
use App\Domain\Workflow\WorkflowEngine;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Support\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

// One contender in the race tests: php worker.php submit <leaveRequestId> | approve <taskId> <userId> | punch <employeeId>
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
while (microtime(true) < (float) getenv('START_AT')) {
    usleep(200);
}
try {
    match ($argv[1]) {
        'submit' => app(WorkflowEngine::class)->submit(LeaveRequest::findOrFail($argv[2]), 'leave', User::where('employee_id', LeaveRequest::find($argv[2])->employee_id)->first()),
        'approve' => app(WorkflowEngine::class)->act(WorkflowTask::findOrFail($argv[2]), User::findOrFail($argv[3]), 'approve'),
        'punch' => app(AttendanceService::class)->punch(Employee::findOrFail($argv[2]), ['uuid' => (string) Str::uuid(), 'type' => 'in', 'source' => 'web']),
    };
    echo 'ok';
} catch (BusinessRuleException $e) {
    echo $e->errorCode;
}
