<?php

namespace Database\Factories;

use App\Enums\SlipStatus;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Slip>
 */
class SlipFactory extends Factory
{
    public function definition(): array
    {
        $gross = 125.000;
        $tare = 4.500;
        $net = 120.500;

        return [
            'slip_number' => (string) fake()->unique()->numberBetween(1000, 99999),
            'receipt_id' => Receipt::factory(),
            'house_id' => House::factory(),
            'product_id' => Product::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'colour_id' => ProductVariantColour::factory(),
            'qty' => 20,
            'gross_weight' => $gross,
            'tare_weight' => $tare,
            'net_weight' => $net,
            'approved_weight' => 0,
            'held_weight' => 0,
            'rejected_weight' => 0,
            'consumed_weight' => 0,
            'status' => SlipStatus::Pending,
            'qr_payload' => 'SD-SLIP:'.fake()->unique()->numerify('####'),
            'created_by' => User::factory()->bottomTl(),
        ];
    }
}
