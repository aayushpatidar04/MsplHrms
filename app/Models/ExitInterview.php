<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExitInterview extends BaseModel
{
    protected $table = 'exit_interviews';

    protected $casts = [
        'conducted_on' => 'date:Y-m-d',
        'would_rejoin' => 'boolean',
    ];

    public function resignation(): BelongsTo
    {
        return $this->belongsTo(Resignation::class, 'resignation_id');
    }

    public function conductedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'conducted_by_id');
    }
}
