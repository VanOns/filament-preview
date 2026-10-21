<?php

namespace VanOns\FilamentPreview\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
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

        $fields = config('filament-preview.inline_editing.enabled')
            ? $previewState->editableFields()
            : [];

        PreviewStore::put(
            $this->previewToken,
            $model,
            $this->record?->getKey(),
            $previewState->toArray($fields),
            $fields,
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
     * Whether a field can be edited by clicking its text in the preview.
     * Override this to include or exclude fields for this page.
     */
    protected function isInlineEditable(Field $field): bool
    {
        return PreviewState::isTextField($field);
    }
}
