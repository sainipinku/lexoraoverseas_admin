<?php

namespace App\Http\Controllers\Web;

use App\Enums\PartyType;
use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Rules\PhoneNumber;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartyController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $tab = in_array($request->query('tab'), ['client', 'supplier'], true)
            ? (string) $request->query('tab')
            : 'client';
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $counts = [
            'client' => Party::query()->where('type', PartyType::Client->value)->count(),
            'supplier' => Party::query()->where('type', PartyType::Supplier->value)->count(),
        ];

        $parties = Party::query()
            ->where('type', $tab)
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'phone', $search);
            }))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Party $p) => [
                'id' => $p->id,
                'type' => $p->type?->value ?? $tab,
                'name' => $p->name,
                'contact_person' => $p->contact_person,
                'phone' => $p->phone,
                'city' => $p->city,
                'address' => $p->address,
                'is_active' => $p->is_active,
                'is_deleted' => $p->trashed(),
            ]);

        return Inertia::render('Masters/ClientsSuppliers', [
            'parties' => $parties,
            'counts' => $counts,
            'deletedCount' => Party::onlyTrashed()->where('type', $tab)->count(),
            'filters' => [
                'tab' => $tab,
                'search' => $search,
                'status' => $status,
            ],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageParties, $houseInt),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:client,supplier'],
            'name' => ['required', 'string', 'max:120'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'city' => ['nullable', 'string', 'max:96'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $party = Party::query()->create($validated);

        $audit->log(
            actor: $request->user(),
            action: 'created_party',
            recordType: $party->type->value,
            recordId: $party->id,
            recordLabel: $party->name,
            summary: sprintf('%s added %s %s', $request->user()->name, $party->type->value, $party->name),
            afterValues: ['name' => $party->name, 'city' => $party->city],
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('parties.created', ['name' => $party->name]);
    }

    public function update(Request $request, Party $party, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'city' => ['nullable', 'string', 'max:96'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $before = ['name' => $party->name, 'phone' => $party->phone, 'is_active' => $party->is_active];
        $party->update($validated);

        $audit->log(
            actor: $request->user(),
            action: 'updated_party',
            recordType: $party->type->value,
            recordId: $party->id,
            recordLabel: $party->name,
            summary: sprintf('%s updated %s %s', $request->user()->name, $party->type->value, $party->name),
            beforeValues: $before,
            afterValues: ['name' => $party->name, 'phone' => $party->phone, 'is_active' => $party->is_active],
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('parties.updated', ['name' => $party->name]);
    }

    public function toggleStatus(Request $request, Party $party, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $party->is_active;

        $before = ['is_active' => $party->is_active];
        $party->update(['is_active' => $nextActive]);

        $verb = $nextActive ? 'activated' : 'deactivated';
        $audit->log(
            actor: $request->user(),
            action: $nextActive ? 'activated_party' : 'deactivated_party',
            recordType: $party->type->value,
            recordId: $party->id,
            recordLabel: $party->name,
            summary: sprintf('%s %s %s %s', $request->user()->name, $verb, $party->type->value, $party->name),
            beforeValues: $before,
            afterValues: ['is_active' => $nextActive],
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('parties.toggled', ['name' => $party->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, Party $party, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $party->delete();

        $audit->log(
            actor: $request->user(),
            action: 'deleted_party',
            recordType: $party->type->value,
            recordId: $party->id,
            recordLabel: $party->name,
            summary: sprintf('%s soft-deleted %s %s', $request->user()->name, $party->type->value, $party->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('parties.soft_deleted', ['name' => $party->name]);
    }

    public function restore(Request $request, Party $party, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $party->trashed()) {
            return $this->backWithSuccess('parties.already_active', ['name' => $party->name]);
        }

        $party->restore();

        $audit->log(
            actor: $request->user(),
            action: 'restored_party',
            recordType: $party->type->value,
            recordId: $party->id,
            recordLabel: $party->name,
            summary: sprintf('%s restored %s %s', $request->user()->name, $party->type->value, $party->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('parties.restored', ['name' => $party->name]);
    }
}
