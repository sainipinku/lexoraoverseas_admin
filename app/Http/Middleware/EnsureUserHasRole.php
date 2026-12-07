<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || $user->trashed() || ! $user->is_active) {
            abort(403);
        }

        if (! in_array($user->role->value, $roles, true)) {
            abort(403, 'You do not have the required role for this action.');
        }

        return $next($request);
    }
}
