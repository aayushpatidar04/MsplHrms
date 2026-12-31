<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistTemplateItem extends BaseModel
{
    protected $table = 'checklist_template_items';

    protected $casts = [
        'due_offset_days' => 'integer',
        'is_mandatory' => 'boolean',
        'requires_evidence' => 'boolean',
        'sequence' => 'integer',
    ];

    public function checklistTemplate(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id');
    }
}
