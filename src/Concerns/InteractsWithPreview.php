<?php

namespace VanOns\FilamentPreview\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use LogicException;
use VanOns\FilamentPreview\Contracts\Previewable;
use VanOns\FilamentPreview\Support\PreviewState;
use VanOns\FilamentPreview\Support\PreviewStore;

/**
 * Adds the split-view preview to a create or edit page of a resource whose
 * model implements {@see Previewable}. Add the
 * {@see \VanOns\FilamentPreview\Actions\PreviewAction} to the page's header
 * actions to open it.
 */
trait InteractsWithPreview
{
    #[Locked]
    public ?string $previewToken = null;

    /**
     * Stores the current, unsaved form state for the preview and returns the
     * URL it is shown at. Called by the preview panel whenever the form changes.
     */
    public function storePreview(): string
    {
        $model = static::getModel();

        if (! is_subclass_of($model, Previewable::class)) {
            throw new LogicException("[{$model}] must implement [" . Previewable::class . '] to be previewed.');
        }

        $this->previewToken ??= Str::random(40);

        $previewState = new PreviewState($this->form, $this->isInlineEditable(...));

        $isEnabled = config('filament-preview.inline_editing.enabled');
        $fields = $isEnabled ? $previewState->editableFields() : [];
        $images = $isEnabled ? $previewState->editableImages() : [];

        PreviewStore::put(
            $this->previewToken,
            $model,
            $this->record?->getKey(),
            $previewState->toArray($fields),
            // Shared with the front-end as one map: fields by marker id, images by file path. A
            // union, as spreading would renumber the ids PHP turns into integers, such as `68698777`.
            $fields + $images,
        );

        return route(config('filament-preview.route.name'), ['token' => $this->previewToken]);
    }

    /**
     * The editor of a record clicked in the preview, or null when it isn't
     * one. Called by the preview panel to open it in an overlay.
     *
     * @return array{url: string, previewable: bool}|null
     */
    public function resolvePreviewEntry(string $id): ?array
    {
        if ($this->previewToken === null) {
            return null;
        }

        return PreviewStore::entries($this->previewToken)[$id] ?? null;
    }

    /**
     * Edits a button or link clicked in the preview: its text, URL and other
     * settings, with the fields of the form itself. Applying puts the values
     * in the form, which saves them with the rest of the record.
     */
    public function editPreviewLinkAction(): Action
    {
        return Action::make('editPreviewLink')
            ->modalHeading(__('filament-preview::preview.link.heading'))
            ->modalSubmitActionLabel(__('filament-preview::preview.link.apply'))
            ->modalWidth('lg')
            ->schema(fn (array $arguments): array => array_values(array_map(
                fn (Field $field): Field => $field->getClone(),
                $this->getPreviewLinkFields($arguments['path'] ?? null),
            )))
            ->fillForm(fn (array $arguments): array => Arr::undot(array_map(
                fn (Field $field): mixed => data_get($this, $field->getStatePath()),
                $this->getPreviewLinkFields($arguments['path'] ?? null),
            )))
            ->action(function (array $data, array $arguments): void {
                foreach ($this->getPreviewLinkFields($arguments['path'] ?? null) as $name => $field) {
                    // Hidden fields, such as the URL of a link to a page, aren't in the data.
                    if (Arr::has($data, $name)) {
                        data_set($this, $field->getStatePath(), data_get($data, $name));
                    }
                }
            });
    }

    /**
     * @return array<string, Field>
     */
    protected function getPreviewLinkFields(mixed $labelPath): array
    {
        $fields = $this->form->getFlatFields(withHidden: true);

        foreach ($fields as $field) {
            if ($field->getStatePath() === $labelPath) {
                return PreviewState::linkFields($fields, $field);
            }
        }

        return [];
    }

    /**
     * Cancel closes the editor when it is shown in the overlay of another
     * preview, and closes the split view while that is open. Otherwise it
     * keeps Filament's own behaviour.
     */
    protected function getCancelFormAction(): Action
    {
        $action = parent::getCancelFormAction();

        $handler = $action->getCustomAlpineClickHandler();

        // A cancel action that links or calls Livewire instead would lose that behaviour.
        if (blank($handler)) {
            return $action;
        }

        return $action->alpineClickHandler(
            "document.documentElement.classList.contains('filament-preview-embedded')"
            . " ? window.parent.postMessage({ type: 'filament-preview:close-entry' }, window.location.origin)"
            . " : document.documentElement.classList.contains('filament-preview-open')"
            . " ? \$dispatch('toggle-filament-preview')"
            . " : ({$handler})",
        );
    }

    /**
     * Whether a field can be edited by clicking its text or image in the
     * preview. Override this to include or exclude fields for this page.
     */
    protected function isInlineEditable(Field $field): bool
    {
        return PreviewState::isTextField($field) || PreviewState::isImageField($field);
    }
}
