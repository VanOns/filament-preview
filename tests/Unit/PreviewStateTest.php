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
