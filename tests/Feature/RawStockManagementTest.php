<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Models\House;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\RolePermission;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RawStockManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_and_admin_can_add_edit_and_clear_raw_stock_with_notifications(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anil Rao']);
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH', 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Poly Sheet', 'is_active' => true]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm', 'is_active' => true]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White', 'is_active' => true]);

        // Add stock -> unified notification + Raw Stock row created
        $this->actingAs($admin)
            ->from('/stock/raw')
            ->followingRedirects()
            ->post('/stock/raw', [
                'house_id' => $house->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'qty' => 10,
                'weight' => 85.5,
                'reference_code' => 'OPEN-1',
                'reason' => 'Initial warehouse stock',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/RawStock')
                ->where('canAddStock', true)
                ->has('rows', 1)
                ->where('rows.0.qty', 10)
                ->where('rows.0.weight', 85.5)
                ->where('rows.0.can_manage', true)
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
            );

        // Edit row target Qty & Weight -> auto-computes correction delta and keeps Stock History immutable
        $this->actingAs($admin)
            ->from('/stock/raw')
            ->followingRedirects()
            ->put('/stock/raw/adjust', [
                'house_id' => $house->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'target_qty' => 14,
                'target_weight' => 110.25,
                'reason' => 'Physical recount correction',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/RawStock')
                ->where('rows.0.qty', 14)
                ->where('rows.0.weight', 110.25)
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
            );

        $this->assertSame(2, StockLedgerEntry::query()->count());

        // Clear / Delete stock balance -> zeros row out of breakdown while keeping ledger rows
        $this->actingAs($admin)
            ->from('/stock/raw')
            ->followingRedirects()
            ->delete('/stock/raw/clear', [
                'house_id' => $house->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'reason' => 'Stock removed manually',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/RawStock')
                ->has('rows', 0)
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
            );

        $this->assertSame(3, StockLedgerEntry::query()->count());
        $this->assertSame(0.0, (float) StockLedgerEntry::query()->sum('weight_delta'));
    }

    public function test_role_and_per_house_manage_raw_stock_permissions_enforce_access_control(): void
    {
        $admin = User::factory()->admin()->create();
        $house1 = House::factory()->create(['name' => 'House 1', 'code' => 'H1', 'is_active' => true]);
        $house2 = House::factory()->create(['name' => 'House 2', 'code' => 'H2', 'is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'is_active' => true]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'is_active' => true]);

        // Seed initial stock in both houses via SuperAdmin
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin)->post('/stock/raw', [
            'house_id' => $house1->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 5,
            'weight' => 40,
            'reason' => 'Seed H1',
        ])->assertRedirect();

        $this->actingAs($superAdmin)->post('/stock/raw', [
            'house_id' => $house2->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 8,
            'weight' => 60,
            'reason' => 'Seed H2',
        ])->assertRedirect();

        // Restrict Admin on House 2 only via HousePermissionOverride
        $perm = Permission::query()->where('key', PermissionKey::ManageRawStock->value)->firstOrFail();
        HousePermissionOverride::query()->create([
            'house_id' => $house2->id,
            'role' => 'admin',
            'permission_id' => $perm->id,
            'allowed' => false,
        ]);
        app(PermissionService::class)->invalidateRbacCache();

        $this->actingAs($admin)
            ->get('/stock/raw')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/RawStock')
                ->where('canAddStock', true)
                ->where('manageableHouseIds', [$house1->id])
                ->has('rows', 2)
                ->where('rows.0.can_manage', true)
                ->where('rows.1.can_manage', false)
            );

        // House 2 mutation blocked (403); House 1 allowed
        $this->actingAs($admin)->post('/stock/raw', [
            'house_id' => $house2->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 2,
            'weight' => 10,
            'reason' => 'Blocked add',
        ])->assertForbidden();

        $this->actingAs($admin)->put('/stock/raw/adjust', [
            'house_id' => $house2->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'target_qty' => 9,
            'target_weight' => 70,
            'reason' => 'Blocked edit',
        ])->assertForbidden();

        $this->actingAs($admin)->delete('/stock/raw/clear', [
            'house_id' => $house2->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'reason' => 'Blocked clear',
        ])->assertForbidden();

        // Turn off role permission completely for Admin
        RolePermission::query()->where('role', 'admin')->where('permission_id', $perm->id)->update(['allowed' => false]);
        app(PermissionService::class)->invalidateRbacCache();

        $this->actingAs($admin)
            ->get('/stock/raw')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canAddStock', false)
                ->where('rows.0.can_manage', false)
            );

        $this->actingAs($admin)->put('/stock/raw/adjust', [
            'house_id' => $house1->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'target_qty' => 6,
            'target_weight' => 50,
            'reason' => 'Role revoked',
        ])->assertForbidden();
    }

    public function test_manual_add_rejects_inactive_or_soft_deleted_house_and_invalid_hierarchy(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $inactiveHouse = House::factory()->create(['is_active' => false]);
        $activeHouse = House::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'is_active' => true]);
        $otherProduct = Product::factory()->create(['is_active' => true]);
        $otherVariant = ProductVariant::factory()->create(['product_id' => $otherProduct->id, 'is_active' => true]);
        $otherColour = ProductVariantColour::factory()->create(['product_variant_id' => $otherVariant->id, 'is_active' => true]);

        $this->actingAs($superAdmin)->post('/stock/raw', [
            'house_id' => $inactiveHouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $otherColour->id,
            'qty' => 2,
            'weight' => 10,
            'reason' => 'Test inactive',
        ])->assertSessionHasErrors('house_id');

        $this->actingAs($superAdmin)->post('/stock/raw', [
            'house_id' => $activeHouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $otherColour->id,
            'qty' => 2,
            'weight' => 10,
            'reason' => 'Test mismatch',
        ])->assertSessionHasErrors('colour_id');
    }
}
