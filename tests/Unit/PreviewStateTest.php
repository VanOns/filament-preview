<?php

use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use VanOns\FilamentPreview\Support\PreviewState;

function isTextField(Field $field): bool
{
    Schema::make()->components([$field])->getComponents();

    return PreviewState::isTextField($field);
}

it('treats text inputs, textareas and rich editors as text fields', function ($field) {
    expect(isTextField($field))->toBeTrue();
})->with([
    'text input' => fn () => TextInput::make('title'),
    'textarea' => fn () => Textarea::make('intro'),
    'rich editor' => fn () => RichEditor::make('body'),
]);

it('skips fields that are not shown as text', function ($field) {
    expect(isTextField($field))->toBeFalse();
})->with([
    'select' => fn () => Select::make('category'),
    'url input' => fn () => TextInput::make('website')->url(),
    'email input' => fn () => TextInput::make('contact')->email(),
    'numeric input' => fn () => TextInput::make('price')->numeric(),
    'disabled input' => fn () => TextInput::make('title')->disabled(),
]);

it('skips excluded field names, including wildcards', function (string $name) {
    expect(isTextField(TextInput::make($name)))->toBeFalse();
})->with([
    'slug',
    'data.slug',
    'external_url',
    'image_alt',
    'meta_title',
    'structured_data_json',
    'icon',
    'hero_icon',
]);

it('uses the configured exclusions', function () {
    config()->set('filament-preview.inline_editing.excluded_fields', ['subtitle']);

    expect(isTextField(TextInput::make('subtitle')))->toBeFalse()
        ->and(isTextField(TextInput::make('slug')))->toBeTrue();
});

it('only treats attachment library fields as image fields', function () {
    $field = TextInput::make('image');
    Schema::make()->components([$field]);

    expect(PreviewState::isImageField($field))->toBeFalse()
        ->and(PreviewState::ATTACHMENT_FIELD)->toBe('VanOns\FilamentAttachmentLibrary\Forms\Components\AttachmentField');
});

function linkFieldNames(array $fields, string $label): array
{
    Schema::make()->statePath('data')->components($fields)->getComponents();

    $labelField = collect($fields)->first(fn (Field $field): bool => $field->getName() === $label);

    return array_keys(PreviewState::linkFields($fields, $labelField));
}

it('groups a label with the link fields that share its name prefix', function () {
    $fields = [
        TextInput::make('title'),
        TextInput::make('primary_label'),
        TextInput::make('primary_url'),
        TextInput::make('secondary_label'),
        TextInput::make('secondary_url'),
    ];

    expect(linkFieldNames($fields, 'primary_label'))->toBe(['primary_label', 'primary_url']);
});

it('groups dotted button fields', function () {
    $fields = [
        TextInput::make('button.label'),
        Select::make('button.variant'),
        TextInput::make('button.external_url'),
        TextInput::make('title'),
    ];

    expect(linkFieldNames($fields, 'button.label'))->toBe(['button.label', 'button.variant', 'button.external_url']);
});

it('does not treat text without a link field as a button', function () {
    $fields = [
        TextInput::make('heading'),
        TextInput::make('heading_size'),
    ];

    expect(linkFieldNames($fields, 'heading'))->toBe([]);
});

it('leaves the fields of other buttons out of an unprefixed label', function () {
    $fields = [
        TextInput::make('title'),
        TextInput::make('intro'),
        TextInput::make('primary_label'),
        TextInput::make('primary_url'),
    ];

    expect(linkFieldNames($fields, 'title'))->toBe([]);
});

it('groups an unprefixed label with the link fields of its item', function () {
    $fields = [
        TextInput::make('label'),
        Select::make('link_type'),
        TextInput::make('external_url'),
        Select::make('variant'),
    ];

    expect(linkFieldNames($fields, 'label'))->toBe(['label', 'link_type', 'external_url', 'variant']);
});

it('ignores names that only contain a link word', function () {
    $fields = [
        TextInput::make('title'),
        TextInput::make('is_homepage'),
        TextInput::make('seo.canonical_url'),
    ];

    expect(linkFieldNames($fields, 'title'))->toBe([]);
});
