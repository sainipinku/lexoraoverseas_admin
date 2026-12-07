<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Enums\SlipStatus;
use App\Models\Department;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use App\Services\Inventory\MixBatchService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MixBatchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_mix_batch_consumes_approved_slips_calculates_wastage_and_deducts_ledger(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();
        $tl->houses()->attach($house);
        $topDept = Department::factory()->create(['code' => 'top_floor', 'name' => 'Top Floor']);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id]);

        $slip = Slip::factory()->create([
            'slip_number' => '1040',
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'net_weight' => 300.000,
            'approved_weight' => 300.000,
            'status' => SlipStatus::Approved,
            'created_by' => $tl->id,
        ]);

        app(StockLedgerService::class)->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 30, 300.000, 'slip', $slip->id, 'Slip #1040', $tl);

        /** @var MixBatchService $service */
        $service = app(MixBatchService::class);
        $batch = $service->create([
            'house_id' => $house->id,
            'destination_type' => 'top_floor',
            'target_department_id' => $topDept->id,
            'output_weight' => 294.000,
            'slips' => [
                ['slip_id' => $slip->id, 'weight_used' => 300.000, 'qty_used' => 30],
            ],
        ], $tl);

        $this->assertSame(300.000, (float) $batch->total_used_weight);
        $this->assertSame(294.000, (float) $batch->output_weight);
        $this->assertSame(6.000, (float) $batch->wastage_weight);
        $this->assertSame(2.00, (float) $batch->wastage_percent);
        $this->assertSame(300.000, (float) $slip->fresh()->consumed_weight);
        $this->assertSame(0.0, app(StockLedgerService::class)->currentRawStockWeight($house->id, $product->id, $variant->id, $colour->id));
    }

    public function test_mix_batch_blocks_usage_above_available_approved_weight(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();
        $tl->houses()->attach($house);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id]);

        $slip = Slip::factory()->create([
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'net_weight' => 100.000,
            'approved_weight' => 50.000,
            'held_weight' => 50.000,
            'status' => SlipStatus::OnHold,
            'created_by' => $tl->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(MixBatchService::class)->create([
            'house_id' => $house->id,
            'destination_type' => 'top_floor',
            'output_weight' => 55.000,
            'slips' => [['slip_id' => $slip->id, 'weight_used' => 60.000, 'qty_used' => 5]],
        ], $tl);
    }

    public function test_mix_batch_blocks_negative_wastage(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();
        $tl->houses()->attach($house);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id]);

        $slip = Slip::factory()->create([
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'net_weight' => 100.000,
            'approved_weight' => 100.000,
            'status' => SlipStatus::Approved,
            'created_by' => $tl->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(MixBatchService::class)->create([
            'house_id' => $house->id,
            'destination_type' => 'top_floor',
            'output_weight' => 110.000,
            'slips' => [['slip_id' => $slip->id, 'weight_used' => 100.000, 'qty_used' => 10]],
        ], $tl);
    }
}
