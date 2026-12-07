<?php

namespace Tests\Unit;

use App\Enums\SlipStatus;
use App\Models\AuditLog;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Inventory\SlipApprovalService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SlipApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $tl;

    private User $admin;

    private House $house;

    private Slip $slip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->tl = User::factory()->bottomTl()->create(['name' => 'Ramesh Meena']);
        $this->admin = User::factory()->admin()->create(['name' => 'Anil Rao']);
        $this->house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);

        $product = Product::factory()->create(['code' => 'P-101', 'name' => 'Poly Sheet']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm']);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White']);
        $receipt = Receipt::factory()->create(['house_id' => $this->house->id, 'created_by' => $this->tl->id]);

        $this->slip = Slip::factory()->create([
            'slip_number' => '1043',
            'receipt_id' => $receipt->id,
            'house_id' => $this->house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 20,
            'gross_weight' => 125.000,
            'tare_weight' => 4.500,
            'net_weight' => 120.500,
            'status' => SlipStatus::Pending,
            'created_by' => $this->tl->id,
        ]);
    }

    public function test_approve_full_updates_slip_posts_ledger_and_logs_audit(): void
    {
        /** @var SlipApprovalService $service */
        $service = app(SlipApprovalService::class);

        $updated = $service->decide($this->slip, $this->admin, 'approve');

        $this->assertSame(SlipStatus::Approved, $updated->status);
        $this->assertSame(120.500, (float) $updated->approved_weight);
        $this->assertSame(0.0, (float) $updated->held_weight);
        $this->assertSame(0.0, (float) $updated->rejected_weight);

        $ledger = StockLedgerEntry::query()->where('reference_code', 'Slip #1043')->first();
        $this->assertNotNull($ledger);
        $this->assertSame(120.500, (float) $ledger->weight_delta);
        $this->assertSame(120.500, (float) $ledger->running_balance_weight);

        $audit = AuditLog::query()->where('record_label', 'Slip #1043')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('approved_slip', $audit->action);
        $this->assertSame('pending', $audit->before_values['status']);
        $this->assertSame('approved', $audit->after_values['status']);
    }

    public function test_semi_approve_half_holds_remainder_out_of_stock_until_resolved(): void
    {
        /** @var SlipApprovalService $service */
        $service = app(SlipApprovalService::class);

        $semi = $service->decide($this->slip, $this->admin, 'semi_approve', [
            'mode' => 'half',
            'reason' => 'Inspect remaining bundles',
        ]);

        $this->assertSame(SlipStatus::OnHold, $semi->status);
        $this->assertSame(60.250, (float) $semi->approved_weight);
        $this->assertSame(60.250, (float) $semi->held_weight);

        $ledgerSum = (float) StockLedgerEntry::query()->where('house_id', $this->house->id)->sum('weight_delta');
        $this->assertSame(60.250, $ledgerSum);

        // Now resolve held weight as custom 40.000 approved and 20.250 rejected
        $resolved = $service->decide($semi->fresh(), $this->admin, 'resolve_held', [
            'approve_weight' => 40.000,
            'reject_weight' => 20.250,
            'reason' => '20.25 kg damaged',
        ]);

        $this->assertSame(SlipStatus::SemiApproved, $resolved->status);
        $this->assertSame(100.250, (float) $resolved->approved_weight);
        $this->assertSame(0.0, (float) $resolved->held_weight);
        $this->assertSame(20.250, (float) $resolved->rejected_weight);

        $ledgerSumAfter = (float) StockLedgerEntry::query()->where('house_id', $this->house->id)->sum('weight_delta');
        $this->assertSame(100.250, $ledgerSumAfter);
    }

    public function test_reject_requires_reason_and_posts_no_stock(): void
    {
        /** @var SlipApprovalService $service */
        $service = app(SlipApprovalService::class);

        $this->expectException(InvalidArgumentException::class);
        $service->decide($this->slip, $this->admin, 'reject', ['reason' => '']);
    }

    public function test_creator_cannot_self_approve_their_own_slip(): void
    {
        /** @var SlipApprovalService $service */
        $service = app(SlipApprovalService::class);

        $adminCreatorSlip = Slip::factory()->create([
            'slip_number' => '1099',
            'receipt_id' => $this->slip->receipt_id,
            'house_id' => $this->house->id,
            'product_id' => $this->slip->product_id,
            'product_variant_id' => $this->slip->product_variant_id,
            'colour_id' => $this->slip->colour_id,
            'gross_weight' => 52.000,
            'tare_weight' => 2.000,
            'net_weight' => 50.000,
            'created_by' => $this->admin->id,
        ]);

        $this->expectException(AuthorizationException::class);
        $service->decide($adminCreatorSlip, $this->admin, 'approve');
    }
}
