<?php

use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Models\User;
use VanOns\FilamentPreview\Support\PreviewStore;

it('stores and returns a preview for the user who created it', function () {
    $this->signIn();

    PreviewStore::put('token', Post::class, 1, ['title' => 'Draft'], []);

    expect(PreviewStore::get('token'))->toBe([
        'model' => Post::class,
        'key' => 1,
        'state' => ['title' => 'Draft'],
        'fields' => [],
    ]);
});

it('does not return a preview to another user', function () {
    $this->signIn();

    PreviewStore::put('token', Post::class, 1, ['title' => 'Draft'], []);

    $this->actingAs(User::query()->create([
        'name' => 'Someone else',
        'email' => 'else@example.com',
        'password' => 'secret',
    ]));

    expect(PreviewStore::get('token'))->toBeNull();
});
