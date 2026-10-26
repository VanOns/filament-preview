<?php

namespace VanOns\FilamentPreview\Concerns;

use Filament\Forms\Components\Field;
use VanOns\FilamentPreview\Support\PreviewState;

/**
 * Optional: the plugin adds the preview to every create and edit page of a
 * previewable model. Use this trait to change which fields of a page can be
 * edited inline, by overriding {@see isInlineEditable()}.
 */
trait InteractsWithPreview
{
    /**
     * Whether a field can be edited by clicking its text or image in the
     * preview.
     */
    public function isInlineEditable(Field $field): bool
    {
        return PreviewState::isTextField($field) || PreviewState::isImageField($field);
    }
}
