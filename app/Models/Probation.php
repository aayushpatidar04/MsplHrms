<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Probation extends BaseModel
{
    protected $table = 'probations';

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'original_end_date' => 'date:Y-m-d',
        'confirmed_on' => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProbationReview::class, 'probation_id');
    }

    public function confirmationRequests(): HasMany
    {
        return $this->hasMany(ConfirmationRequest::class, 'probation_id');
    }
}
