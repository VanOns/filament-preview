<?php

namespace VanOns\FilamentPreview\Support;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;

/**
 * Turns the current, unsaved state of a Filament form into the state a
 * previewed model is filled with, and marks the text fields that can be
 * edited inline in the preview.
 */
class PreviewState
{
    /**
     * @param  (Closure(Field): bool)|null  $isInlineEditable  Decides per field whether it can be edited inline.
     */
    public function __construct(
        protected Schema $form,
        protected ?Closure $isInlineEditable = null,
    ) {
    }

    /**
     * The dehydrated form state, without running validation so incomplete
     * drafts can be previewed too. Relationship fields aren't dehydrated, so
     * they are taken from the raw state, with the items of relationship
     * repeaters dehydrated one by one.
     *
     * @param  array<string, array{path: string, type: string}>  $editableFields  Fields to append a marker to.
     * @return array<string, mixed>
     */
    public function toArray(array $editableFields = []): array
    {
        $rawState = $this->rawState();

        $state = [
            ...$rawState,
            ...$this->form->getStateSnapshot(),
        ];

        foreach ($this->relationshipRepeaters() as $repeater) {
            $items = array_values(array_map(
                fn (Schema $item): array => $item->getStateSnapshot(),
                $repeater->getItems(),
            ));

            data_set($state, $this->toPreviewStatePath($rawState, $state, $repeater->getStatePath()), $items);
        }

        return $this->markEditableValues($state, $rawState, $editableFields);
    }

    /**
     * Text fields that can be edited by clicking their text in the preview,
     * keyed by {@see PreviewMarker::id()}.
     *
     * @return array<string, array{path: string, type: string}>
     */
    public function editableFields(): array
    {
        $fields = [];

        foreach ($this->form->getFlatFields() as $field) {
            $statePath = $field->getStatePath();

            if (blank(data_get($this->form->getLivewire(), $statePath)) || ! $this->isInlineEditable($field)) {
                continue;
            }

            $fields[PreviewMarker::id($statePath)] = [
                'path' => $statePath,
                'type' => match (true) {
                    $field instanceof RichEditor => 'rich',
                    $field instanceof Textarea => 'multiline',
                    default => 'text',
                },
            ];
        }

        return $fields;
    }

    /**
     * Only fields shown as text on the front-end qualify: a marker in a value
     * used as a slug, URL, number or JSON would break that value.
     */
    public static function isTextField(Field $field): bool
    {
        if ($field->isDisabled()) {
            return false;
        }

        $isText = $field instanceof RichEditor
            || $field instanceof Textarea
            || ($field instanceof TextInput && $field->getType() === 'text' && ! $field->isNumeric());

        if (! $isText) {
            return false;
        }

        return ! Str::is(
            config('filament-preview.inline_editing.excluded_fields', []),
            Str::afterLast($field->getName(), '.'),
        );
    }

    protected function isInlineEditable(Field $field): bool
    {
        return $this->isInlineEditable
            ? (bool) ($this->isInlineEditable)($field)
            : static::isTextField($field);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rawState(): array
    {
        $rawState = $this->form->getRawState();

        return $rawState instanceof Arrayable ? $rawState->toArray() : $rawState;
    }

    /**
     * Relationship repeaters, outermost first, so a nested repeater is added to
     * an item that already exists in the state.
     *
     * @return array<int, Repeater>
     */
    protected function relationshipRepeaters(): array
    {
        $repeaters = array_filter(
            $this->form->getFlatComponents(withActions: false),
            fn (Component $component): bool => $component instanceof Repeater && filled($component->getRelationshipName()),
        );

        usort($repeaters, fn (Repeater $a, Repeater $b): int => substr_count($a->getStatePath(), '.') <=> substr_count($b->getStatePath(), '.'));

        return $repeaters;
    }

    /**
     * Appends a marker to every inline-editable value. Rich text is HTML by
     * now, so its marker ends up directly inside the element it renders in.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $rawState
     * @param  array<string, array{path: string, type: string}>  $editableFields
     * @return array<string, mixed>
     */
    protected function markEditableValues(array $state, array $rawState, array $editableFields): array
    {
        foreach ($editableFields as $id => $field) {
            $path = $this->toPreviewStatePath($rawState, $state, $field['path']);
            $value = data_get($state, $path);

            if (is_string($value) && filled($value)) {
                data_set($state, $path, $value . PreviewMarker::encode($id));
            }
        }

        return $state;
    }

    /**
     * Repeaters are keyed by item key in the form but are lists in the preview
     * state, so item keys are swapped for their position.
     *
     * @param  array<string, mixed>  $rawState
     * @param  array<string, mixed>  $state
     * @return array<int, int|string>
     */
    protected function toPreviewStatePath(array $rawState, array $state, string $statePath): array
    {
        $formStatePath = $this->form->getStatePath();

        if (filled($formStatePath)) {
            $statePath = Str::after($statePath, $formStatePath . '.');
        }

        $raw = $rawState;
        $preview = $state;
        $segments = [];

        foreach (explode('.', $statePath) as $segment) {
            $isRepeaterItem = is_array($raw) && ! array_is_list($raw) && is_array($preview) && array_is_list($preview);
            $position = $isRepeaterItem ? array_search($segment, array_keys($raw), true) : false;
            $previewSegment = $position === false ? $segment : $position;

            $segments[] = $previewSegment;
            $raw = $raw[$segment] ?? null;
            $preview = $preview[$previewSegment] ?? null;
        }

        return $segments;
    }
}
