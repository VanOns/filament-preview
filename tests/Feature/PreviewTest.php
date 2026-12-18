<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Resources\PostResource;
use Tests\Fixtures\Resources\PostResource\Pages\CreatePost;
use Tests\Fixtures\Resources\PostResource\Pages\EditPost;
use VanOns\FilamentPreview\Support\PreviewMarker;
use VanOns\FilamentPreview\Support\PreviewPage;

beforeEach(function () {
    $this->signIn();

    $this->post = Post::query()->create(['title' => 'Saved title', 'slug' => 'saved-title', 'intro' => 'Saved intro']);
    $this->post->sections()->create(['heading' => 'First section', 'sort' => 0]);
});

const PREVIEW_TOKEN = 'abcdef0123456789abcdef0123456789';

function previewUrl(Testable $component): string
{
    return $component->call(PreviewPage::STORE_METHOD, PREVIEW_TOKEN)->effects['returns'][0];
}

it('renders unsaved changes without saving them', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->set('data.title', 'Unsaved title');

    $this->get(previewUrl($component))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJson([
            'exists' => true,
            'preview' => true,
            'sections' => ['First section' . PreviewMarker::encode(PreviewMarker::id(
                'data.sections.record-' . $this->post->sections->first()->getKey() . '.heading',
            ))],
        ]);

    expect($this->post->fresh()->title)->toBe('Saved title');
});

it('marks inline-editable values and lists their fields', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $response = $this->get(previewUrl($component))->json();

    $titleId = PreviewMarker::id('data.title');

    expect($response['title'])->toBe('Saved title' . PreviewMarker::encode($titleId))
        ->and($response['fields'][$titleId])->toBe(['path' => 'data.title', 'type' => 'text'])
        ->and($response['fields'][PreviewMarker::id('data.intro')]['type'])->toBe('multiline')
        ->and(collect($response['fields'])->pluck('path'))->not->toContain('data.slug');
});

it('keeps markers out of the form state', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $component->call(PreviewPage::STORE_METHOD, PREVIEW_TOKEN);

    expect(json_encode($component->get('data')))->not->toContain('⁢');
});

it('does not mark values when inline editing is disabled', function () {
    config()->set('filament-preview.inline_editing.enabled', false);

    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $response = $this->get(previewUrl($component))->json();

    expect($response['title'])->toBe('Saved title')
        ->and($response['fields'])->toBe([]);
});

it('previews items added to a relationship repeater', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->set('data.sections.new-item', ['heading' => 'Unsaved section']);

    config()->set('filament-preview.inline_editing.enabled', false);

    $this->get(previewUrl($component))
        ->assertJson(['sections' => ['First section', 'Unsaved section']]);

    expect($this->post->sections()->count())->toBe(1);
});

it('previews a record that has not been created yet', function () {
    config()->set('filament-preview.inline_editing.enabled', false);

    $component = Livewire::test(CreatePost::class)->set('data.title', 'Brand new');

    $this->get(previewUrl($component))
        ->assertOk()
        ->assertJson(['exists' => false, 'title' => 'Brand new']);
});

it('hides previews from guests', function () {
    $url = previewUrl(Livewire::test(EditPost::class, ['record' => $this->post->getKey()]));

    auth()->logout();

    $this->get($url)->assertNotFound();
});

it('returns not found for an unknown token', function () {
    $this->get(route('filament-preview.show', ['token' => 'unknown']))->assertNotFound();
});

it('hides the preview once the user may no longer edit the record, even with a cached token', function () {
    $url = previewUrl(Livewire::test(EditPost::class, ['record' => $this->post->getKey()]));

    Gate::policy(Post::class, (new class () {
        public function update(): bool
        {
            return false;
        }
    })::class);

    $this->get($url)->assertNotFound();
});

it('hides the preview of a new record once the user may no longer create it, even with a cached token', function () {
    $url = previewUrl(Livewire::test(CreatePost::class));

    Gate::policy(Post::class, (new class () {
        public function create(): bool
        {
            return false;
        }
    })::class);

    $this->get($url)->assertNotFound();
});

it('hides the preview once the user may no longer list the records of the resource, even with a cached token', function () {
    $url = previewUrl(Livewire::test(EditPost::class, ['record' => $this->post->getKey()]));

    Gate::policy(Post::class, (new class () {
        public function viewAny(): bool
        {
            return false;
        }

        public function update(): bool
        {
            return true;
        }
    })::class);

    $this->get($url)->assertNotFound();
});

it('keys the preview panel, so Livewire keeps it when the markup around it changes', function () {
    Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->assertSeeHtml('wire:key="filament-preview-panel"');
});

it('adds the preview panel and button to previewable pages', function () {
    Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->assertSee('toggle-filament-preview', escape: false)
        ->assertSee('filament-preview-panel', escape: false)
        ->assertSee('filamentPreviewPanel(', escape: false)
        ->assertSee(PreviewPage::STORE_METHOD, escape: false)
        ->assertSee(PreviewPage::ENTRY_METHOD, escape: false)
        ->assertSee(__('filament-preview::preview.actions.preview'));
});

it('marks other records shown in the preview so they open in their own editor', function () {
    $other = Post::query()->create(['title' => 'Other post']);
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $response = $this->get(previewUrl($component))->json();

    $id = PreviewMarker::id('entry:' . $other->getMorphClass() . ':' . $other->getKey());
    $entry = ['url' => PostResource::getUrl('edit', ['record' => $other]), 'previewable' => true];

    expect($response['others'])->toBe(['Other post' . PreviewMarker::encodeEntry($id)])
        ->and($response['entries'])->toBe([$id => $entry])
        ->and($component->call(PreviewPage::ENTRY_METHOD, PREVIEW_TOKEN, $id)->effects['returns'][0])->toBe($entry)
        ->and($component->call(PreviewPage::ENTRY_METHOD, PREVIEW_TOKEN, 'unknown')->effects['returns'][0])->toBeNull()
        ->and(DB::table('posts')->where('id', $other->getKey())->value('title'))->toBe('Other post');
});

it('does not mark records loaded without their key', function () {
    Post::query()->create(['title' => 'Other post']);

    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);
    $this->get(previewUrl($component));

    // The preview has rendered, so its records are marked from here on.
    expect(Post::query()->whereKeyNot($this->post->getKey())->get(['title'])->pluck('title')->all())->toBe(['Other post']);
});

it('does not mark the previewed record as another record', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    expect($this->get(previewUrl($component))->json('reloaded'))->toBe('Saved title');
});

it('does not mark other records when entries are disabled', function () {
    config()->set('filament-preview.entries.enabled', false);
    Post::query()->create(['title' => 'Other post']);

    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $response = $this->get(previewUrl($component))->json();

    expect($response['others'])->toBe(['Other post'])
        ->and($response['entries'])->toBe([]);
});

it('limits panel pages shown in the overlay of a preview to their own record', function () {
    $this->get(PostResource::getUrl('index'))
        ->assertOk()
        ->assertSee("classList.add('filament-preview-embedded')", escape: false)
        ->assertSee('window.history.back = close', escape: false)
        ->assertSee("event.key === 'Escape'", escape: false);
});

it('closes the overlay with cancel when shown in another preview', function () {
    Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->assertSeeHtml('x-ref="entryFrame"')
        ->assertSeeHtml('handleEntryFrameLoad()');

    // The panel handles these messages in its Alpine component, loaded as a separate asset.
    $panel = file_get_contents(__DIR__ . '/../../resources/js/panel.js');

    expect($panel)
        ->toContain('filament-preview:close-entry')
        ->toContain('filament-preview:open-entry')
        ->toContain('filament-preview:save');
});

it('lists no images for a form without image fields', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()]);

    $types = collect($this->get(previewUrl($component))->json('fields'))->pluck('type')->unique()->all();

    expect($types)->not->toContain('image');
});

it('keeps marker ids that have digits only', function () {
    $component = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->set('data.subtitle31', 'A subtitle');

    $fields = $this->get(previewUrl($component))->json('fields');

    expect(PreviewMarker::id('data.subtitle31'))->toBe('87400884')
        ->and($fields)->toHaveKey('87400884')
        ->and($fields['87400884']['path'])->toBe('data.subtitle31');
});
