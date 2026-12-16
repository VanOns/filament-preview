<?php

use Filament\Schemas\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Resources\PostResource\Pages\EditPost;
use VanOns\FilamentPreview\Support\PreviewState;

beforeEach(function () {
    $this->signIn();
});

/**
 * The time fifty runs of leaving out what the editor can't change take, for a post with a number of
 * blocks, in seconds: the fastest of a few tries, so a slow moment on a busy machine doesn't count.
 * Filament's own state snapshot is taken once, outside the timing.
 */
function filterSeconds(int $blocks): float
{
    $post = Post::query()->create([
        'title' => 'Long page',
        'blocks' => array_fill(0, $blocks, ['type' => 'heading', 'data' => ['text' => 'Text', 'secret' => 'Secret']]),
    ]);
    $form = Livewire::test(EditPost::class, ['record' => $post->getKey()])->instance()->getSchema('form');

    $state = new class ($form) extends PreviewState {
        /**
         * @param  array<string, mixed>  $state
         * @return array<array-key, mixed>
         */
        public function filter(Schema $schema, array $state): array
        {
            return $this->onlyEditableFields($schema, $state);
        }
    };
    $snapshot = $form->getStateSnapshot();

    return min(array_map(function () use ($state, $form, $snapshot): float {
        $start = hrtime(true);

        for ($run = 0; $run < 50; $run++) {
            $state->filter($form, $snapshot);
        }

        return (hrtime(true) - $start) / 1e9;
    }, range(1, 3)));
}

it('leaves out what the editor cannot change in time that grows with the length of the page, not its square', function () {
    // Four times the blocks take about four times as long, and sixteen times when every key is compared with every path.
    $once = filterSeconds(100);
    $fourTimes = filterSeconds(400);

    expect($fourTimes)->toBeLessThan($once * 8);
});
