<?php

namespace App\Support;

use Illuminate\Support\Arr;

class AppMessage
{
    /**
     * Determine whether a message key is defined in config/messages.php.
     */
    public static function has(string $key): bool
    {
        if (! str_contains($key, '.') || str_ends_with($key, '.')) {
            return false;
        }

        $value = Arr::get(config('messages', []), $key);

        return is_string($value) && $value !== '';
    }

    /**
     * Resolve a message template from the master messages catalog and interpolate placeholders.
     *
     * @param  array<string, scalar|\Stringable|null>  $replace
     */
    public static function get(string $key, array $replace = [], ?string $fallback = null): string
    {
        $template = self::has($key)
            ? Arr::get(config('messages', []), $key)
            : ($fallback ?? $key);

        if ($replace === []) {
            return (string) $template;
        }

        $pairs = [];
        foreach ($replace as $name => $value) {
            $pairs[':'.$name] = (string) $value;
        }

        // Longest placeholder first prevents partial token substitution (e.g. :name vs :names).
        uksort($pairs, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return strtr((string) $template, $pairs);
    }
}
