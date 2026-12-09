<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\StockLedgerService;
use App\Support\AppMessage;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StockLedgerManualRawStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_manage_raw_stock_permission_defaults_in_seeder(): void
    {
        $this->assertSame('manage_raw_stock', PermissionKey::ManageRawStock->value);
        $this->assertSame('Manage raw stock', PermissionKey::ManageRawStock->label());
        $this->assertFalse(PermissionKey::ManageRawStock->isLockedForNonSuperAdmin());

        $perms = app(PermissionService::class);
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();

        $this->assertTrue($perms->hasPermission($superAdmin, PermissionKey::ManageRawStock));
        $this->assertTrue($perms->hasPermission($admin, PermissionKey::ManageRawStock));
        $this->assertFalse($perms->hasPermission($tl, PermissionKey::ManageRawStock));
    }

    public function test_manual_add_target_edit_and_clear_append_immutable_ledger_entries_and_audit_logs(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anil Rao']);
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $product = Product::factory()->create(['name' => 'Poly Sheet']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm']);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White']);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);

        // 1. Add stock manually
        $added = $ledger->addManualStock(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            qty: 20,
            weight: 150.5,
            referenceCode: '',
            reason: 'Opening stock count',
            actor: $admin,
        );

        $this->assertSame(LedgerEntryType::In, $added->entry_type);
        $this->assertSame(20, $added->qty_delta);
        $this->assertSame(150.5, (float) $added->weight_delta);
        $this->assertSame('manual_stock', $added->reference_type);
        $this->assertStringStartsWith('MAN-', $added->reference_code);

        // 2. Edit target Qty & Weight -> auto-computes delta (20->25 = +5, 150.5->140.0 = -10.5)
        $adjusted = $ledger->adjustRawStockTarget(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            targetQty: 25,
            targetWeight: 140.0,
            reason: 'Recalibrated physical count',
            actor: $admin,
        );

        $this->assertSame(LedgerEntryType::Correction, $adjusted->entry_type);
        $this->assertSame(5, $adjusted->qty_delta);
        $this->assertSame(-10.5, (float) $adjusted->weight_delta);
        $this->assertSame(140.0, (float) $adjusted->running_balance_weight);
        $this->assertSame('manual_adjustment', $adjusted->reference_type);

        $breakdown = $ledger->rawStockBreakdown(['house_id' => $house->id]);
        $this->assertCount(1, $breakdown);
        $this->assertSame(25, $breakdown->first()['qty']);
        $this->assertSame(140.0, $breakdown->first()['weight']);

        // 3. Clear / Delete balance -> appends negative correction bringing balance to zero cleanly
        $cleared = $ledger->clearRawStockBalance(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            reason: 'Damaged scrap write-off',
            actor: $admin,
        );

        $this->assertSame(LedgerEntryType::Correction, $cleared->entry_type);
        $this->assertSame(-25, $cleared->qty_delta);
        $this->assertSame(-140.0, (float) $cleared->weight_delta);
        $this->assertSame(0.0, (float) $cleared->running_balance_weight);
        $this->assertSame('manual_clear', $cleared->reference_type);

        // Original entries preserved (3 total ledger rows, append-only)
        $this->assertSame(3, StockLedgerEntry::query()->count());
        $this->assertCount(0, $ledger->rawStockBreakdown(['house_id' => $house->id]));

        $this->assertDatabaseHas('audit_logs', ['action' => 'manual_raw_stock_add', 'house_id' => $house->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manual_raw_stock_edit', 'house_id' => $house->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manual_raw_stock_clear', 'house_id' => $house->id]);
    }

    public function test_manual_stock_rejects_invalid_reasons_negative_targets_no_op_and_already_zero(): void
    {
        $admin = User::factory()->admin()->create();
        $house = House::factory()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $ledger = app(StockLedgerService::class);

        try {
            $ledger->clearRawStockBalance($house->id, $product->id, $variant->id, $colour->id, 'Empty clear', $admin);
            $this->fail('Expected InvalidArgumentException on zero balance clear');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(AppMessage::get('stock.already_zero'), $e->getMessage());
        }

        $ledger->addManualStock($house->id, $product->id, $variant->id, $colour->id, 5, 50.0, 'MAN-1', 'Init', $admin);

        try {
            $ledger->adjustRawStockTarget($house->id, $product->id, $variant->id, $colour->id, 5, 50.0, 'Same', $admin);
            $this->fail('Expected InvalidArgumentException on no-op edit');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(AppMessage::get('stock.no_change'), $e->getMessage());
        }

        try {
            $ledger->adjustRawStockTarget($house->id, $product->id, $variant->id, $colour->id, 5, -1.0, 'Neg', $admin);
            $this->fail('Expected InvalidArgumentException on negative weight');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(AppMessage::get('stock.negative_target'), $e->getMessage());
        }
    }
}
