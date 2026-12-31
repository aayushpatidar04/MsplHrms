<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends BaseModel
{
    protected $table = 'ticket_categories';

    protected $casts = [
        'tat_hours' => 'integer',
        'is_confidential' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'default_assignee_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'ticket_category_id');
    }
}
