<?php

use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Models\User;
use VanOns\FilamentPreview\Support\PreviewStore;

it('stores and returns a preview for the user who created it', function () {
    $this->signIn();

    $preview = ['model' => Post::class, 'key' => 1, 'state' => ['title' => 'Draft'], 'fields' => []];

    PreviewStore::put('token', $preview);

    expect(PreviewStore::get('token'))->toBe([...$preview, 'guard' => 'web']);
});

it('uses the guard of the panel when the guard is configured empty', function () {
    config()->set('filament-preview.guard', '');
    $this->signIn();

    $preview = ['model' => Post::class, 'key' => 1, 'state' => ['title' => 'Draft'], 'fields' => []];

    PreviewStore::put('token', $preview);

    expect(PreviewStore::get('token'))->toBe([...$preview, 'guard' => 'web']);
});

it('does not return a preview to another user', function () {
    $this->signIn();

    PreviewStore::put('token', ['model' => Post::class, 'key' => 1, 'state' => ['title' => 'Draft'], 'fields' => []]);

    $this->actingAs(User::query()->create([
        'name' => 'Someone else',
        'email' => 'else@example.com',
        'password' => 'secret',
    ]));

    expect(PreviewStore::get('token'))->toBeNull();
});
