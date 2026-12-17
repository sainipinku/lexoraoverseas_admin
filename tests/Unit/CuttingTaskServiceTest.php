<?php

namespace Tests\Unit;

use App\Enums\CuttingTaskStatus;
use App\Enums\LedgerEntryType;
use App\Enums\ProductStage;
use App\Enums\StockBucket;
use App\Models\Department;
use App\Models\House;
use App\Models\Machine;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Inventory\CuttingTaskService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CuttingTaskServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_cutting_task_issues_material_computes_balance_wastage_and_transfers_to_house_work_stock(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create(['is_active' => true]);
        $dept = Department::factory()->create(['code' => 'bottom_floor', 'name' => 'Bottom Floor', 'is_active' => true]);
        $tl->houses()->attach($house);

        $machine = Machine::query()->create([
            'name' => 'Cutter M1',
            'code' => 'M-CUT-1',
            'house_id' => $house->id,
            'department_id' => $dept->id,
            'is_active' => true,
        ]);

        $rawProd = Product::factory()->create(['code' => 'R-101', 'product_stage' => ProductStage::RawMaterial]);
        $rawVar = ProductVariant::factory()->create(['product_id' => $rawProd->id, 'name' => 'Roll']);
        $rawCol = ProductVariantColour::factory()->create(['product_variant_id' => $rawVar->id, 'name' => 'White']);

        $cutProd = Product::factory()->create(['code' => 'S-201', 'product_stage' => ProductStage::SemiFinished]);
        $cutVar = ProductVariant::factory()->create(['product_id' => $cutProd->id, 'name' => 'Sheet']);
        $cutCol = ProductVariantColour::factory()->create(['product_variant_id' => $cutVar->id, 'name' => 'White']);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $ledger->append(
            houseId: $house->id,
            productId: $rawProd->id,
            variantId: $rawVar->id,
            colourId: $rawCol->id,
            type: LedgerEntryType::In,
            qtyDelta: 20,
            weightDelta: 200.000,
            referenceType: 'slip',
            referenceId: 1,
            referenceCode: 'Slip #1001',
            actor: $tl,
            departmentId: $dept->id,
            locationName: 'Bay 1',
            stockBucket: StockBucket::Raw->value,
        );

        /** @var CuttingTaskService $cutting */
        $cutting = app(CuttingTaskService::class);

        // Over-issue is blocked
        try {
            $cutting->assign([
                'house_id' => $house->id,
                'department_id' => $dept->id,
                'machine_id' => $machine->id,
                'assigned_to' => $tl->id,
                'input_product_id' => $rawProd->id,
                'input_variant_id' => $rawVar->id,
                'input_colour_id' => $rawCol->id,
                'output_product_id' => $cutProd->id,
                'output_variant_id' => $cutVar->id,
                'output_colour_id' => $cutCol->id,
                'issued_qty' => 25,
                'issued_weight' => 250.000,
            ], $tl);
            $this->fail('Should block over-issuing raw stock');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds', strtolower($e->getMessage()));
        }

        // Assign 100 kg (10 pcs) to Cutter M1
        $task = $cutting->assign([
            'house_id' => $house->id,
            'department_id' => $dept->id,
            'location_name' => 'Cutting Bay',
            'machine_id' => $machine->id,
            'assigned_to' => $tl->id,
            'input_product_id' => $rawProd->id,
            'input_variant_id' => $rawVar->id,
            'input_colour_id' => $rawCol->id,
            'output_product_id' => $cutProd->id,
            'output_variant_id' => $cutVar->id,
            'output_colour_id' => $cutCol->id,
            'issued_qty' => 10,
            'issued_weight' => 100.000,
        ], $tl);

        $this->assertSame(CuttingTaskStatus::Pending, $task->status);
        $this->assertSame(100.000, $ledger->currentRawStockWeight($house->id, $rawProd->id, $rawVar->id, $rawCol->id));

        // Complete task: consumed 80 kg (8 pcs), output 74 kg (70 pcs), balance = 20 kg (2 pcs) returned, wastage = 6 kg
        $completed = $cutting->complete($task, [
            'consumed_qty' => 8,
            'consumed_weight' => 80.000,
            'output_qty' => 70,
            'output_weight' => 74.000,
            'auto_transfer_to_house_work' => false,
        ], $tl);

        $this->assertSame(CuttingTaskStatus::Completed, $completed->status);
        $this->assertSame(20.000, (float) $completed->balance_weight);
        $this->assertSame(2, $completed->balance_qty);
        $this->assertSame(6.000, (float) $completed->wastage_weight);
        $this->assertSame(7.50, (float) $completed->wastage_percent);
        $this->assertFalse($completed->transferred_to_house_work);

        // Balance 20 kg returned to raw stock -> raw stock is now 120 kg
        $this->assertSame(120.000, $ledger->currentRawStockWeight($house->id, $rawProd->id, $rawVar->id, $rawCol->id));

        // Transfer cut output (74 kg) to available house-work stock
        $transferred = $cutting->transferToHouseWork($completed, $tl);
        $this->assertTrue($transferred->transferred_to_house_work);
        $this->assertSame(74.000, $ledger->currentStockWeight($house->id, $cutProd->id, $cutVar->id, $cutCol->id, StockBucket::HouseWork->value));

        // Duplicate transfer is blocked
        $this->expectException(InvalidArgumentException::class);
        $cutting->transferToHouseWork($transferred->fresh(), $tl);
    }
}
