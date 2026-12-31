<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetCategory extends BaseModel
{
    protected $table = 'asset_categories';

    protected $casts = [
        'needs_calibration' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'asset_category_id');
    }

    public function assetRequests(): HasMany
    {
        return $this->hasMany(AssetRequest::class, 'asset_category_id');
    }
}
