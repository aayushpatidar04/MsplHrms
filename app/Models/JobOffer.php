<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOffer extends BaseModel
{
    protected $table = 'job_offers';

    protected $casts = [
        'annual_ctc' => 'decimal:2',
        'joining_date' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'accepted_at' => 'datetime',
    ];

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function letters(): HasMany
    {
        return $this->hasMany(Letter::class, 'job_offer_id');
    }
}
