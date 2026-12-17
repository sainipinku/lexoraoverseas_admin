<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductComponent extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_product_id',
        'parent_variant_id',
        'parent_colour_id',
        'component_product_id',
        'component_variant_id',
        'component_colour_id',
        'required_qty',
        'required_weight',
        'wastage_percent',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'required_qty' => 'decimal:3',
            'required_weight' => 'decimal:3',
            'wastage_percent' => 'decimal:2',
        ];
    }

    public function parentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_product_id')->withTrashed();
    }

    public function parentVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'parent_variant_id');
    }

    public function parentColour(): BelongsTo
    {
        return $this->belongsTo(ProductVariantColour::class, 'parent_colour_id');
    }

    public function componentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id')->withTrashed();
    }

    public function componentVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'component_variant_id');
    }

    public function componentColour(): BelongsTo
    {
        return $this->belongsTo(ProductVariantColour::class, 'component_colour_id');
    }
}
