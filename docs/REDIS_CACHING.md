# Redis Caching & High-Speed Optimization Architecture

## 1. Redis Topology (`predis/predis`)
- **Redis Connection `default` (DB `0`)**: Encrypted Laravel sessions (`SESSION_DRIVER=redis`), queues (`QUEUE_CONNECTION=redis`), and atomic distributed locks (`Cache::lock(...)`).
- **Redis Connection `cache` (DB `1`)**: Application read-through cache (`CACHE_STORE=redis`) with prefix `sd_stock_desk_cache_`.
- **Resilient Wrapper (`StockDeskCacheService`)**:
  - Uses versioned namespace tokens (`sd:ver:{namespace}`) instead of slow wildcard `KEYS` / `SCAN` deletes.
  - Invalidating a namespace executes a single `O(1)` atomic increment (`INCR`) of the namespace version, immediately rendering stale keys unreachable while letting Redis TTL expire old entries cleanly.
  - Handles transient Redis connection errors gracefully by falling back to Laravel's `file` cache store (`failover`) and logging a single warning so factory operations never stall.

## 2. Cached Namespaces & TTL Matrix
| Namespace | Cached Data | TTL | Invalidated By |
|---|---|---|---|
| `dashboard` | Home KPI cards, waiting-for-you top 3, house totals, recent activity | 60s | Slip create/decide, Mix batch, Transfer create/confirm, Ledger correction |
| `inbox` | Pending/On-hold/Approved/Rejected tab counts & default inbox queries | 45s | Slip create/decide |
| `stock` | Raw stock aggregates by house/product/variant/colour + ledger totals | 120s | Slip approval, Ledger correction, Mix batch, Transfer create/confirm |
| `masters` | Active Products/Variants/Colours dropdowns, Clients/Suppliers, Delivery Persons | 300s | Master create/edit/toggle, Excel import |
| `rbac` | Houses, Departments, Role/User/House permission matrices | 600s | User/Role/Permission/House/Department update |

## 3. MySQL & Inertia Speed Optimizations
1. **Zero N+1 Queries**: All controllers eager-load `house`, `product`, `variant`, `colour`, `creator`, `decider`, `receipt.supplier`, `deliveryPerson`.
2. **Covered Composite Indexes**: `slips(status, created_at)`, `stock_ledger_entries(house_id, product_id, product_variant_id, colour_id, id)`, `audit_logs(record_type, record_id, created_at)`.
3. **Partial / Scoped Inertia Props**: Shared layout props cache user permissions and house list per user/version so Inertia navigations stay sub-10ms on cached reads.
