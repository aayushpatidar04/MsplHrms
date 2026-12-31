<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentBranch extends BaseModel
{
    protected $table = 'department_branch';

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function headEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_employee_id');
    }
}
