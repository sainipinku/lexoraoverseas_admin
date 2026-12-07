<?php

namespace Tests\Unit;

use App\Enums\LedgerEntryType;
use App\Models\House;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class CacheSerializationSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Use 'file' cache store so PHP serialize/unserialize runs with Laravel's serializable_classes => false
        Config::set('cache.default', 'file');
        Cache::store('file')->flush();
    }

    public function test_house_raw_stock_summary_survives_serialized_cache_reads(): void
    {
        $user = User::factory()->admin()->create();
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $ledger->append($house->id, $product->id, $variant->id, $colour->id, LedgerEntryType::In, 10, 120.5, 'slip', 1, 'Slip #1043', $user);

        $first = $ledger->houseRawStockSummary();
        $second = $ledger->houseRawStockSummary();

        $this->assertCount(1, $first);
        $this->assertCount(1, $second);
        $this->assertSame('Main House', $second->first()['name']);
        $this->assertSame(120.5, $second->first()['total_weight']);
    }

    public function test_tl_bootstrap_catalog_survives_serialized_cache_reads(): void
    {
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);
        $tl = User::factory()->bottomTl()->create();
        $tl->houses()->attach($house);

        $product = Product::factory()->create(['name' => 'Poly Sheet', 'code' => 'P-101']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '2 mm']);
        ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'White']);
        Party::factory()->supplier()->create(['name' => 'Shree Plastics']);

        $this->actingAs($tl, 'sanctum')->getJson('/api/v1/tl/bootstrap')->assertOk();
        $second = $this->actingAs($tl, 'sanctum')->getJson('/api/v1/tl/bootstrap')->assertOk();

        $this->assertSame('Poly Sheet', $second->json('products.0.name'));
        $this->assertSame('2 mm', $second->json('products.0.variants.0.name'));
        $this->assertSame('Shree Plastics', $second->json('parties.0.name'));
    }
}
