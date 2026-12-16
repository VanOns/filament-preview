<?php

use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\Models\Post;
use VanOns\FilamentPreview\FilamentPreview;

it('checks once per record whether another record can be edited, however often it is loaded', function () {
    $this->signIn();
    $previewed = Post::query()->create(['title' => 'Previewed']);
    $other = Post::query()->create(['title' => 'Other']);

    $policy = new class () {
        public static int $checks = 0;

        public function update(): bool
        {
            static::$checks++;

            return true;
        }
    };
    Gate::policy(Post::class, $policy::class);

    $preview = app(FilamentPreview::class);
    $preview->activate([], $previewed, 'admin');

    $first = Post::query()->find($other->getKey());
    $second = Post::query()->find($other->getKey());

    expect($policy::$checks)->toBe(1)
        ->and($first->title)->toBe($second->title)
        ->and($first->title)->not->toBe('Other')
        ->and($preview->entries())->toHaveCount(1);
});
