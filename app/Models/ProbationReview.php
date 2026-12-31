<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProbationReview extends BaseModel
{
    protected $table = 'probation_reviews';

    protected $casts = [
        'day_mark' => 'integer',
        'due_date' => 'date:Y-m-d',
        'rating' => 'decimal:2',
        'submitted_at' => 'datetime',
    ];

    public function probation(): BelongsTo
    {
        return $this->belongsTo(Probation::class, 'probation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_id');
    }
}
