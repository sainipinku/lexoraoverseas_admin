<?php

namespace Database\Factories;

use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariantColour>
 */
class ProductVariantColourFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_variant_id' => ProductVariant::factory(),
            'name' => fake()->safeColorName(),
            'is_active' => true,
        ];
    }
}
