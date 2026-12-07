<?php

namespace Tests\Unit;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\House;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserPermissionOverride;
use App\Services\Auth\PermissionService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_always_has_all_permissions_including_change_permissions(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        /** @var PermissionService $service */
        $service = app(PermissionService::class);

        foreach (PermissionKey::cases() as $key) {
            $this->assertTrue($service->hasPermission($superAdmin, $key));
        }
    }

    public function test_change_permissions_is_locked_for_admin_even_with_override(): void
    {
        $admin = User::factory()->admin()->create();
        $perm = Permission::query()->where('key', PermissionKey::ChangePermissions->value)->firstOrFail();

        UserPermissionOverride::query()->create([
            'user_id' => $admin->id,
            'permission_id' => $perm->id,
            'allowed' => true,
        ]);

        /** @var PermissionService $service */
        $service = app(PermissionService::class);

        $this->assertFalse($service->hasPermission($admin, PermissionKey::ChangePermissions));
    }

    public function test_user_and_house_overrides_follow_precedence(): void
    {
        $admin = User::factory()->admin()->create();
        $house = House::factory()->create();
        $importPerm = Permission::query()->where('key', PermissionKey::ImportExcel->value)->firstOrFail();

        /** @var PermissionService $service */
        $service = app(PermissionService::class);
        $this->assertTrue($service->hasPermission($admin, PermissionKey::ImportExcel, $house->id));

        HousePermissionOverride::query()->create([
            'house_id' => $house->id,
            'role' => UserRole::Admin->value,
            'permission_id' => $importPerm->id,
            'allowed' => false,
        ]);
        $this->assertFalse($service->hasPermission($admin, PermissionKey::ImportExcel, $house->id));

        UserPermissionOverride::query()->create([
            'user_id' => $admin->id,
            'permission_id' => $importPerm->id,
            'allowed' => true,
        ]);
        $this->assertTrue($service->hasPermission($admin, PermissionKey::ImportExcel, $house->id));
    }

    public function test_tl_can_access_only_linked_houses(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $allowedHouse = House::factory()->create();
        $forbiddenHouse = House::factory()->create();
        $tl->houses()->attach($allowedHouse);

        /** @var PermissionService $service */
        $service = app(PermissionService::class);

        $this->assertTrue($service->canAccessHouse($tl, $allowedHouse->id));
        $this->assertFalse($service->canAccessHouse($tl, $forbiddenHouse->id));
    }
}
