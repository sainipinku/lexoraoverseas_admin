<?php

namespace App\Services\Cache;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class StockDeskCacheService
{
    public function remember(string $namespace, string $key, int $ttlSeconds, Closure $callback): mixed
    {
        $versionedKey = $this->versionedKey($namespace, $key);

        try {
            $store = $this->primaryStore();
            $value = $store->remember($versionedKey, $ttlSeconds, $callback);
            if ($this->containsIncompleteClass($value)) {
                $store->forget($versionedKey);
                $value = $store->remember($versionedKey, $ttlSeconds, $callback);
            }

            return $value;
        } catch (Throwable $e) {
            Log::warning('Primary cache store unavailable; falling back cleanly.', [
                'namespace' => $namespace,
                'error' => $e->getMessage(),
            ]);

            $fallback = $this->fallbackStore();
            $value = $fallback->remember($versionedKey, $ttlSeconds, $callback);
            if ($this->containsIncompleteClass($value)) {
                $fallback->forget($versionedKey);
                $value = $fallback->remember($versionedKey, $ttlSeconds, $callback);
            }

            return $value;
        }
    }

    private function containsIncompleteClass(mixed $value): bool
    {
        if ($value instanceof \__PHP_Incomplete_Class) {
            return true;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->containsIncompleteClass($item)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function invalidate(string $namespace): void
    {
        $versionKey = $this->namespaceVersionKey($namespace);

        foreach ([$this->primaryStore(), $this->fallbackStore()] as $store) {
            try {
                $current = (int) $store->get($versionKey, 1);
                $store->forever($versionKey, $current + 1);
            } catch (Throwable) {
                // Ignore transient store unavailability during invalidation
            }
        }
    }

    public function invalidateMany(array $namespaces): void
    {
        foreach (array_unique($namespaces) as $namespace) {
            $this->invalidate($namespace);
        }
    }

    public function withLock(string $key, int $seconds, Closure $callback): mixed
    {
        $lockKey = 'sd:lock:'.$key;

        try {
            $store = $this->primaryStore();
            if (method_exists($store, 'lock')) {
                return $store->lock($lockKey, $seconds)->block(3, $callback);
            }
        } catch (Throwable $e) {
            Log::warning('Cache lock fallback triggered.', [
                'lock_key' => $lockKey,
                'error' => $e->getMessage(),
            ]);
        }

        return $callback();
    }

    private function versionedKey(string $namespace, string $key): string
    {
        $version = $this->currentVersion($namespace);

        return sprintf('sd:%s:v%d:%s', $namespace, $version, $key);
    }

    private function currentVersion(string $namespace): int
    {
        $versionKey = $this->namespaceVersionKey($namespace);

        try {
            return (int) $this->primaryStore()->rememberForever($versionKey, fn () => 1);
        } catch (Throwable) {
            return (int) $this->fallbackStore()->rememberForever($versionKey, fn () => 1);
        }
    }

    private function namespaceVersionKey(string $namespace): string
    {
        return 'sd:ns_ver:'.$namespace;
    }

    private function primaryStore(): Repository
    {
        return Cache::store();
    }

    private function fallbackStore(): Repository
    {
        return app()->environment('testing') ? Cache::store('array') : Cache::store('file');
    }
}
