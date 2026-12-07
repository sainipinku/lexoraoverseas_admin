<?php

namespace Tests\Feature;

use App\Enums\PartyType;
use App\Enums\UserRole;
use App\Models\DeliveryPerson;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_user_endpoints_enforce_numeric_max_10_digit_phone(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->admin()->create();

        $this->actingAs($superAdmin)->post('/people/users', [
            'name' => 'Abhishek',
            'phone' => '7346234523745324582',
            'login_id' => 'abhishek.t',
            'password' => 'StrongPass99',
            'role' => UserRole::Admin->value,
        ])->assertSessionHasErrors('phone');

        $this->actingAs($superAdmin)->post('/people/users', [
            'name' => 'Abhishek',
            'phone' => '98abc12345',
            'login_id' => 'abhishek.t2',
            'password' => 'StrongPass99',
            'role' => UserRole::Admin->value,
        ])->assertSessionHasErrors('phone');

        $this->actingAs($superAdmin)->put("/people/users/{$targetUser->id}", [
            'name' => $targetUser->name,
            'phone' => '12345678901',
            'login_id' => $targetUser->login_id,
            'role' => $targetUser->role->value,
        ])->assertSessionHasErrors('phone');

        $this->actingAs($superAdmin)->post('/people/users', [
            'name' => 'Abhishek',
            'phone' => '9876543210',
            'login_id' => 'abhishek.ok',
            'password' => 'StrongPass99',
            'role' => UserRole::Admin->value,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['login_id' => 'abhishek.ok', 'phone' => '9876543210']);
    }

    public function test_party_and_delivery_person_endpoints_enforce_numeric_max_10_digit_phone(): void
    {
        $admin = User::factory()->admin()->create();
        $party = Party::factory()->client()->create();
        $driver = DeliveryPerson::factory()->create();

        $this->actingAs($admin)->post('/masters/parties', [
            'type' => PartyType::Client->value,
            'name' => 'Test Client',
            'phone' => '123456789012',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($admin)->put("/masters/parties/{$party->id}", [
            'name' => $party->name,
            'phone' => '98-1234567',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($admin)->post('/masters/delivery-persons', [
            'name' => 'Test Driver',
            'phone' => '99999999999',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($admin)->put("/masters/delivery-persons/{$driver->id}", [
            'name' => $driver->name,
            'phone' => '98765abcde',
        ])->assertSessionHasErrors('phone');
    }
}
