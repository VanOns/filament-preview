<?php

namespace VanOns\FilamentPreview\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Holds unsaved form state between the editor and the preview. Entries are
 * scoped to the user who created them, so a token alone grants no access.
 */
class PreviewStore
{
    /**
     * @param  array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model>,
     *     resource?: class-string<\Filament\Resources\Resource>,
     *     key: int|string|null,
     *     state: array<string, mixed>,
     *     fields: array<string, array{path: string, type: string, attachment?: int|string|null}>,
     *     panel?: string|null,
     *     tenant?: array{class-string<\Illuminate\Database\Eloquent\Model>, int|string}|null,
     * }  $preview
     */
    public static function put(string $token, array $preview): void
    {
        static::cache()->put(static::cacheKey($token), $preview, (int) config('filament-preview.cache.ttl'));
    }

    /**
     * @param  array<string, array{url: string, previewable: bool}>  $entries
     */
    public static function putEntries(string $token, array $entries): void
    {
        static::cache()->put(static::cacheKey($token) . '.entries', $entries, (int) config('filament-preview.cache.ttl'));
    }

    /**
     * The records shown in the last render of a preview, see
     * {@see \VanOns\FilamentPreview\FilamentPreview::entries()}.
     *
     * @return array<string, array{url: string, previewable: bool}>
     */
    public static function entries(string $token): array
    {
        return static::cache()->get(static::cacheKey($token) . '.entries', []);
    }

    /**
     * @return array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model&\VanOns\FilamentPreview\Contracts\Previewable>,
     *     resource?: class-string<\Filament\Resources\Resource>,
     *     key: int|string|null,
     *     state: array<string, mixed>,
     *     fields: array<string, array{path: string, type: string, attachment?: int|string|null}>,
     *     panel?: string|null,
     *     tenant?: array{class-string<\Illuminate\Database\Eloquent\Model>, int|string}|null,
     * }|null
     */
    public static function get(string $token): ?array
    {
        return static::cache()->get(static::cacheKey($token));
    }

    protected static function cache(): Repository
    {
        return Cache::store(config('filament-preview.cache.store'));
    }

    protected static function cacheKey(string $token): string
    {
        $userId = Auth::guard(config('filament-preview.guard'))->id();

        return "filament-preview.{$userId}.{$token}";
    }
}
