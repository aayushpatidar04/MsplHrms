<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recognition extends BaseModel
{
    protected $table = 'recognitions';

    protected $casts = [
        'is_public' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function givenBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'given_by_id');
    }
}
