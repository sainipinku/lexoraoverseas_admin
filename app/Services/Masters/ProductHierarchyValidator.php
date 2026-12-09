<?php

namespace App\Services\Masters;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Support\AppMessage;

class ProductHierarchyValidator
{
    /**
     * Validate that product, variant, and colour are active and belong to each other.
     */
    public function validate(int $productId, int $variantId, int $colourId): ?array
    {
        $product = Product::query()->whereKey($productId)->where('is_active', true)->first();
        if (! $product) {
            return ['product_id' => AppMessage::get('products.invalid_product')];
        }

        $variant = ProductVariant::query()
            ->whereKey($variantId)
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->first();

        if (! $variant) {
            return ['product_variant_id' => AppMessage::get('products.invalid_variant')];
        }

        $colour = ProductVariantColour::query()
            ->whereKey($colourId)
            ->where('product_variant_id', $variantId)
            ->where('is_active', true)
            ->first();

        if (! $colour) {
            return ['colour_id' => AppMessage::get('products.invalid_colour')];
        }

        return null;
    }
}
