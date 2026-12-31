<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends BaseModel
{
    protected $table = 'employee_documents';

    protected $casts = [
        'version' => 'integer',
        'expires_on' => 'date:Y-m-d',
        'is_current' => 'boolean',
        'verified_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function documentCategory(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'previous_id');
    }

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
