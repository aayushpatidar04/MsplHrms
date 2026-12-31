<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends BaseModel
{
    protected $table = 'job_applications';

    protected $casts = [
        'score' => 'decimal:2',
        'applied_on' => 'date:Y-m-d',
    ];

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class, 'vacancy_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class, 'job_application_id');
    }

    public function jobOffers(): HasMany
    {
        return $this->hasMany(JobOffer::class, 'job_application_id');
    }
}
