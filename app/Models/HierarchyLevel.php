<?php

namespace App\Models;

class HierarchyLevel extends BaseModel
{
    protected $table = 'hierarchy_levels';

    protected $casts = [
        'level' => 'integer',
    ];
}
