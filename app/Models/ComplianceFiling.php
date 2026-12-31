<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceFiling extends BaseModel
{
    protected $table = 'compliance_filings';

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'filed_on' => 'date:Y-m-d',
    ];

    public function complianceItem(): BelongsTo
    {
        return $this->belongsTo(ComplianceItem::class, 'compliance_item_id');
    }
}
