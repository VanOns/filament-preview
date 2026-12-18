<?php

namespace VanOns\FilamentPreview\Support;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Holds unsaved form state between the editor and the preview. Entries are
 * scoped to the guard and user who created them, so a token alone grants no
 * access.
 */
class PreviewStore
{
    /**
     * @param  array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model>,
     *     resource: class-string<\Filament\Resources\Resource>,
     *     key: int|string|null,
     *     state: array<string, mixed>,
     *     fields: array<string, array{path: string, type: string, attachment?: int|string|null}>,
     *     panel?: string|null,
     *     tenant?: array{class-string<\Illuminate\Database\Eloquent\Model>, int|string}|null,
     * }  $preview
     */
    public static function put(string $token, array $preview): void
    {
        static::cache()->put(static::ownKey($token), [...$preview, 'guard' => static::guard()], (int) config('filament-preview.cache.ttl'));
    }

    /**
     * @param  array<string, array{url: string, previewable: bool}>  $entries
     */
    public static function putEntries(string $token, array $entries): void
    {
        static::cache()->put(static::ownKey($token) . '.entries', $entries, (int) config('filament-preview.cache.ttl'));
    }

    /**
     * The records shown in the last render of a preview, see
     * {@see \VanOns\FilamentPreview\FilamentPreview::entries()}.
     *
     * @return array<string, array{url: string, previewable: bool}>
     */
    public static function entries(string $token): array
    {
        return static::cache()->get(static::ownKey($token) . '.entries', []);
    }

    /**
     * @return array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model&\VanOns\FilamentPreview\Contracts\Previewable>,
     *     resource: class-string<\Filament\Resources\Resource>,
     *     key: int|string|null,
     *     state: array<string, mixed>,
     *     fields: array<string, array{path: string, type: string, attachment?: int|string|null}>,
     *     panel?: string|null,
     *     tenant?: array{class-string<\Illuminate\Database\Eloquent\Model>, int|string}|null,
     *     guard: string,
     * }|null
     */
    public static function get(string $token): ?array
    {
        // The preview route belongs to no panel, so the guard the preview was stored with isn't known
        // yet: look it up for the user logged in with each guard a panel uses.
        foreach (static::guards() as $guard) {
            $key = static::cacheKey($token, $guard);

            if ($key !== null && ($preview = static::cache()->get($key))) {
                return $preview;
            }
        }

        return null;
    }

    protected static function cache(): Repository
    {
        return Cache::store(config('filament-preview.cache.store'));
    }

    /**
     * The configured guard, or else that of the current panel.
     */
    protected static function guard(): string
    {
        return config('filament-preview.guard') ?: Filament::getAuthGuard();
    }

    /**
     * The configured guard, or else the guards of all panels.
     *
     * @return array<int, string>
     */
    protected static function guards(): array
    {
        if ($guard = config('filament-preview.guard')) {
            return [$guard];
        }

        return array_values(array_unique(array_map(
            fn (Panel $panel): string => $panel->getAuthGuard(),
            Filament::getPanels(),
        )));
    }

    /**
     * The key of a preview of the user logged in with the guard of the current panel.
     */
    protected static function ownKey(string $token): string
    {
        return static::cacheKey($token, static::guard()) ?? abort(403);
    }

    /**
     * Null when nobody is logged in with the guard.
     */
    protected static function cacheKey(string $token, string $guard): ?string
    {
        $userId = Auth::guard($guard)->id();

        return $userId === null ? null : "filament-preview.{$guard}.{$userId}.{$token}";
    }
}
