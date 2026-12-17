<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariantColour extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_variant_id',
        'name',
        'sku_code',
        'cost_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
