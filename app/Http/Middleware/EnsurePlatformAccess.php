<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAccess
{
    public function handle(Request $request, Closure $next, string $platform): Response
    {
        $user = $request->user();
        if (! $user || $user->trashed() || ! $user->is_active) {
            abort(403, 'Inactive or unauthenticated account.');
        }

        if ($platform === 'web' && ! $user->isWebUser()) {
            abort(403, 'Team Leaders: please use the mobile app.');
        }

        if ($platform === 'mobile' && ! $user->role->isTeamLeader()) {
            abort(403, 'This API endpoint is restricted to mobile Team Leaders.');
        }

        return $next($request);
    }
}
