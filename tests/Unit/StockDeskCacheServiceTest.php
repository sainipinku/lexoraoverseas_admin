<?php

namespace Tests\Unit;

use App\Services\Cache\StockDeskCacheService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StockDeskCacheServiceTest extends TestCase
{
    public function test_remember_caches_value_and_invalidate_namespace_forces_recomputation(): void
    {
        Cache::flush();

        /** @var StockDeskCacheService $cache */
        $cache = app(StockDeskCacheService::class);

        $calls = 0;
        $first = $cache->remember('dashboard', 'summary:all', 60, function () use (&$calls) {
            $calls++;

            return ['raw_kg' => 1000.5, 'calls' => $calls];
        });

        $second = $cache->remember('dashboard', 'summary:all', 60, function () use (&$calls) {
            $calls++;

            return ['raw_kg' => 9999.0, 'calls' => $calls];
        });

        $this->assertSame(1, $calls);
        $this->assertSame($first, $second);

        $cache->invalidate('dashboard');

        $third = $cache->remember('dashboard', 'summary:all', 60, function () use (&$calls) {
            $calls++;

            return ['raw_kg' => 2500.0, 'calls' => $calls];
        });

        $this->assertSame(2, $calls);
        $this->assertSame(2500.0, $third['raw_kg']);
    }

    public function test_with_lock_executes_callback_atomically(): void
    {
        /** @var StockDeskCacheService $cache */
        $cache = app(StockDeskCacheService::class);

        $result = $cache->withLock('slip:1043', 5, fn () => 'locked-ok');

        $this->assertSame('locked-ok', $result);
    }
}
