<?php

namespace Database\Factories;

use App\Enums\PartyType;
use App\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => PartyType::Supplier,
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'phone' => fake()->numerify('98########'),
            'city' => fake()->city(),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }

    public function client(): static
    {
        return $this->state(fn () => ['type' => PartyType::Client]);
    }

    public function supplier(): static
    {
        return $this->state(fn () => ['type' => PartyType::Supplier]);
    }
}
