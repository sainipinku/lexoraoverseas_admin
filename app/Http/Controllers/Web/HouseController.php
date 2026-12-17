<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\House;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\StockLedgerService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HouseController extends Controller
{
    public function index(Request $request, StockLedgerService $ledger, PermissionService $permissions): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $weightsByHouse = $ledger->houseRawStockSummary()->keyBy('id');

        $houses = House::query()
            ->withCount(['users as tls_count' => fn ($q) => $q->whereIn('role', ['bottom_tl', 'top_tl', 'mid_tl'])])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'area', $search);
                SqlSearch::applyOrLike($sub, 'code', $search);
            }))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id')
            ->get()
            ->map(fn (House $h) => [
                'id' => $h->id,
                'name' => $h->name,
                'area' => $h->area,
                'tls_count' => $h->tls_count,
                'raw_stock' => round((float) ($weightsByHouse->get($h->id)['total_weight'] ?? 0), 1),
                'is_active' => $h->is_active,
                'is_deleted' => $h->trashed(),
            ]);

        return Inertia::render('Admin/Houses', [
            'houses' => $houses,
            'deletedCount' => House::onlyTrashed()->count(),
            'filters' => ['search' => $search, 'status' => $status],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageHouses, $houseInt),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:24', Rule::unique('houses', 'code')],
            'area' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = $rawCode !== '' ? strtoupper($rawCode) : $this->generateUniqueCode($validated['name']);

        $house = House::query()->create([
            'name' => trim($validated['name']),
            'code' => $code,
            'area' => $validated['area'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $cache->invalidateMany(['rbac', 'stock', 'dashboard']);
        $audit->log($request->user(), 'created_house', 'house', $house->id, $house->code, "{$request->user()->name} created house {$house->name}");

        return $this->backWithSuccess('houses.created', ['name' => $house->name]);
    }

    public function update(Request $request, House $house, StockLedgerService $ledger, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:24', Rule::unique('houses', 'code')->ignore($house->id)],
            'area' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : $house->is_active;

        if (! $nextActive && ($guard = $this->houseMutationGuard($house, $ledger, 'making it inactive'))) {
            return $this->backWithError($guard['key'], $guard['replace'], 'is_active');
        }

        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = $rawCode !== '' ? strtoupper($rawCode) : $house->code;

        $house->update([
            'name' => trim($validated['name']),
            'code' => $code,
            'area' => $validated['area'] ?? null,
            'is_active' => $nextActive,
        ]);

        $cache->invalidateMany(['rbac', 'stock', 'dashboard']);
        $audit->log($request->user(), 'updated_house', 'house', $house->id, $house->code, "{$request->user()->name} updated house {$house->name}");

        return $this->backWithSuccess('houses.updated', ['name' => $house->name]);
    }

    public function toggleStatus(Request $request, House $house, StockLedgerService $ledger, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $house->is_active;

        if (! $nextActive && ($guard = $this->houseMutationGuard($house, $ledger, 'making it inactive'))) {
            return $this->backWithError($guard['key'], $guard['replace'], 'is_active');
        }

        $before = ['is_active' => $house->is_active];

        DB::transaction(function () use ($house, $nextActive, $before, $request, $audit, $cache): void {
            $house->update(['is_active' => $nextActive]);
            $cache->invalidateMany(['rbac', 'stock', 'dashboard']);

            $audit->log(
                actor: $request->user(),
                action: $nextActive ? 'activated_house' : 'deactivated_house',
                recordType: 'house',
                recordId: $house->id,
                recordLabel: $house->code,
                summary: sprintf('%s %s house %s', $request->user()->name, $nextActive ? 'activated' : 'deactivated', $house->name),
                beforeValues: $before,
                afterValues: ['is_active' => $nextActive],
            );
        });

        $verb = $nextActive ? 'activated' : 'deactivated';

        return $this->backWithSuccess('houses.toggled', ['name' => $house->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, House $house, StockLedgerService $ledger, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if ($guard = $this->houseMutationGuard($house, $ledger, 'deleting')) {
            return $this->backWithError($guard['key'], $guard['replace'], 'house');
        }

        DB::transaction(function () use ($house, $request, $audit, $cache): void {
            $before = ['is_active' => $house->is_active, 'deleted_at' => null];
            $house->delete();
            $cache->invalidateMany(['rbac', 'stock', 'dashboard']);

            $audit->log(
                actor: $request->user(),
                action: 'deleted_house',
                recordType: 'house',
                recordId: $house->id,
                recordLabel: $house->code,
                summary: sprintf('%s soft-deleted house %s', $request->user()->name, $house->name),
                beforeValues: $before,
                afterValues: ['deleted_at' => $house->deleted_at?->toIso8601String()],
            );
        });

        return $this->backWithSuccess('houses.soft_deleted', ['name' => $house->name]);
    }

    public function restore(Request $request, House $house, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $house->trashed()) {
            return $this->routeWithSuccess('people.houses.index', [], 'houses.already_active', ['name' => $house->name]);
        }

        DB::transaction(function () use ($house, $request, $audit, $cache): void {
            $deletedAt = $house->deleted_at?->toIso8601String();
            $house->restore();
            $cache->invalidateMany(['rbac', 'stock', 'dashboard']);

            $audit->log(
                actor: $request->user(),
                action: 'restored_house',
                recordType: 'house',
                recordId: $house->id,
                recordLabel: $house->code,
                summary: sprintf('%s restored house %s', $request->user()->name, $house->name),
                beforeValues: ['deleted_at' => $deletedAt],
                afterValues: ['deleted_at' => null, 'is_active' => $house->is_active],
            );
        });

        return $this->routeWithSuccess('people.houses.index', [], 'houses.restored', ['name' => $house->name]);
    }

    /**
     * @return ?array{key: string, replace: array<string, mixed>}
     */
    private function houseMutationGuard(House $house, StockLedgerService $ledger, string $actionLabel): ?array
    {
        $holdingWeight = $ledger->houseTotalWeight($house->id);
        if ($holdingWeight > 0.001) {
            return [
                'key' => 'houses.guard_has_stock',
                'replace' => [
                    'name' => $house->name,
                    'weight' => number_format($holdingWeight, 1),
                    'action' => $actionLabel,
                ],
            ];
        }

        $activeTlCount = $house->users()
            ->whereIn('role', ['bottom_tl', 'top_tl', 'mid_tl'])
            ->where('is_active', true)
            ->count();

        if ($activeTlCount > 0) {
            return [
                'key' => 'houses.guard_has_active_tls',
                'replace' => [
                    'name' => $house->name,
                    'count' => $activeTlCount,
                    'action' => $actionLabel,
                ],
            ];
        }

        return null;
    }

    private function generateUniqueCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';
        foreach ($words as $word) {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $word);
            if ($clean !== '') {
                $initials .= strtoupper($clean[0]);
            }
        }

        $base = $initials !== '' ? substr($initials, 0, 12) : 'H';
        $candidate = $base;
        $suffix = 1;

        while (House::withTrashed()->where('code', $candidate)->exists()) {
            $suffix++;
            $candidate = substr($base, 0, 24 - strlen((string) $suffix)).$suffix;
        }

        return $candidate;
    }
}
