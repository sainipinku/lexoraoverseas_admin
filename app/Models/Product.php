<?php

namespace App\Models;

use App\Enums\ProductStage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'agreed_identifier',
        'name',
        'product_stage',
        'counting_unit',
        'cost_rate',
        'is_active',
        'last_imported_at',
    ];

    protected function casts(): array
    {
        return [
            'product_stage' => ProductStage::class,
            'cost_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'last_imported_at' => 'datetime',
        ];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class, 'parent_product_id');
    }
}
