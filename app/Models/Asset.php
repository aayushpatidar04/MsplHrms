<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends BaseModel
{
    protected $table = 'assets';

    protected $casts = [
        'purchase_date' => 'date:Y-m-d',
        'purchase_cost' => 'decimal:2',
        'calibration_due' => 'date:Y-m-d',
        'warranty_until' => 'date:Y-m-d',
    ];

    public function assetCategory(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'asset_id');
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(AssetMaintenance::class, 'asset_id');
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(AssetRecovery::class, 'asset_id');
    }
}
