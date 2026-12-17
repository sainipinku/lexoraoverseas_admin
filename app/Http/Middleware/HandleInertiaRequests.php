<?php

namespace App\Http\Middleware;

use App\Enums\SlipStatus;
use App\Enums\TransferStatus;
use App\Models\House;
use App\Models\Slip;
use App\Models\Transfer;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\AppNotifier;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockDeskCacheService $cache,
        private readonly AppNotifier $notifier,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $selectedHouseId = $request->session()->get('selected_house_id');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'login_id' => $user->login_id,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'is_super_admin' => $user->isSuperAdmin(),
                    'permissions' => $this->permissions->effectivePermissionsMapForUser($user, $selectedHouseId ? (int) $selectedHouseId : null),
                ] : null,
            ],
            'selectedHouseId' => $selectedHouseId ? (int) $selectedHouseId : null,
            'houses' => fn () => $user
                ? $this->cache->remember('rbac', 'houses:active', 300, fn () => House::query()
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get(['id', 'name', 'code'])
                    ->toArray())
                : [],
            'navCounts' => fn () => $user
                ? $this->cache->remember('inbox', 'nav_counts', 45, fn () => [
                    'pending_slips' => Slip::query()->whereIn('status', [SlipStatus::Pending->value, SlipStatus::OnHold->value])->count(),
                    'in_transit' => Transfer::query()->where('status', TransferStatus::InTransit->value)->count(),
                ])
                : ['pending_slips' => 0, 'in_transit' => 0],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'notifications' => fn () => $this->notifier->extractForInertia($request),
        ];
    }
}
