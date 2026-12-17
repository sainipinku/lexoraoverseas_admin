<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Enums\ProductStage;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use App\Services\Inventory\ScanLookupService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanLookupServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_agreed_product_identifiers_sku_codes_and_slip_qr_codes(): void
    {
        $user = User::factory()->superAdmin()->create();
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $product = Product::factory()->create([
            'code' => 'P-501',
            'agreed_identifier' => 'LEX-AGREED-501',
            'name' => 'Brass Sheet',
            'product_stage' => ProductStage::RawMaterial,
            'cost_rate' => 320.00,
        ]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '1.5 mm']);
        $colour = ProductVariantColour::factory()->create([
            'product_variant_id' => $variant->id,
            'name' => 'Gold',
            'sku_code' => 'LEX-SKU-501-GLD',
            'cost_rate' => 335.00,
        ]);

        app(StockLedgerService::class)->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 5, 50.000, 'opening', 0, 'OPEN-501', $user);

        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $user->id, 'receipt_number' => 'R-0901']);
        Slip::factory()->create([
            'slip_number' => '2005',
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qr_payload' => 'SD-SLIP:2005',
            'created_by' => $user->id,
        ]);

        /** @var ScanLookupService $lookup */
        $lookup = app(ScanLookupService::class);

        $byProductId = $lookup->resolve('LEX-AGREED-501', $user);
        $this->assertSame('product', $byProductId['type']);
        $this->assertSame('P-501', $byProductId['product']['code']);
        $this->assertSame(50.0, $byProductId['stock_total_weight']);

        $bySku = $lookup->resolve('LEX-SKU-501-GLD', $user);
        $this->assertSame('sku', $bySku['type']);
        $this->assertSame('Gold', $bySku['matched_colour']['name']);
        $this->assertSame('335.00', $bySku['matched_colour']['cost_rate']);

        $bySlipQr = $lookup->resolve('SD-SLIP:2005', $user);
        $this->assertSame('slip', $bySlipQr['type']);
        $this->assertSame('2005', $bySlipQr['slip']['slip_number']);
    }
}
