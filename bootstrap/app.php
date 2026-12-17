<?php

use App\Exceptions\WebPagePermissionDeniedException;
use App\Http\Middleware\EnsurePlatformAccess;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Auth\PermissionService;
use App\Support\AppNotifier;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'permission' => EnsureUserHasPermission::class,
            'platform' => EnsurePlatformAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (WebPagePermissionDeniedException $e, Request $request) {
            $user = $request->user();
            if (! $user || ! $request->isMethod('GET') || $request->expectsJson() || $user->trashed() || ! $user->is_active || ! $user->isWebUser()) {
                abort(403, $e->getMessage() ?: 'Permission denied.');
            }

            $selectedHouseId = $request->session()->get('selected_house_id');
            $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;
            $targetRoute = app(PermissionService::class)->dashboardRouteForUser($user, $houseInt);

            if ($targetRoute === $request->route()?->getName() && empty($request->query())) {
                $targetRoute = 'no-access';
            }

            $message = app(AppNotifier::class)->push($request, 'error', 'auth.page_permission_denied');

            return redirect()->route($targetRoute)->with('error', $message);
        });
    })->create();
