<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;

trait EmployeeBehaviour
{
    use HasFactory;

    public const WORKING = ['active', 'probation', 'confirmed', 'notice_period'];

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'employee_id');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function label(): string
    {
        return $this->full_name.' ('.$this->employee_code.')';
    }

    public function scopeWorking(Builder $query): void
    {
        $query->whereIn('employees.status', self::WORKING);
    }
}
