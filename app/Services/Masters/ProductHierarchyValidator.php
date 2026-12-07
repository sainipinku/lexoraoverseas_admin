<?php

namespace App\Services\Masters;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;

class ProductHierarchyValidator
{
    /**
     * Validate that product, variant, and colour are active and belong to each other.
     */
    public function validate(int $productId, int $variantId, int $colourId): ?array
    {
        $product = Product::query()->whereKey($productId)->where('is_active', true)->first();
        if (! $product) {
            return ['product_id' => 'Selected product is invalid or inactive.'];
        }

        $variant = ProductVariant::query()
            ->whereKey($variantId)
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->first();

        if (! $variant) {
            return ['product_variant_id' => 'Selected variant does not belong to the chosen product or is inactive.'];
        }

        $colour = ProductVariantColour::query()
            ->whereKey($colourId)
            ->where('product_variant_id', $variantId)
            ->where('is_active', true)
            ->first();

        if (! $colour) {
            return ['colour_id' => 'Selected colour does not belong to the chosen variant or is inactive.'];
        }

        return null;
    }
}
