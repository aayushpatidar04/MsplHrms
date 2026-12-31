<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suggestion extends BaseModel
{
    protected $table = 'suggestions';

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
