<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Models\AuditLog;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_soft_deleted_user_loses_permissions_while_preserving_historical_relations(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Deleted Admin']);
        $tl = User::factory()->bottomTl()->create(['name' => 'Deleted TL']);
        $house = House::factory()->create();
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
            'created_by' => $tl->id,
            'decided_by' => $admin->id,
        ]);

        $entry = app(StockLedgerService::class)->append(
            $house->id,
            $product->id,
            $variant->id,
            $colour->id,
            LedgerEntryType::In,
            10,
            100.0,
            'slip',
            $slip->id,
            $slip->slip_number,
            $admin
        );

        $audit = app(AuditLogger::class)->log(
            actor: $admin,
            action: 'approved_slip',
            recordType: 'slip',
            recordId: $slip->id,
            recordLabel: $slip->slip_number,
            summary: 'Approved slip before soft delete',
        );

        $admin->delete();
        $tl->delete();

        $this->assertSoftDeleted('users', ['id' => $admin->id]);
        $this->assertSoftDeleted('users', ['id' => $tl->id]);

        $permissions = app(PermissionService::class);
        $this->assertFalse($permissions->hasPermission($admin->fresh(['department']), PermissionKey::ApproveSlips));
        $this->assertFalse($permissions->canAccessHouse($admin->fresh(), $house->id));

        $this->assertSame('Deleted TL', $receipt->fresh()->creator?->name);
        $this->assertSame('Deleted TL', $slip->fresh()->creator?->name);
        $this->assertSame('Deleted Admin', $slip->fresh()->decider?->name);
        $this->assertSame('Deleted Admin', $entry->fresh()->actor?->name);
        $this->assertSame('Deleted Admin', AuditLog::query()->findOrFail($audit->id)->actor?->name);
    }
}
