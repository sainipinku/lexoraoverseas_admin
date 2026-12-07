<?php

namespace Tests\Feature;

use App\Enums\SlipStatus;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebApprovalAndStockWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_dashboard_approvals_stock_and_audit_routes_render_real_data(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Neha Joshi']);
        $tl = User::factory()->bottomTl()->create(['name' => 'Ramesh Meena']);
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $product = Product::factory()->create(['code' => 'P-101', 'name' => 'Poly Sheet']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm']);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White']);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id, 'receipt_number' => 'R-0231']);

        $slip = Slip::factory()->create([
            'slip_number' => '1043',
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'gross_weight' => 125.000,
            'tare_weight' => 4.500,
            'net_weight' => 120.500,
            'status' => SlipStatus::Pending,
            'created_by' => $tl->id,
        ]);

        $this->actingAs($superAdmin)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->where('metrics.waiting_for_approval', 1)
            );

        $this->actingAs($superAdmin)
            ->get('/approvals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Approvals/Inbox')
                ->has('slips.data', 1)
            );

        $this->actingAs($superAdmin)
            ->get("/approvals/slips/{$slip->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Approvals/ReviewSlip')
                ->where('slip.slip_number', '1043')
            );

        $this->actingAs($superAdmin)
            ->post("/approvals/slips/{$slip->id}/decide", [
                'action' => 'semi_approve',
                'mode' => 'half',
                'reason' => 'Inspect remaining half',
            ])
            ->assertRedirect();

        $this->assertSame(60.250, (float) $slip->fresh()->approved_weight);
        $this->assertSame(60.250, (float) StockLedgerEntry::query()->sum('weight_delta'));

        $this->actingAs($superAdmin)->get('/stock/receipts')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stock/Receipts'));
        $this->actingAs($superAdmin)->get('/stock/raw')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stock/RawStock'));
        $this->actingAs($superAdmin)->get('/stock/history')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stock/StockHistory'));
        $this->actingAs($superAdmin)->get('/stock/mix-batches')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stock/MixBatches'));
        $this->actingAs($superAdmin)->get('/stock/transfers')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Stock/Transfers'));
        $this->actingAs($superAdmin)->get('/history')->assertOk()->assertInertia(fn (Assert $page) => $page->component('History/WhoDidWhat'));

        $this->actingAs($superAdmin)
            ->post('/stock/history/correction', [
                'house_id' => $house->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'qty_delta' => 0,
                'weight_delta' => -2.250,
                'reference_code' => 'Slip #1043',
                'reason' => 'Scale calibration correction',
            ])
            ->assertRedirect();

        $this->assertSame(58.000, (float) StockLedgerEntry::query()->sum('weight_delta'));
    }
}
