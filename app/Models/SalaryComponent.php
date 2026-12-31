<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryComponent extends BaseModel
{
    protected $table = 'salary_components';

    protected $casts = [
        'percent' => 'decimal:2',
        'is_wage' => 'boolean',
        'is_taxable' => 'boolean',
        'prorate' => 'boolean',
        'in_ctc' => 'boolean',
        'sequence' => 'integer',
        'is_active' => 'boolean',
    ];

    public function salaryStructureItems(): HasMany
    {
        return $this->hasMany(SalaryStructureItem::class, 'salary_component_id');
    }

    public function employeeSalaryItems(): HasMany
    {
        return $this->hasMany(EmployeeSalaryItem::class, 'salary_component_id');
    }
}
