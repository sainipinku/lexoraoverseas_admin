<?php

namespace App\Http\Middleware;

use App\Exceptions\WebPagePermissionDeniedException;
use App\Services\Auth\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseId = $selectedHouseId ? (int) $selectedHouseId : null;

        if (! $user || ! $this->permissions->hasAnyEffectivePermission($user, $permissions, $houseId)) {
            if ($request->isMethod('GET') && ! $request->expectsJson() && $user && ! $user->trashed() && $user->is_active && $user->isWebUser()) {
                throw new WebPagePermissionDeniedException('Permission denied.');
            }

            abort(403, 'Permission denied.');
        }

        return $next($request);
    }
}
