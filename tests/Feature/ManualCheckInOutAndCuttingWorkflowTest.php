<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Enums\ProductStage;
use App\Enums\StockBucket;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Enums\UserRole;
use App\Models\CuttingTask;
use App\Models\DeliveryPerson;
use App\Models\Department;
use App\Models\House;
use App\Models\Machine;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManualCheckInOutAndCuttingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_full_manual_web_workflow_from_bom_checkin_cutting_housework_to_checkout_and_scan(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Neha Joshi']);
        $bottomTl = User::factory()->bottomTl()->create(['name' => 'Ramesh Meena']);

        $house1 = House::factory()->create(['name' => 'Main House', 'code' => 'MH', 'is_active' => true]);
        $house2 = House::factory()->create(['name' => 'House 2', 'code' => 'H2', 'is_active' => true]);
        $bottomDept = Department::factory()->create(['name' => 'Bottom Floor', 'code' => 'bottom_floor', 'is_active' => true]);
        $topDept = Department::factory()->create(['name' => 'Top Floor', 'code' => 'top_floor', 'is_active' => true]);
        $bottomTl->houses()->attach([$house1->id, $house2->id]);

        $supplier = Party::factory()->supplier()->create(['name' => 'Shree Metals']);
        $client = Party::factory()->client()->create(['name' => 'Jaipur Handicrafts']);
        $delivery = DeliveryPerson::factory()->create(['name' => 'Mohan Lal']);

        // 1. Create Raw Material + Finished Product with BOM Component Requirements
        $this->actingAs($superAdmin)->post('/masters/products', [
            'name' => 'Raw Coil',
            'code' => 'RAW-100',
            'agreed_identifier' => 'AG-RAW-100',
            'product_stage' => ProductStage::RawMaterial->value,
            'counting_unit' => 'kg',
            'cost_rate' => 95.50,
            'is_active' => true,
            'variants' => [
                ['name' => '2 mm', 'colours' => [['name' => 'Natural', 'sku_code' => 'SKU-RAW-NAT', 'cost_rate' => 98.00]]],
            ],
        ])->assertRedirect();

        $rawProd = Product::query()->where('code', 'RAW-100')->firstOrFail();
        $rawVar = ProductVariant::query()->where('product_id', $rawProd->id)->firstOrFail();
        $rawCol = ProductVariantColour::query()->where('product_variant_id', $rawVar->id)->firstOrFail();

        $this->actingAs($superAdmin)->post('/masters/products', [
            'name' => 'Cut Blank',
            'code' => 'CUT-200',
            'agreed_identifier' => 'AG-CUT-200',
            'product_stage' => ProductStage::SemiFinished->value,
            'counting_unit' => 'pcs',
            'cost_rate' => 140.00,
            'is_active' => true,
            'variants' => [
                ['name' => 'Small', 'colours' => [['name' => 'Natural', 'sku_code' => 'SKU-CUT-NAT', 'cost_rate' => 145.00]]],
            ],
            'components' => [
                [
                    'component_product_id' => $rawProd->id,
                    'component_variant_id' => $rawVar->id,
                    'component_colour_id' => $rawCol->id,
                    'required_qty' => 1,
                    'required_weight' => 1.250,
                    'wastage_percent' => 5.0,
                    'notes' => 'Primary sheet input',
                ],
            ],
        ])->assertRedirect();

        $cutProd = Product::query()->where('code', 'CUT-200')->firstOrFail();
        $cutVar = ProductVariant::query()->where('product_id', $cutProd->id)->firstOrFail();
        $cutCol = ProductVariantColour::query()->where('product_variant_id', $cutVar->id)->firstOrFail();

        $this->assertDatabaseHas('product_components', [
            'parent_product_id' => $cutProd->id,
            'component_product_id' => $rawProd->id,
        ]);

        // Verify auto-generated product code when code is omitted
        $this->actingAs($superAdmin)->post('/masters/products', [
            'name' => 'Auto Coded Sheet',
            'product_stage' => ProductStage::RawMaterial->value,
            'counting_unit' => 'kg',
            'cost_rate' => 95.00,
            'is_active' => true,
            'variants' => [['name' => 'Standard', 'colours' => ['Clear']]],
        ])->assertRedirect();

        $autoProd = Product::query()->where('name', 'Auto Coded Sheet')->firstOrFail();
        $this->assertMatchesRegularExpression('/^P-\d+$/', $autoProd->code);

        // 2. Create Machine manually
        $this->actingAs($superAdmin)->post('/masters/machines', [
            'name' => 'Hydraulic Cutter 1',
            'code' => 'HC-01',
            'house_id' => $house1->id,
            'department_id' => $bottomDept->id,
            'is_active' => true,
        ])->assertRedirect();

        $machine = Machine::query()->where('code', 'HC-01')->firstOrFail();

        // 3. Manual Check-In on Web (with instant verify when weighed by Receiving TL; self-verify blocked)
        $this->actingAs($superAdmin)->post('/stock/receipts', [
            'house_id' => $house1->id,
            'department_id' => $bottomDept->id,
            'location_name' => 'Bay A',
            'receipt_purpose' => 'purchase',
            'purchase_reference' => 'PO-7781',
            'purchase_date' => '2026-12-16',
            'is_sample' => false,
            'supplier_id' => $supplier->id,
            'delivery_person_id' => $delivery->id,
            'vehicle_number' => 'RJ14 XY 9900',
            'weighed_by' => $superAdmin->id,
            'verify_now' => true,
            'slips' => [
                [
                    'product_id' => $rawProd->id,
                    'product_variant_id' => $rawVar->id,
                    'colour_id' => $rawCol->id,
                    'qty' => 10,
                    'gross_weight' => 105.000,
                    'tare_weight' => 5.000,
                ],
            ],
        ])->assertSessionHasErrors('verify_now');

        $this->actingAs($superAdmin)->post('/stock/receipts', [
            'house_id' => $house1->id,
            'department_id' => $bottomDept->id,
            'location_name' => 'Bay A',
            'receipt_purpose' => 'purchase',
            'purchase_reference' => 'PO-7781',
            'purchase_date' => '2026-12-16',
            'is_sample' => false,
            'supplier_id' => $supplier->id,
            'delivery_person_id' => $delivery->id,
            'vehicle_number' => 'RJ14 XY 9900',
            'weighed_by' => $bottomTl->id,
            'verify_now' => true,
            'slips' => [
                [
                    'product_id' => $rawProd->id,
                    'product_variant_id' => $rawVar->id,
                    'colour_id' => $rawCol->id,
                    'qty' => 10,
                    'gross_weight' => 105.000,
                    'tare_weight' => 5.000,
                ],
            ],
        ])->assertRedirect();

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $this->assertSame(100.000, $ledger->currentRawStockWeight($house1->id, $rawProd->id, $rawVar->id, $rawCol->id));

        // 4. Stock Breakdown filters by Department, Location, Bucket, Product, Variant
        $this->actingAs($superAdmin)
            ->get("/stock/raw?house_id={$house1->id}&department_id={$bottomDept->id}&stock_bucket=raw")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/RawStock')
                ->has('rows', 1)
                ->where('rows.0.department_name', 'Bottom Floor')
                ->where('rows.0.location_name', 'Bay A')
                ->where('rows.0.stock_bucket', 'raw')
            );

        // 5. Manual Web Cutting Workflow: Assign -> Complete -> Transfer to House-Work Stock
        $this->actingAs($superAdmin)->post('/stock/cutting', [
            'house_id' => $house1->id,
            'department_id' => $bottomDept->id,
            'location_name' => 'Cutting Zone 1',
            'machine_id' => $machine->id,
            'assigned_to' => $bottomTl->id,
            'input_product_id' => $rawProd->id,
            'input_variant_id' => $rawVar->id,
            'input_colour_id' => $rawCol->id,
            'output_product_id' => $cutProd->id,
            'output_variant_id' => $cutVar->id,
            'output_colour_id' => $cutCol->id,
            'issued_qty' => 5,
            'issued_weight' => 50.000,
        ])->assertRedirect();

        $task = CuttingTask::query()->firstOrFail();

        $this->actingAs($superAdmin)->get('/stock/cutting?tab=pending')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stock/CuttingTasks')
                ->has('tasks.data', 1)
                ->where('counts.pending', 1)
            );

        $this->actingAs($superAdmin)->post("/stock/cutting/{$task->id}/complete", [
            'consumed_qty' => 4,
            'consumed_weight' => 40.000,
            'output_qty' => 30,
            'output_weight' => 37.500,
            'auto_transfer_to_house_work' => false,
        ])->assertRedirect();

        $this->actingAs($superAdmin)->post("/stock/cutting/{$task->id}/transfer-house-work")
            ->assertRedirect();

        $this->assertSame(60.000, $ledger->currentRawStockWeight($house1->id, $rawProd->id, $rawVar->id, $rawCol->id));
        $this->assertSame(37.500, $ledger->currentStockWeight($house1->id, $cutProd->id, $cutVar->id, $cutCol->id, StockBucket::HouseWork->value));

        // 6. Manual Web Check-Out: Department/House Transfer + Web Confirm + Client Sample
        $this->actingAs($superAdmin)->post('/stock/transfers', [
            'transfer_type' => TransferType::HouseTransfer->value,
            'from_house_id' => $house1->id,
            'from_department_id' => $bottomDept->id,
            'to_house_id' => $house2->id,
            'to_department_id' => $topDept->id,
            'from_location' => 'House-Work Stock',
            'to_location' => 'Top Floor Rack',
            'stock_bucket' => StockBucket::HouseWork->value,
            'product_id' => $cutProd->id,
            'product_variant_id' => $cutVar->id,
            'colour_id' => $cutCol->id,
            'qty' => 10,
            'weight' => 12.500,
            'delivery_person_id' => $delivery->id,
        ])->assertRedirect();

        $transfer = \App\Models\Transfer::query()->latest('id')->firstOrFail();
        $this->assertSame(TransferStatus::InTransit, $transfer->status);

        $this->actingAs($superAdmin)->post("/stock/transfers/{$transfer->id}/confirm")->assertRedirect();
        $this->assertSame(TransferStatus::Confirmed, $transfer->fresh()->status);
        $this->assertSame(12.500, $ledger->currentStockWeight($house2->id, $cutProd->id, $cutVar->id, $cutCol->id, StockBucket::HouseWork->value));

        // Client Sample check-out
        $this->actingAs($superAdmin)->post('/stock/transfers', [
            'transfer_type' => TransferType::ClientSample->value,
            'from_house_id' => $house1->id,
            'stock_bucket' => StockBucket::HouseWork->value,
            'client_id' => $client->id,
            'is_sample' => true,
            'product_id' => $cutProd->id,
            'product_variant_id' => $cutVar->id,
            'colour_id' => $cutCol->id,
            'qty' => 2,
            'weight' => 2.500,
        ])->assertRedirect();

        $this->assertSame(22.500, $ledger->currentStockWeight($house1->id, $cutProd->id, $cutVar->id, $cutCol->id, StockBucket::HouseWork->value));

        // 7. Scan-Based Lookup (Web + Mobile TL API)
        $this->actingAs($superAdmin)
            ->getJson('/scan/lookup?q=SKU-CUT-NAT')
            ->assertOk()
            ->assertJsonPath('type', 'sku')
            ->assertJsonPath('product.code', 'CUT-200');

        $this->actingAs($bottomTl, 'sanctum')
            ->getJson('/api/v1/tl/scan/AG-RAW-100')
            ->assertOk()
            ->assertJsonPath('type', 'product')
            ->assertJsonPath('product.code', 'RAW-100');

        // 8. Mobile TL Cutting API parity
        $this->actingAs($bottomTl, 'sanctum')
            ->postJson('/api/v1/tl/cutting-tasks', [
                'house_id' => $house1->id,
                'department_id' => $bottomDept->id,
                'machine_id' => $machine->id,
                'input_product_id' => $rawProd->id,
                'input_variant_id' => $rawVar->id,
                'input_colour_id' => $rawCol->id,
                'output_product_id' => $cutProd->id,
                'output_variant_id' => $cutVar->id,
                'output_colour_id' => $cutCol->id,
                'issued_qty' => 1,
                'issued_weight' => 10.000,
            ])
            ->assertCreated();
    }

    public function test_new_workflow_permissions_are_enforced(): void
    {
        $admin = User::factory()->admin()->create();
        $house = House::factory()->create(['is_active' => true]);

        foreach ([
            PermissionKey::RecordCheckIn,
            PermissionKey::RecordCheckOut,
            PermissionKey::ConfirmTransfersWeb,
            PermissionKey::SeeCuttingTasks,
            PermissionKey::ManageCuttingTasks,
            PermissionKey::TransferHouseWork,
            PermissionKey::SeeMachines,
            PermissionKey::ManageMachines,
            PermissionKey::ScanLookup,
        ] as $key) {
            $perm = Permission::query()->where('key', $key->value)->firstOrFail();
            RolePermission::query()->updateOrCreate(
                ['role' => UserRole::Admin->value, 'permission_id' => $perm->id],
                ['allowed' => false]
            );
        }
        app(PermissionService::class)->invalidateRbacCache();

        $this->actingAs($admin)->get('/stock/cutting')->assertRedirect(route('home'));
        $this->actingAs($admin)->get('/masters/machines')->assertRedirect(route('home'));
        $this->actingAs($admin)->post('/stock/receipts', ['house_id' => $house->id])->assertForbidden();
        $this->actingAs($admin)->post('/stock/transfers', ['from_house_id' => $house->id])->assertForbidden();
        $this->actingAs($admin)->post('/stock/cutting', ['house_id' => $house->id])->assertForbidden();
        $this->actingAs($admin)->post('/masters/machines', ['name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->getJson('/scan/lookup?q=P-101')->assertForbidden();
    }
}
