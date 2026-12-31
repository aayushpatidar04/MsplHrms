<?php

namespace App\Models\Concerns;

trait AttendancePunchBehaviour
{
    use ImmutableRecord;

    protected function mutableColumns(): array
    {
        return ['verification_status', 'verified_by', 'remarks'];
    }
}
