<?php

use Filament\Forms\Components\Field;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Resources\PostResource\Pages\CreatePost;
use Tests\Fixtures\Resources\PostResource\Pages\EditPost;
use VanOns\FilamentPreview\Support\PreviewPage;
use VanOns\FilamentPreview\Support\PreviewState;

const FILTER_TOKEN = 'fedcba9876543210fedcba9876543210';

beforeEach(function () {
    config()->set('filament-preview.inline_editing.enabled', false);

    $this->signIn();

    $this->post = Post::query()->create([
        'title' => 'Saved title',
        'meta' => ['seo_title' => 'Saved SEO', 'secret' => 'Saved secret'],
        'blocks' => [['type' => 'heading', 'data' => ['text' => 'Saved text', 'secret' => 'Saved secret']]],
        'faq' => [['question' => 'Saved question', 'secret' => 'Saved secret']],
    ]);
    $this->section = $this->post->sections()->create(['heading' => 'Section', 'locked' => 'Saved lock']);
    $this->archived = $this->post->archivedSections()->create(['heading' => 'Archived', 'archived' => true]);
});

function filteredPreview(Testable $component): array
{
    $url = $component->call(PreviewPage::STORE_METHOD, FILTER_TOKEN)->effects['returns'][0];

    return test()->get($url)->assertOk()->json();
}

function editPost(Post $post): Testable
{
    return Livewire::test(EditPost::class, ['record' => $post->getKey()]);
}

it('ignores disabled and unknown fields set from the browser in the items of a relationship repeater', function () {
    $component = editPost($this->post)
        ->set("data.sections.record-{$this->section->getKey()}.heading", 'Changed section')
        ->set("data.sections.record-{$this->section->getKey()}.locked", 'Changed lock')
        ->set("data.sections.record-{$this->section->getKey()}.archived", true);

    $preview = filteredPreview($component);

    expect($preview['sections'])->toBe(['Changed section'])
        ->and($preview['section_locks'])->toBe([null])
        ->and($preview['section_archived'])->toBe([null]);
});

it('keeps the saved items of a disabled relationship repeater', function () {
    $component = editPost($this->post)
        ->set("data.archivedSections.record-{$this->archived->getKey()}.heading", 'Changed archive');

    expect(filteredPreview($component)['archived_sections'])->toBe(['Archived']);
});

it('ignores disabled and hidden fields set from the browser in builder and repeater items', function () {
    $component = editPost($this->post);
    $blockKey = array_key_first($component->get('data.blocks'));
    $faqKey = array_key_first($component->get('data.faq'));

    $component
        ->set("data.blocks.{$blockKey}.data.text", 'Changed text')
        ->set("data.blocks.{$blockKey}.data.secret", 'Changed secret')
        ->set("data.faq.{$faqKey}.question", 'Changed question')
        ->set("data.faq.{$faqKey}.secret", 'Changed secret');

    $preview = filteredPreview($component);

    expect(array_values($preview['blocks']))->toBe([['type' => 'heading', 'data' => ['text' => 'Changed text']]])
        ->and(array_values($preview['faq']))->toBe([['question' => 'Changed question']]);
});

it('ignores unknown keys set from the browser in builder and repeater items', function () {
    $component = editPost($this->post);
    $blockKey = array_key_first($component->get('data.blocks'));
    $faqKey = array_key_first($component->get('data.faq'));

    $component
        ->set("data.blocks.{$blockKey}.data.unknown", 'Changed')
        ->set("data.blocks.{$blockKey}.unknown", 'Changed')
        ->set("data.faq.{$faqKey}.unknown", 'Changed')
        ->set('data.blocks.new-block', ['type' => 'divider', 'data' => []]);

    $preview = filteredPreview($component);

    expect(array_values($preview['blocks']))->toBe([
        ['type' => 'heading', 'data' => ['text' => 'Saved text']],
        ['type' => 'divider', 'data' => []],
    ])->and(array_values($preview['faq']))->toBe([['question' => 'Saved question']]);
});

it('ignores disabled and unknown fields set from the browser in a group with a state path', function () {
    $component = editPost($this->post)
        ->set('data.meta.seo_title', 'Changed SEO')
        ->set('data.meta.secret', 'Changed secret')
        ->set('data.meta.unknown', 'Changed');

    expect(filteredPreview($component)['meta'])->toBe(['seo_title' => 'Changed SEO']);
});

it('keeps the value of a field that shares its key with a hidden field', function () {
    $component = editPost($this->post)
        ->set('data.link.internal', true)
        ->set('data.link.url', 'post::1');

    expect(filteredPreview($component)['link'])->toEqual(['internal' => true, 'url' => 'post::1']);
});

it('ignores unknown columns set from the browser in a group with a relationship', function () {
    $this->post->seo()->create(['description' => 'Saved description']);

    $component = editPost($this->post)
        ->set('data.seo.description', 'Changed description')
        ->set('data.seo.noindex', true);

    expect(filteredPreview($component)['seo'])->toBe(['description' => 'Changed description', 'noindex' => null]);
});

it('keeps disabled fields that are still saved, such as a generated code', function () {
    expect(filteredPreview(Livewire::test(CreatePost::class))['code'])->toBe('generated-code');
});

it('ignores fields that are not saved, such as a toggle with dehydrated(false)', function () {
    expect(filteredPreview(editPost($this->post)->set('data.is_featured', true))['is_featured'])->toBeFalse();
});

it('ignores a rich editor that is not saved, although Filament saves its attachments through a relationship', function () {
    config()->set('filament-preview.inline_editing.enabled', true);

    $preview = filteredPreview(editPost($this->post)->set('data.summary', '<p>Changed summary</p>'));

    expect($preview['summary'])->toBeNull()
        ->and(array_column($preview['fields'], 'path'))->not->toContain('data.summary');
});

it('keeps fields that are saved through a relationship', function () {
    $fields = collect(editPost($this->post)->instance()->getSchema('form')->getFlatFields())
        ->only(['tags', 'labels', 'sections', 'gallery'])
        ->map(fn (Field $field): bool => PreviewState::isEditable($field))
        ->sortKeys()
        ->all();

    expect($fields)->toBe(['gallery' => true, 'labels' => true, 'sections' => true, 'tags' => true]);
});

it('keeps hidden fields that are still saved, such as a type set by the code', function () {
    expect(filteredPreview(Livewire::test(CreatePost::class))['type'])->toBe('article')
        ->and(filteredPreview(editPost($this->post)->set('data.type', 'news'))['type'])->toBe('news');
});

it('ignores fields in a hidden section', function () {
    expect(filteredPreview(editPost($this->post)->set('data.internal_note', 'Changed note'))['internal_note'])->toBeNull();
});

it('keeps a field that is shown depending on another field only while it is shown', function () {
    $shown = editPost($this->post)->set('data.title', 'With subtitle')->set('data.subtitle', 'A subtitle');
    expect(filteredPreview($shown)['subtitle'])->toBe('A subtitle');

    $hidden = editPost($this->post)->set('data.subtitle', 'A subtitle')->set('data.title', 'Without subtitle');
    expect(filteredPreview($hidden)['subtitle'])->toBeNull();
});
