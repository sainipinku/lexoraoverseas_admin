<?php

namespace Tests\Feature;

use App\Enums\LedgerEntryType;
use App\Enums\UserRole;
use App\Models\House;
use App\Models\MixBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HouseLifecycleSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_can_create_and_update_house_without_code_field(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->post('/people/houses', [
                'name' => 'East Annex',
                'area' => 'Sitapura',
                'is_active' => true,
            ])
            ->assertRedirect();

        $house = House::query()->where('name', 'East Annex')->firstOrFail();
        $this->assertNotEmpty($house->code);
        $this->assertSame('Sitapura', $house->area);

        // Creating another house with same initials still succeeds with a distinct internal code
        $this->actingAs($superAdmin)
            ->post('/people/houses', [
                'name' => 'East Annex',
                'area' => 'Block B',
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame(2, House::query()->where('name', 'East Annex')->count());

        // Updating without code preserves existing code
        $originalCode = $house->code;
        $this->actingAs($superAdmin)
            ->put("/people/houses/{$house->id}", [
                'name' => 'East Annex Updated',
                'area' => 'Zone 2',
                'is_active' => true,
            ])
            ->assertRedirect();

        $fresh = $house->fresh();
        $this->assertSame('East Annex Updated', $fresh->name);
        $this->assertSame($originalCode, $fresh->code);
    }

    public function test_super_admin_cannot_deactivate_or_soft_delete_house_with_stock_or_active_team_leaders(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $stockHouse = House::factory()->create(['name' => 'Stock House', 'code' => 'SH', 'is_active' => true]);
        $tlHouse = House::factory()->create(['name' => 'TL House', 'code' => 'TH', 'is_active' => true]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        app(StockLedgerService::class)->append(
            $stockHouse->id,
            $product->id,
            $variant->id,
            $colour->id,
            LedgerEntryType::In,
            5,
            40.0,
            'slip',
            1,
            'Slip #101',
            $superAdmin
        );

        $activeTl = User::factory()->bottomTl()->create(['is_active' => true]);
        $activeTl->houses()->attach($tlHouse->id);

        // Blocked by raw stock
        $this->actingAs($superAdmin)
            ->patch("/people/houses/{$stockHouse->id}/status", ['is_active' => false])
            ->assertSessionHasErrors('is_active')
            ->assertSessionMissing('error');

        $this->actingAs($superAdmin)
            ->delete("/people/houses/{$stockHouse->id}")
            ->assertSessionHasErrors('house')
            ->assertSessionMissing('error');

        $this->assertTrue($stockHouse->fresh()->is_active);
        $this->assertNull($stockHouse->fresh()->deleted_at);

        // Blocked by active Team Leader
        $this->actingAs($superAdmin)
            ->patch("/people/houses/{$tlHouse->id}/status", ['is_active' => false])
            ->assertSessionHasErrors('is_active')
            ->assertSessionMissing('error');

        $this->actingAs($superAdmin)
            ->delete("/people/houses/{$tlHouse->id}")
            ->assertSessionHasErrors('house')
            ->assertSessionMissing('error');

        $this->assertTrue($tlHouse->fresh()->is_active);
        $this->assertNull($tlHouse->fresh()->deleted_at);
    }

    public function test_super_admin_can_deactivate_activate_soft_delete_filter_deleted_and_restore_empty_house(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $mainHouse = House::factory()->create(['name' => 'Main House', 'code' => 'MH', 'is_active' => true]);
        $targetHouse = House::factory()->create(['name' => 'Annex House', 'code' => 'AH', 'is_active' => true]);

        // Historical transactions referencing targetHouse
        $tl = User::factory()->bottomTl()->create(['is_active' => false]);
        $tl->houses()->attach($targetHouse->id); // Inactive TL does not block

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $targetHouse->id, 'created_by' => $tl->id]);
        $slip = Slip::factory()->create([
            'receipt_id' => $receipt->id,
            'house_id' => $targetHouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'created_by' => $tl->id,
        ]);
        $transfer = Transfer::query()->create([
            'memo_number' => 'TR-9001',
            'transfer_type' => 'house_transfer',
            'from_house_id' => $targetHouse->id,
            'to_house_id' => $mainHouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'weight' => 10.0,
            'qty' => 1,
            'created_by' => $tl->id,
            'dispatched_at' => now(),
        ]);
        $mixBatch = MixBatch::query()->create([
            'batch_number' => 'MB-9001',
            'house_id' => $mainHouse->id,
            'destination_type' => 'house',
            'destination_house_id' => $targetHouse->id,
            'total_used_weight' => 10.0,
            'output_weight' => 10.0,
            'wastage_weight' => 0.0,
            'wastage_percent' => 0.0,
            'qr_payload' => 'MB-9001',
            'created_by' => $tl->id,
            'mixed_at' => now(),
        ]);

        // Deactivate & reactivate targetHouse
        $this->actingAs($superAdmin)
            ->patch("/people/houses/{$targetHouse->id}/status", ['is_active' => false])
            ->assertRedirect();
        $this->assertFalse($targetHouse->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deactivated_house',
            'record_type' => 'house',
            'record_id' => $targetHouse->id,
        ]);

        $this->actingAs($superAdmin)
            ->patch("/people/houses/{$targetHouse->id}/status", ['is_active' => true])
            ->assertRedirect();
        $this->assertTrue($targetHouse->fresh()->is_active);

        // Initially zero deleted houses -> deletedCount = 0
        $this->actingAs($superAdmin)
            ->get('/people/houses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->where('deletedCount', 0)
            );

        // Soft delete targetHouse
        $this->actingAs($superAdmin)
            ->delete("/people/houses/{$targetHouse->id}")
            ->assertRedirect();
        $this->assertSoftDeleted('houses', ['id' => $targetHouse->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deleted_house',
            'record_type' => 'house',
            'record_id' => $targetHouse->id,
        ]);

        // Historical records resolve house names cleanly via withTrashed()
        $this->assertSame('Annex House', $receipt->fresh()->house?->name);
        $this->assertSame('Annex House', $slip->fresh()->house?->name);
        $this->assertSame('Annex House', $transfer->fresh()->fromHouse?->name);
        $this->assertSame('Annex House', $mixBatch->fresh()->destinationHouse?->name);

        // PermissionService blocks access to soft-deleted house
        $activeTl = User::factory()->bottomTl()->create(['is_active' => true]);
        $activeTl->houses()->attach($targetHouse->id);
        $this->assertFalse(app(PermissionService::class)->canAccessHouse($activeTl, $targetHouse->id));

        // Cannot assign soft-deleted house or select in header house filter
        $this->actingAs($superAdmin)
            ->post('/house-filter', ['house_id' => $targetHouse->id])
            ->assertSessionHasErrors('house_id');
        $this->actingAs($superAdmin)
            ->post('/people/users', [
                'name' => 'New TL',
                'login_id' => 'new.tl.delhouse',
                'password' => 'secret123',
                'role' => UserRole::BottomTl->value,
                'house_ids' => [$targetHouse->id],
            ])
            ->assertSessionHasErrors('house_ids.0');

        // Default list excludes soft-deleted houses; status=deleted lists ONLY soft-deleted houses
        $this->actingAs($superAdmin)
            ->get('/people/houses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->where('deletedCount', 1)
                ->has('houses', 1)
                ->where('houses.0.id', $mainHouse->id)
            );

        $this->actingAs($superAdmin)
            ->get('/people/houses?status=deleted')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->where('deletedCount', 1)
                ->has('houses', 1)
                ->where('houses.0.id', $targetHouse->id)
                ->where('houses.0.is_deleted', true)
            );

        // Restore soft-deleted house from ?status=deleted redirects directly to All Houses (/people/houses) with notification
        $this->actingAs($superAdmin)
            ->from('/people/houses?status=deleted')
            ->post("/people/houses/{$targetHouse->id}/restore")
            ->assertRedirect(route('people.houses.index'))
            ->assertSessionHas('success', "House {$targetHouse->name} restored.");

        $this->assertNotSoftDeleted('houses', ['id' => $targetHouse->id]);
        $this->actingAs($superAdmin)
            ->get('/people/houses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->where('deletedCount', 0)
            );
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'restored_house',
            'record_type' => 'house',
            'record_id' => $targetHouse->id,
        ]);
    }

    public function test_non_super_admin_cannot_toggle_delete_or_restore_houses(): void
    {
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();

        $this->actingAs($admin)->patch("/people/houses/{$house->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->delete("/people/houses/{$house->id}")->assertForbidden();
        $this->actingAs($admin)->post("/people/houses/{$house->id}/restore")->assertForbidden();

        $this->actingAs($tl)->patch("/people/houses/{$house->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($tl)->delete("/people/houses/{$house->id}")->assertForbidden();
    }
}
