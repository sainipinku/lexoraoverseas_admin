<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserLifecycleSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_can_deactivate_and_activate_admin_and_tl_users(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'login_id' => 'target.admin',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $tl = User::factory()->bottomTl()->create([
            'login_id' => 'target.tl',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $tl->createToken('tl-mobile');

        // Deactivate Admin
        $this->actingAs($superAdmin)
            ->patch("/people/users/{$admin->id}/status", ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse($admin->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deactivated_user',
            'record_type' => 'user',
            'record_id' => $admin->id,
        ]);

        // Deactivate TL & verify mobile token revoked + mobile login blocked
        $this->actingAs($superAdmin)
            ->patch("/people/users/{$tl->id}/status", ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse($tl->fresh()->is_active);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $tl->id)->count());

        $this->postJson('/api/v1/auth/login', [
            'login_id' => 'target.tl',
            'password' => 'secret123',
        ])->assertForbidden();

        // Reactivate Admin & TL
        $this->actingAs($superAdmin)
            ->patch("/people/users/{$admin->id}/status", ['is_active' => true])
            ->assertRedirect();
        $this->actingAs($superAdmin)
            ->patch("/people/users/{$tl->id}/status", ['is_active' => true])
            ->assertRedirect();

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($tl->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'activated_user',
            'record_type' => 'user',
            'record_id' => $admin->id,
        ]);
    }

    public function test_super_admin_can_soft_delete_filter_deleted_and_restore_users(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'name' => 'Soft Admin',
            'login_id' => 'soft.admin',
            'password' => Hash::make('secret123'),
        ]);
        $tl = User::factory()->bottomTl()->create([
            'name' => 'Soft TL',
            'login_id' => 'soft.tl',
            'password' => Hash::make('secret123'),
        ]);
        $tl->createToken('tl-mobile');

        // Soft delete Admin and TL
        $this->actingAs($superAdmin)
            ->delete("/people/users/{$admin->id}")
            ->assertRedirect();
        $this->actingAs($superAdmin)
            ->delete("/people/users/{$tl->id}")
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $admin->id]);
        $this->assertSoftDeleted('users', ['id' => $tl->id]);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $tl->id)->count());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deleted_user',
            'record_type' => 'user',
            'record_id' => $admin->id,
        ]);

        // Soft-deleted accounts cannot sign in on web or mobile API, and active access is blocked
        Auth::guard('web')->logout();
        $this->flushSession();
        $this->post('/login', [
            'login_id' => 'soft.admin',
            'password' => 'secret123',
        ])->assertSessionHasErrors('login_id');
        $this->assertGuest();

        $this->actingAs(User::withTrashed()->findOrFail($admin->id))
            ->get('/approvals')
            ->assertForbidden();

        $this->postJson('/api/v1/auth/login', [
            'login_id' => 'soft.tl',
            'password' => 'secret123',
        ])->assertUnprocessable();

        // Default list excludes deleted users; Status=deleted lists them
        $this->actingAs($superAdmin)
            ->get('/people/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users')
                ->has('users.data', 1)
                ->where('users.data.0.id', $superAdmin->id)
            );

        $this->actingAs($superAdmin)
            ->get('/people/users?status=deleted')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users')
                ->has('users.data', 2)
                ->where('users.data.0.is_deleted', true)
            );

        // Restore Admin and TL
        $this->actingAs($superAdmin)
            ->post("/people/users/{$admin->id}/restore")
            ->assertRedirect();

        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'restored_user',
            'record_type' => 'user',
            'record_id' => $admin->id,
        ]);
    }

    public function test_non_super_admin_cannot_toggle_delete_or_restore_users_and_super_admin_cannot_self_lockout(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();

        // Admin & TL blocked (403)
        $this->actingAs($admin)->patch("/people/users/{$tl->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->delete("/people/users/{$tl->id}")->assertForbidden();
        $this->actingAs($admin)->post("/people/users/{$tl->id}/restore")->assertForbidden();

        // SuperAdmin cannot deactivate or soft delete themselves
        $this->actingAs($superAdmin)
            ->patch("/people/users/{$superAdmin->id}/status", ['is_active' => false])
            ->assertSessionHas('error');
        $this->actingAs($superAdmin)
            ->delete("/people/users/{$superAdmin->id}")
            ->assertSessionHas('error');
        $this->actingAs($superAdmin)
            ->put("/people/users/{$superAdmin->id}", [
                'name' => $superAdmin->name,
                'login_id' => $superAdmin->login_id,
                'role' => $superAdmin->role->value,
                'is_active' => false,
            ])
            ->assertSessionHas('error');

        $freshSelf = $superAdmin->fresh();
        $this->assertTrue($freshSelf->is_active);
        $this->assertNull($freshSelf->deleted_at);
    }
}
