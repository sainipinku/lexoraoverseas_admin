<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

class AppNotifier
{
    public const SESSION_KEY = '_notifications';

    private const ALLOWED_TYPES = ['success', 'error', 'warning', 'info'];

    /**
     * Push a resolved notification onto the session flash queue without duplicates.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    public function push(Request $request, string $type, string $messageOrKey, array $replace = []): string
    {
        $normalizedType = in_array($type, self::ALLOWED_TYPES, true) ? $type : 'info';
        $key = AppMessage::has($messageOrKey) ? $messageOrKey : null;
        $message = AppMessage::get($messageOrKey, $replace);

        $existing = $request->session()->get(self::SESSION_KEY, []);
        $items = is_array($existing) ? array_values($existing) : [];

        $alreadyQueued = collect($items)->contains(
            static fn (mixed $item): bool => is_array($item)
                && ($item['type'] ?? null) === $normalizedType
                && ($item['message'] ?? null) === $message
        );

        if (! $alreadyQueued) {
            $items[] = [
                'id' => (string) Str::uuid(),
                'type' => $normalizedType,
                'message' => $message,
                'key' => $key,
            ];
            $request->session()->flash(self::SESSION_KEY, $items);
        }

        return $message;
    }

    /**
     * Collect all session notifications, legacy flash messages, and error bag items once per request.
     *
     * @return array<int, array{id: string, type: string, message: string, key: ?string}>
     */
    public function extractForInertia(Request $request): array
    {
        $session = $request->session();
        $result = [];
        $seen = [];

        $append = static function (string $type, string $message, ?string $key = null, ?string $id = null) use (&$result, &$seen): void {
            $trimmed = trim($message);
            if ($trimmed === '') {
                return;
            }

            $signature = $type.'|'.$trimmed;
            if (isset($seen[$signature])) {
                return;
            }

            $seen[$signature] = true;
            $result[] = [
                'id' => $id ?: (string) Str::uuid(),
                'type' => $type,
                'message' => $trimmed,
                'key' => $key,
            ];
        };

        $queued = $session->get(self::SESSION_KEY, []);
        if (is_array($queued)) {
            foreach ($queued as $item) {
                if (! is_array($item) || empty($item['message'])) {
                    continue;
                }
                $type = in_array($item['type'] ?? '', self::ALLOWED_TYPES, true) ? $item['type'] : 'info';
                $append($type, (string) $item['message'], $item['key'] ?? null, $item['id'] ?? null);
            }
        }

        foreach (['success', 'error', 'warning', 'info'] as $flashType) {
            $flashMessage = $session->get($flashType);
            if (is_string($flashMessage) && $flashMessage !== '') {
                $append($flashType, $flashMessage);
            }
        }

        $errors = $session->get('errors');
        if ($errors instanceof ViewErrorBag) {
            foreach ($errors->all() as $errorMessage) {
                $append('error', (string) $errorMessage);
            }
        } elseif (is_array($errors)) {
            foreach ($errors as $errorMessage) {
                if (is_string($errorMessage)) {
                    $append('error', $errorMessage);
                }
            }
        }

        return $result;
    }
}
