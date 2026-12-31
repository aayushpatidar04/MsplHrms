<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class LetterTemplate extends BaseModel
{
    protected $table = 'letter_templates';

    protected $casts = [
        'requires_acknowledgement' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function letters(): HasMany
    {
        return $this->hasMany(Letter::class, 'letter_template_id');
    }
}
