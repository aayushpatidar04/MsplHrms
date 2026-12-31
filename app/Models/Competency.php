<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Competency extends BaseModel
{
    protected $table = 'competencies';

    protected $casts = [
        'max_score' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scores(): HasMany
    {
        return $this->hasMany(AppraisalScore::class, 'competency_id');
    }
}
