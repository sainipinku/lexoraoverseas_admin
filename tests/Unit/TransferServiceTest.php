<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Models\House;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\TransferService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class TransferServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_house_transfer_stays_in_transit_until_destination_tl_confirms(): void
    {
        $senderTl = User::factory()->bottomTl()->create();
        $receiverTl = User::factory()->bottomTl()->create();
        $outsiderTl = User::factory()->bottomTl()->create();

        $mainHouse = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $house2 = House::factory()->create(['name' => 'House 2', 'code' => 'H2']);
        $senderTl->houses()->attach($mainHouse);
        $receiverTl->houses()->attach($house2);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $ledger->append($mainHouse->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 50, 500.000, 'slip', 1, 'Slip #1001', $senderTl);

        /** @var TransferService $service */
        $service = app(TransferService::class);
        $transfer = $service->create([
            'transfer_type' => TransferType::HouseTransfer->value,
            'from_house_id' => $mainHouse->id,
            'to_house_id' => $house2->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 20,
            'weight' => 200.000,
        ], $senderTl);

        $this->assertSame(TransferStatus::InTransit, $transfer->status);
        $this->assertSame(300.000, $ledger->currentRawStockWeight($mainHouse->id, $product->id, $variant->id, $colour->id));
        $this->assertSame(0.0, $ledger->currentRawStockWeight($house2->id, $product->id, $variant->id, $colour->id));

        try {
            $service->confirm($transfer, $outsiderTl);
            $this->fail('Outsider TL should not confirm destination transfer');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('assigned', strtolower($e->getMessage()));
        }

        $confirmed = $service->confirm($transfer->fresh(), $receiverTl);
        $this->assertSame(TransferStatus::Confirmed, $confirmed->status);
        $this->assertSame(200.000, $ledger->currentRawStockWeight($house2->id, $product->id, $variant->id, $colour->id));
    }

    public function test_client_sale_deducts_stock_and_blocks_overselling(): void
    {
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();
        $tl->houses()->attach($house);
        $client = Party::factory()->client()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        app(StockLedgerService::class)->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 10, 100.000, 'slip', 1, 'Slip #1002', $tl);

        /** @var TransferService $service */
        $service = app(TransferService::class);
        $sale = $service->create([
            'transfer_type' => TransferType::ClientSale->value,
            'from_house_id' => $house->id,
            'client_id' => $client->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 6,
            'weight' => 60.000,
        ], $tl);

        $this->assertSame(TransferStatus::SentToClient, $sale->status);
        $this->assertSame(40.000, app(StockLedgerService::class)->currentRawStockWeight($house->id, $product->id, $variant->id, $colour->id));

        $this->expectException(InvalidArgumentException::class);
        $service->create([
            'transfer_type' => TransferType::ClientSale->value,
            'from_house_id' => $house->id,
            'client_id' => $client->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'qty' => 5,
            'weight' => 50.000,
        ], $tl);
    }
}
