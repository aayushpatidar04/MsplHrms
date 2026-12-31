<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends BaseModel
{
    protected $table = 'certifications';

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'expires_on' => 'date:Y-m-d',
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
