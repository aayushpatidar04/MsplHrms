<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChecklistTemplate extends BaseModel
{
    protected $table = 'checklist_templates';

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class, 'checklist_template_id');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class, 'checklist_template_id');
    }
}
