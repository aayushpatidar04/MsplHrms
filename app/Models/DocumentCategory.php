<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentCategory extends BaseModel
{
    protected $table = 'document_categories';

    protected $casts = [
        'is_confidential' => 'boolean',
        'is_mandatory' => 'boolean',
        'has_expiry' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function employeeDocuments(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class, 'document_category_id');
    }
}
