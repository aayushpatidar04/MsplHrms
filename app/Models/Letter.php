<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Letter extends BaseModel
{
    protected $table = 'letters';

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'acknowledged_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function jobOffer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    public function letterTemplate(): BelongsTo
    {
        return $this->belongsTo(LetterTemplate::class, 'letter_template_id');
    }

    public function issuedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
