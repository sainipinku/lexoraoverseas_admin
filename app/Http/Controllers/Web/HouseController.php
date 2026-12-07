<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\House;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\StockLedgerService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HouseController extends Controller
{
    public function index(Request $request, StockLedgerService $ledger): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $weightsByHouse = $ledger->houseRawStockSummary()->keyBy('id');

        $houses = House::query()
            ->withCount(['users as tls_count' => fn ($q) => $q->whereIn('role', ['bottom_tl', 'top_tl', 'mid_tl'])])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'code', $search);
            }))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id')
            ->get()
            ->map(fn (House $h) => [
                'id' => $h->id,
                'name' => $h->name,
                'code' => $h->code,
                'area' => $h->area,
                'tls_count' => $h->tls_count,
                'raw_stock' => round((float) ($weightsByHouse->get($h->id)['total_weight'] ?? 0), 1),
                'is_active' => $h->is_active,
            ]);

        return Inertia::render('Admin/Houses', [
            'houses' => $houses,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:24', 'unique:houses,code'],
            'area' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $house = House::query()->create([
            'name' => $validated['name'],
            'code' => strtoupper(trim($validated['code'])),
            'area' => $validated['area'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $cache->invalidateMany(['rbac', 'stock', 'dashboard']);
        $audit->log($request->user(), 'created_house', 'house', $house->id, $house->code, "{$request->user()->name} created house {$house->name}");

        return back()->with('success', "House {$house->name} created.");
    }

    public function update(Request $request, House $house, StockLedgerService $ledger, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:24', Rule::unique('houses', 'code')->ignore($house->id)],
            'area' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $wantsInactive = isset($validated['is_active']) && ! (bool) $validated['is_active'];
        $holdingWeight = $ledger->houseTotalWeight($house->id);

        if ($wantsInactive && $holdingWeight > 0.001) {
            return back()->withErrors([
                'is_active' => sprintf('%s still holds %s kg. Move the stock before making it inactive.', $house->name, number_format($holdingWeight, 1)),
            ]);
        }

        $house->update([
            'name' => $validated['name'],
            'code' => strtoupper(trim($validated['code'])),
            'area' => $validated['area'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $cache->invalidateMany(['rbac', 'stock', 'dashboard']);
        $audit->log($request->user(), 'updated_house', 'house', $house->id, $house->code, "{$request->user()->name} updated house {$house->name}");

        return back()->with('success', "House {$house->name} updated.");
    }
}
