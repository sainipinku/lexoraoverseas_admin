<?php

namespace Database\Factories;

use App\Models\DeliveryPerson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryPerson>
 */
class DeliveryPersonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->numerify('98########'),
            'vehicle_number' => strtoupper(fake()->bothify('RJ14 ?? ####')),
            'is_active' => true,
        ];
    }
}
