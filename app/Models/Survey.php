<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends BaseModel
{
    protected $table = 'surveys';

    protected $casts = [
        'opens_on' => 'date:Y-m-d',
        'closes_on' => 'date:Y-m-d',
        'is_anonymous' => 'boolean',
    ];

    public function questions(): HasMany
    {
        return $this->hasMany(SurveyQuestion::class, 'survey_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class, 'survey_id');
    }
}
