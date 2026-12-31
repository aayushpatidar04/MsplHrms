<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateCommunication extends BaseModel
{
    protected $table = 'candidate_communications';

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }
}
