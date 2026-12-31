<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobDescription extends BaseModel
{
    protected $table = 'job_descriptions';

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class, 'job_description_id');
    }
}
