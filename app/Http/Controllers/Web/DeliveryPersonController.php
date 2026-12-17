<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\DeliveryPerson;
use App\Models\House;
use App\Models\Transfer;
use App\Rules\PhoneNumber;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeliveryPersonController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $people = DeliveryPerson::query()
            ->with([
                'houses:id,name,code',
                'transfers' => fn ($q) => $q->with(['fromHouse:id,name', 'toHouse:id,name', 'client:id,name'])->latest('dispatched_at')->limit(5),
            ])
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
            ->through(fn (DeliveryPerson $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'phone' => $p->phone,
                'vehicle_number' => $p->vehicle_number,
                'is_active' => $p->is_active,
                'is_deleted' => $p->trashed(),
                'house_ids' => $p->houses->pluck('id')->values()->all(),
                'houses_label' => $p->houses->pluck('name')->join(', '),
                'recent_deliveries' => $p->transfers->map(fn (Transfer $t) => [
                    'id' => $t->id,
                    'date_label' => $t->dispatched_at?->format('d M'),
                    'memo_number' => $t->memo_number,
                    'route_label' => $t->client
                        ? "{$t->fromHouse?->name} to {$t->client->name}"
                        : "{$t->fromHouse?->name} to {$t->toHouse?->name}",
                    'weight' => round((float) $t->weight, 1),
                ])->values()->all(),
            ]);

        return Inertia::render('Masters/DeliveryPersons', [
            'deliveryPersons' => $people,
            'deletedCount' => DeliveryPerson::onlyTrashed()->count(),
            'houses' => House::query()->orderBy('id')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageDeliveryPersons, $houseInt),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'vehicle_number' => ['nullable', 'string', 'max:48'],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', 'exists:houses,id'],
            'is_active' => ['boolean'],
        ]);

        $person = DeliveryPerson::query()->create([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'vehicle_number' => $validated['vehicle_number'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        $person->houses()->sync($validated['house_ids'] ?? []);

        $audit->log(
            actor: $request->user(),
            action: 'created_delivery_person',
            recordType: 'delivery_person',
            recordId: $person->id,
            recordLabel: $person->name,
            summary: sprintf('%s added delivery person %s', $request->user()->name, $person->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('delivery_persons.created', ['name' => $person->name]);
    }

    public function update(Request $request, DeliveryPerson $deliveryPerson, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'vehicle_number' => ['nullable', 'string', 'max:48'],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', 'exists:houses,id'],
            'is_active' => ['boolean'],
        ]);

        $deliveryPerson->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'vehicle_number' => $validated['vehicle_number'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        $deliveryPerson->houses()->sync($validated['house_ids'] ?? []);

        $audit->log(
            actor: $request->user(),
            action: 'updated_delivery_person',
            recordType: 'delivery_person',
            recordId: $deliveryPerson->id,
            recordLabel: $deliveryPerson->name,
            summary: sprintf('%s updated delivery person %s', $request->user()->name, $deliveryPerson->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('delivery_persons.updated', ['name' => $deliveryPerson->name]);
    }

    public function toggleStatus(Request $request, DeliveryPerson $deliveryPerson, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $deliveryPerson->is_active;

        $before = ['is_active' => $deliveryPerson->is_active];
        $deliveryPerson->update(['is_active' => $nextActive]);

        $verb = $nextActive ? 'activated' : 'deactivated';
        $audit->log(
            actor: $request->user(),
            action: $nextActive ? 'activated_delivery_person' : 'deactivated_delivery_person',
            recordType: 'delivery_person',
            recordId: $deliveryPerson->id,
            recordLabel: $deliveryPerson->name,
            summary: sprintf('%s %s delivery person %s', $request->user()->name, $verb, $deliveryPerson->name),
            beforeValues: $before,
            afterValues: ['is_active' => $nextActive],
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('delivery_persons.toggled', ['name' => $deliveryPerson->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, DeliveryPerson $deliveryPerson, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $deliveryPerson->delete();

        $audit->log(
            actor: $request->user(),
            action: 'deleted_delivery_person',
            recordType: 'delivery_person',
            recordId: $deliveryPerson->id,
            recordLabel: $deliveryPerson->name,
            summary: sprintf('%s soft-deleted delivery person %s', $request->user()->name, $deliveryPerson->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('delivery_persons.soft_deleted', ['name' => $deliveryPerson->name]);
    }

    public function restore(Request $request, DeliveryPerson $deliveryPerson, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $deliveryPerson->trashed()) {
            return $this->backWithSuccess('delivery_persons.already_active', ['name' => $deliveryPerson->name]);
        }

        $deliveryPerson->restore();

        $audit->log(
            actor: $request->user(),
            action: 'restored_delivery_person',
            recordType: 'delivery_person',
            recordId: $deliveryPerson->id,
            recordLabel: $deliveryPerson->name,
            summary: sprintf('%s restored delivery person %s', $request->user()->name, $deliveryPerson->name),
        );

        $cache->invalidate('masters');

        return $this->backWithSuccess('delivery_persons.restored', ['name' => $deliveryPerson->name]);
    }
}
