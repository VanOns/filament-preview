<?php

it('has sensible defaults', function () {
    expect(config('filament-preview.route.prefix'))->toBe('filament-preview')
        ->and(config('filament-preview.route.name'))->toBe('filament-preview.show')
        ->and(config('filament-preview.route.middleware'))->toBe(['web'])
        ->and(config('filament-preview.guard'))->toBeNull()
        ->and(config('filament-preview.cache.ttl'))->toBe(43200)
        ->and(config('filament-preview.robots'))->toBe('noindex, nofollow')
        ->and(config('filament-preview.inline_editing.enabled'))->toBeTrue();
});

it('registers a prefixed preview route', function () {
    expect(route('filament-preview.show', ['token' => 'abc'], false))->toBe('/filament-preview/abc');
});

it('loads its translations', function () {
    expect(__('filament-preview::preview.actions.preview'))->toBe('Preview');
});
