<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyQuestion extends BaseModel
{
    protected $table = 'survey_questions';

    protected $casts = [
        'options' => 'array',
        'sequence' => 'integer',
    ];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class, 'survey_id');
    }
}
