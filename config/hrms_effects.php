<?php

use App\Domain\Effects as E;
use App\Domain\Leave\LeaveService;
use App\Domain\Payroll\PayrollService;

// request type => class that validates the request and applies the result once it is fully approved
return [
    'leave' => LeaveService::class,
    'payroll' => PayrollService::class,
    'attendance' => E\AttendanceEffect::class, 'outdoor_duty' => E\AttendanceEffect::class, 'shift_change' => E\AttendanceEffect::class,
    'expense' => E\ExpenseEffect::class,
    'expense_advance' => E\AmountEffect::class, 'travel' => E\AmountEffect::class, 'manpower' => E\AmountEffect::class, 'incentive' => E\AmountEffect::class,
    'asset' => E\AmountEffect::class, 'payroll_adjustment' => E\AmountEffect::class, 'loan' => E\AmountEffect::class,
    'offer' => E\OfferEffect::class, 'confirmation' => E\ConfirmationEffect::class, 'appraisal' => E\AppraisalEffect::class, 'movement' => E\MovementEffect::class,
    'resignation' => E\ResignationEffect::class, 'disciplinary' => E\DisciplinaryEffect::class,
    'training' => E\SimpleEffect::class, 'settlement' => E\SimpleEffect::class,
];
