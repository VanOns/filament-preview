<?php

namespace VanOns\FilamentPreview\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void activate(array<string, array{path: string, type: string, attachment?: int|string}> $fields)
 * @method static bool isActive()
 * @method static array<string, array{path: string, type: string, attachment?: int|string}> fields()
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
