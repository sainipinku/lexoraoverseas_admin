<?php

namespace Tests\Feature;

use App\Models\House;
use App\Models\Slip;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndPlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_logs_in_and_lands_on_home_while_admin_lands_on_approval_inbox(): void
    {
        $superAdmin = User::factory()->superAdmin()->create([
            'login_id' => 'neha.joshi',
            'password' => Hash::make('secret123'),
        ]);
        $admin = User::factory()->admin()->create([
            'login_id' => 'anil.rao',
            'password' => Hash::make('secret123'),
        ]);

        $this->post('/login', [
            'login_id' => 'neha.joshi',
            'password' => 'secret123',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($superAdmin);
        $this->post('/logout');

        $this->post('/login', [
            'login_id' => 'anil.rao',
            'password' => 'secret123',
        ])->assertRedirect(route('approvals.index'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_team_leader_is_blocked_from_web_panel_login(): void
    {
        User::factory()->bottomTl()->create([
            'login_id' => 'ramesh.m',
            'password' => Hash::make('secret123'),
        ]);

        $response = $this->post('/login', [
            'login_id' => 'ramesh.m',
            'password' => 'secret123',
        ]);

        $response->assertSessionHasErrors('login_id');
        $this->assertGuest();
    }

    public function test_admin_cannot_access_people_and_places_superadmin_routes(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/people/users', '/people/permissions', '/people/houses', '/people/departments'] as $uri) {
            $this->actingAs($admin)
                ->get($uri)
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');
        }

        $this->actingAs($admin)->post('/people/users', [])->assertForbidden();
        $this->actingAs($admin)->put('/people/permissions/role', [])->assertForbidden();
        $this->actingAs($admin)->post('/people/houses', [])->assertForbidden();
        $this->actingAs($admin)->post('/people/departments', [])->assertForbidden();
    }

    public function test_user_cannot_self_approve_slip_via_http(): void
    {
        $admin = User::factory()->admin()->create();
        $house = House::factory()->create();
        $slip = Slip::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post("/approvals/slips/{$slip->id}/decide", [
                'action' => 'approve',
            ])
            ->assertForbidden();
    }

    public function test_application_branding_uses_lexora_overseas(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('app', 'Lexora Overseas');

        $superAdmin = User::factory()->superAdmin()->create([
            'login_id' => 'brand.check',
            'password' => Hash::make('secret123'),
        ]);

        $this->post('/login', [
            'login_id' => 'brand.check',
            'password' => 'secret123',
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $superAdmin->id,
            'action' => 'web_login',
            'summary' => "{$superAdmin->name} signed in to Lexora Overseas",
        ]);
    }
}
