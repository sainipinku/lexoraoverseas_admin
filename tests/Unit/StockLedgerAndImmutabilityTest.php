<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Models\AuditLog;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class StockLedgerAndImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_entries_cannot_be_updated_or_deleted(): void
    {
        $user = User::factory()->admin()->create();
        $house = House::factory()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $entry = $ledger->append(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            type: LedgerEntryType::In,
            qtyDelta: 10,
            weightDelta: 100.000,
            referenceType: 'slip',
            referenceId: 1,
            referenceCode: 'Slip #1001',
            actor: $user,
        );

        $this->expectException(LogicException::class);
        $entry->update(['weight_delta' => 500.000]);
    }

    public function test_ledger_delete_and_audit_update_throw_logic_exception(): void
    {
        $user = User::factory()->admin()->create();
        $house = House::factory()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $entry = $ledger->append(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            type: LedgerEntryType::In,
            qtyDelta: 10,
            weightDelta: 100.000,
            referenceType: 'slip',
            referenceId: 1,
            referenceCode: 'Slip #1001',
            actor: $user,
        );

        $audit = AuditLog::query()->create([
            'actor_id' => $user->id,
            'actor_name' => $user->name,
            'actor_role' => 'admin',
            'action' => 'test_action',
            'record_type' => 'slip',
            'record_id' => 1,
            'record_label' => 'Slip #1001',
            'summary' => 'Created',
        ]);

        try {
            $entry->delete();
            $this->fail('Expected LogicException when deleting StockLedgerEntry');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->expectException(LogicException::class);
        $audit->update(['summary' => 'Tampered']);
    }

    public function test_correction_requires_reason_and_computes_exact_balance(): void
    {
        $user = User::factory()->admin()->create();
        $house = House::factory()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $ledger->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 10, 100.000, 'slip', 1, 'Slip #1030', $user);

        $correction = $ledger->postCorrection(
            houseId: $house->id,
            productId: $product->id,
            variantId: $variant->id,
            colourId: $colour->id,
            qtyDelta: 0,
            weightDelta: -2.000,
            referenceCode: 'Slip #1030',
            reason: 'Scale error found on recheck',
            actor: $user,
        );

        $this->assertSame(98.000, (float) $correction->running_balance_weight);
        $this->assertSame(98.000, $ledger->currentRawStockWeight($house->id, $product->id, $variant->id, $colour->id));

        $this->expectException(InvalidArgumentException::class);
        $ledger->postCorrection($house->id, $product->id, $variant->id, $colour->id, 0, -1.000, 'Slip #1030', '', $user);
    }
}
