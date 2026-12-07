<?php

namespace Database\Factories;

use App\Models\House;
use App\Models\Party;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'receipt_number' => 'R-'.fake()->unique()->numerify('####'),
            'house_id' => House::factory(),
            'supplier_id' => Party::factory()->supplier(),
            'client_id' => null,
            'delivery_person_id' => null,
            'vehicle_number' => strtoupper(fake()->bothify('RJ14 ?? ####')),
            'received_at' => now(),
            'created_by' => User::factory()->bottomTl(),
            'notes' => null,
        ];
    }
}
