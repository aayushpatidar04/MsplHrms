<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSkill extends BaseModel
{
    protected $table = 'employee_skills';

    protected $casts = [
        'level' => 'integer',
        'required_level' => 'integer',
        'certified' => 'boolean',
        'assessed_on' => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'skill_id');
    }
}
