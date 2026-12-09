<?php

namespace App\Http\Controllers\Web;

use App\Enums\PartyType;
use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Rules\PhoneNumber;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartyController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['client', 'supplier'], true)
            ? (string) $request->query('tab')
            : 'client';
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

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
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Masters/ClientsSuppliers', [
            'parties' => $parties,
            'counts' => $counts,
            'filters' => [
                'tab' => $tab,
                'search' => $search,
                'status' => $status,
            ],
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
}
