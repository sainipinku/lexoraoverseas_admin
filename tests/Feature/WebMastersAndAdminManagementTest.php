<?php

namespace Tests\Feature;

use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\House;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebMastersAndAdminManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_cannot_deactivate_house_holding_raw_stock(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH', 'is_active' => true]);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        app(StockLedgerService::class)->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 10, 1340.500, 'slip', 1, 'Slip #1001', $superAdmin);

        $this->actingAs($superAdmin)
            ->put("/people/houses/{$house->id}", [
                'name' => 'Main House',
                'code' => 'MH',
                'area' => 'Sanganer',
                'is_active' => false,
            ])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($house->fresh()->is_active);
    }

    public function test_super_admin_can_update_role_permissions_but_change_permissions_stays_locked_for_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $importPerm = Permission::query()->where('key', PermissionKey::ImportExcel->value)->firstOrFail();
        $changePerm = Permission::query()->where('key', PermissionKey::ChangePermissions->value)->firstOrFail();

        $this->actingAs($superAdmin)
            ->put('/people/permissions/role', [
                'updates' => [
                    ['role' => UserRole::Admin->value, 'permission_id' => $importPerm->id, 'allowed' => false],
                    ['role' => UserRole::Admin->value, 'permission_id' => $changePerm->id, 'allowed' => true],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('role_permissions', [
            'role' => UserRole::Admin->value,
            'permission_id' => $importPerm->id,
            'allowed' => false,
        ]);

        // Locked permission remains false for Admin
        $this->assertDatabaseHas('role_permissions', [
            'role' => UserRole::Admin->value,
            'permission_id' => $changePerm->id,
            'allowed' => false,
        ]);
    }

    public function test_masters_and_people_pages_render_and_crud_work(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $dept = Department::factory()->create(['code' => 'bottom_floor', 'name' => 'Bottom Floor']);
        $house = House::factory()->create(['code' => 'MH', 'name' => 'Main House']);

        $this->actingAs($superAdmin)->get('/masters/products')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Masters/Products'));
        $this->actingAs($superAdmin)->get('/masters/products/import')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Masters/ImportExcel'));
        $this->actingAs($superAdmin)->get('/masters/parties')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Masters/ClientsSuppliers'));
        $this->actingAs($superAdmin)->get('/masters/delivery-persons')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Masters/DeliveryPersons'));
        $this->actingAs($superAdmin)->get('/people/users')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Users'));
        $this->actingAs($superAdmin)->get('/people/permissions')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/RolesPermissions'));
        $this->actingAs($superAdmin)->get('/people/houses')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Houses'));
        $this->actingAs($superAdmin)->get('/people/departments')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Departments'));

        $this->actingAs($superAdmin)->post('/masters/products', [
            'name' => 'Poly Sheet',
            'code' => 'P-101',
            'counting_unit' => 'kg',
            'is_active' => true,
            'variants' => [
                ['name' => '2 mm', 'colours' => ['White', 'Blue']],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('products', ['code' => 'P-101', 'name' => 'Poly Sheet']);
        $this->assertDatabaseHas('product_variants', ['name' => '2 mm']);
        $this->assertDatabaseHas('product_variant_colours', ['name' => 'White']);

        $this->actingAs($superAdmin)->post('/people/users', [
            'name' => 'Ramesh Meena',
            'login_id' => 'ramesh.m',
            'phone' => '9811112222',
            'password' => 'secret123',
            'role' => UserRole::BottomTl->value,
            'department_id' => $dept->id,
            'house_ids' => [$house->id],
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['login_id' => 'ramesh.m', 'platform' => 'mobile']);
    }
}
