<?php

namespace VanOns\FilamentPreview\Actions;

use Filament\Actions\Action;

/**
 * Opens and closes the split-view preview. The plugin adds a button for this to
 * every previewable page; add the action yourself to place it elsewhere, such
 * as in an action group.
 */
class PreviewAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'preview';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-preview::preview.actions.preview'));

        $this->icon('heroicon-o-eye');

        $this->color('gray');

        // Handled in the browser, so the preview opens without a round-trip.
        $this->alpineClickHandler("\$dispatch('toggle-filament-preview')");
    }
}
