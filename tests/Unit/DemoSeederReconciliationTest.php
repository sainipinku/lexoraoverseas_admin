<?php

namespace Tests\Unit;

use App\Models\House;
use App\Services\Inventory\StockLedgerService;
use Database\Seeders\StockDeskDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_reconciles_house_raw_stock_with_ledger(): void
    {
        $this->seed(StockDeskDemoSeeder::class);

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);

        $mainHouse = House::query()->where('code', 'MH')->firstOrFail();
        $house2 = House::query()->where('code', 'H2')->firstOrFail();
        $house3 = House::query()->where('code', 'H3')->firstOrFail();

        $this->assertSame(1340.5, $ledger->houseTotalWeight($mainHouse->id));
        $this->assertSame(980.0, $ledger->houseTotalWeight($house2->id));
        $this->assertSame(1890.0, $ledger->houseTotalWeight($house3->id));
    }
}
