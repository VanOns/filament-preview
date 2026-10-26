<?php

namespace VanOns\FilamentPreview\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void activate(array<string, array{path: string, type: string, attachment?: int|string|null}> $fields, ?\Illuminate\Database\Eloquent\Model $record = null, ?string $panel = null, ?\Illuminate\Database\Eloquent\Model $tenant = null)
 * @method static bool isActive()
 * @method static array<string, array{path: string, type: string, attachment?: int|string|null}> fields()
 * @method static array<string, array{url: string, previewable: bool}> entries()
 * @method static void markEntry(\Illuminate\Database\Eloquent\Model $model)
 *
 * @see \VanOns\FilamentPreview\FilamentPreview
 */
class FilamentPreview extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \VanOns\FilamentPreview\FilamentPreview::class;
    }
}
