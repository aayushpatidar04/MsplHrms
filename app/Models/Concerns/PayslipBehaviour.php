<?php

namespace App\Models\Concerns;

use LogicException;

/** A payslip is frozen once it leaves draft; corrections go through payroll adjustments. */
trait PayslipBehaviour
{
    protected static function bootPayslipBehaviour(): void
    {
        static::updating(function ($payslip) {
            if ($payslip->getOriginal('status') !== 'draft' && array_diff(array_keys($payslip->getDirty()), ['status', 'published_at', 'updated_at'])) {
                throw new LogicException('Finalised payslips cannot be changed. Post an adjustment instead.');
            }
        });
        static::deleting(function ($payslip) {
            if ($payslip->status !== 'draft') {
                throw new LogicException('Finalised payslips cannot be deleted.');
            }
        });
    }
}
