<?php

namespace Database\Factories;

use App\Models\House;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<House>
 */
class HouseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'House '.fake()->unique()->numberBetween(10, 999),
            'code' => strtoupper(fake()->unique()->bothify('H##')),
            'area' => fake()->city(),
            'is_active' => true,
        ];
    }
}
