<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVisit extends BaseModel
{
    protected $table = 'field_visits';

    protected $casts = [
        'visit_date' => 'date:Y-m-d',
        'check_in_at' => 'datetime',
        'check_in_lat' => 'decimal:7',
        'check_in_lng' => 'decimal:7',
        'check_out_at' => 'datetime',
        'check_out_lat' => 'decimal:7',
        'check_out_lng' => 'decimal:7',
        'distance_km' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function customerSite(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }
}
