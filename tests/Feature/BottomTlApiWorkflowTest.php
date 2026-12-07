<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\House;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BottomTlApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_full_bottom_floor_milestone_1_cycle_across_tl_api_and_admin_web(): void
    {
        $bottomDept = Department::factory()->create(['code' => 'bottom_floor', 'name' => 'Bottom Floor']);
        $topDept = Department::factory()->create(['code' => 'top_floor', 'name' => 'Top Floor']);
        $mainHouse = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $house2 = House::factory()->create(['name' => 'House 2', 'code' => 'H2']);

        $admin = User::factory()->admin()->create(['login_id' => 'anil.rao']);
        $senderTl = User::factory()->bottomTl()->create([
            'login_id' => 'ramesh.m',
            'department_id' => $bottomDept->id,
            'password' => Hash::make('secret123'),
        ]);
        $senderTl->houses()->attach($mainHouse);

        $receiverTl = User::factory()->bottomTl()->create([
            'login_id' => 'sunil.v',
            'department_id' => $bottomDept->id,
            'password' => Hash::make('secret123'),
        ]);
        $receiverTl->houses()->attach($house2);

        $supplier = Party::factory()->supplier()->create(['name' => 'Shree Plastics']);
        $product = Product::factory()->create(['code' => 'P-101', 'name' => 'Poly Sheet']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm']);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White']);

        // 1. Mobile TL login issues Sanctum token; Admin web user cannot access TL API
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'login_id' => 'ramesh.m',
            'password' => 'secret123',
        ])->assertOk();
        $token = $loginRes->json('token');

        $adminToken = $admin->createToken('web-check')->plainTextToken;
        $this->withToken($adminToken)
            ->getJson('/api/v1/tl/bootstrap')
            ->assertForbidden();

        Auth::forgetGuards();

        // 2. TL creates receipt & slip with Idempotency-Key (replay returns same slip, no duplicate)
        $payload = [
            'house_id' => $mainHouse->id,
            'supplier_id' => $supplier->id,
            'vehicle_number' => 'RJ14 AB 1234',
            'idempotency_key' => 'rcpt-key-001',
            'slips' => [
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'colour_id' => $colour->id,
                    'qty' => 20,
                    'gross_weight' => 125.000,
                    'tare_weight' => 4.500,
                    'idempotency_key' => 'slip-key-001',
                ],
            ],
        ];

        $firstCreate = $this->withToken($token)
            ->postJson('/api/v1/tl/receipts', $payload)
            ->assertCreated();
        $slipId = $firstCreate->json('slips.0.id');

        $this->withToken($token)
            ->postJson('/api/v1/tl/receipts', $payload)
            ->assertOk()
            ->assertJsonPath('slips.0.id', $slipId);

        // 3. Admin semi-approves 100.000 kg (holds 20.500 kg)
        Auth::forgetGuards();
        $this->actingAs($admin)
            ->post("/approvals/slips/{$slipId}/decide", [
                'action' => 'semi_approve',
                'mode' => 'custom',
                'approve_weight' => 100.000,
                'reason' => 'Verify remaining 20.5 kg',
            ])
            ->assertRedirect();

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $this->assertSame(100.000, $ledger->currentRawStockWeight($mainHouse->id, $product->id, $variant->id, $colour->id));

        // 4. TL mixes 40.000 kg (38.000 kg output, 2.000 kg wastage)
        Auth::forgetGuards();
        $this->withToken($token)
            ->postJson('/api/v1/tl/mix-batches', [
                'house_id' => $mainHouse->id,
                'destination_type' => 'top_floor',
                'target_department_id' => $topDept->id,
                'output_weight' => 38.000,
                'idempotency_key' => 'mix-key-001',
                'slips' => [
                    ['slip_id' => $slipId, 'weight_used' => 40.000, 'qty_used' => 6],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('batch.wastage_weight', '2.000');

        $this->assertSame(60.000, $ledger->currentRawStockWeight($mainHouse->id, $product->id, $variant->id, $colour->id));

        // 5. TL transfers 25.000 kg to House 2 -> In Transit -> House 2 TL confirms -> House 2 gets 25.000 kg
        $transferRes = $this->withToken($token)
            ->postJson('/api/v1/tl/transfers', [
                'transfer_type' => 'house_transfer',
                'from_house_id' => $mainHouse->id,
                'to_house_id' => $house2->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'qty' => 5,
                'weight' => 25.000,
                'idempotency_key' => 'tx-key-001',
            ])
            ->assertCreated();
        $transferId = $transferRes->json('transfer.id');

        $this->assertSame(35.000, $ledger->currentRawStockWeight($mainHouse->id, $product->id, $variant->id, $colour->id));
        $this->assertSame(0.0, $ledger->currentRawStockWeight($house2->id, $product->id, $variant->id, $colour->id));

        Auth::forgetGuards();
        $this->actingAs($receiverTl, 'sanctum')
            ->postJson("/api/v1/tl/transfers/{$transferId}/confirm")
            ->assertOk()
            ->assertJsonPath('transfer.status', 'confirmed');

        $this->assertSame(25.000, $ledger->currentRawStockWeight($house2->id, $product->id, $variant->id, $colour->id));
    }

    public function test_web_user_cannot_login_or_access_tl_mobile_api(): void
    {
        $admin = User::factory()->admin()->create([
            'login_id' => 'anil.rao',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login_id' => 'anil.rao',
            'password' => 'secret123',
        ])->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/tl/bootstrap')
            ->assertForbidden();
    }
}
