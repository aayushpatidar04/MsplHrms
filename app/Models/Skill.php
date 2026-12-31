<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Skill extends BaseModel
{
    protected $table = 'skills';

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function employeeSkills(): HasMany
    {
        return $this->hasMany(EmployeeSkill::class, 'skill_id');
    }

    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class, 'skill_id');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(Certification::class, 'skill_id');
    }
}
