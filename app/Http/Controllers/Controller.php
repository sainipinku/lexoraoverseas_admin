<?php

namespace App\Http\Controllers;

use App\Support\AppNotifier;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * Resolve and queue a notification into the centralized Inertia flash stack.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function notify(string $type, string $messageOrKey, array $replace = []): string
    {
        return app(AppNotifier::class)->push(request(), $type, $messageOrKey, $replace);
    }

    /**
     * Queue a success notification resolved from config/messages.php (or raw string).
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function notifySuccess(string $messageOrKey, array $replace = []): string
    {
        return $this->notify('success', $messageOrKey, $replace);
    }

    /**
     * Queue an error notification resolved from config/messages.php (or raw string).
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function notifyError(string $messageOrKey, array $replace = []): string
    {
        return $this->notify('error', $messageOrKey, $replace);
    }

    /**
     * Redirect back with a unified success notification and legacy flash key.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function backWithSuccess(string $messageOrKey, array $replace = []): RedirectResponse
    {
        $message = $this->notifySuccess($messageOrKey, $replace);

        return back()->with('success', $message);
    }

    /**
     * Redirect to a named route with a unified success notification and legacy flash key.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function routeWithSuccess(
        string $route,
        mixed $parameters,
        string $messageOrKey,
        array $replace = []
    ): RedirectResponse {
        $message = $this->notifySuccess($messageOrKey, $replace);

        return redirect()->route($route, $parameters)->with('success', $message);
    }

    /**
     * Redirect back with a unified error notification, optionally binding a field error bag key.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    protected function backWithError(
        string $messageOrKey,
        array $replace = [],
        ?string $errorField = null
    ): RedirectResponse {
        $message = $this->notifyError($messageOrKey, $replace);

        if ($errorField !== null && $errorField !== '') {
            return back()->withErrors([$errorField => $message]);
        }

        return back()->with('error', $message);
    }
}
