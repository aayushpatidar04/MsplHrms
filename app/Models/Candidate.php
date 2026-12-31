<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends BaseModel
{
    protected $table = 'candidates';

    protected $casts = [
        'experience_years' => 'decimal:2',
        'current_ctc' => 'decimal:2',
        'expected_ctc' => 'decimal:2',
        'notice_days' => 'integer',
    ];

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'candidate_id');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(CandidateCommunication::class, 'candidate_id');
    }
}
