<?php

namespace VanOns\FilamentPreview\Contracts;

/**
 * A model whose unsaved changes can be previewed on the front-end. The panel
 * plugin adds the preview to the create and edit pages of its resource; see
 * {@see \VanOns\FilamentPreview\Concerns\IsPreviewable} for a default
 * {@see fillForPreview()}.
 */
interface Previewable
{
    /**
     * Apply the form state to this model and its relations without persisting
     * anything. Relationship fields arrive as they are in the form, for example
     * an array of item states for a repeater or an array of keys for a select.
     *
     * @param  array<string, mixed>  $state
     */
    public function fillForPreview(array $state): void;

    /**
     * The class that renders this model on the front-end.
     *
     * @return class-string<RendersPreview>
     */
    public static function previewRenderer(): string;
}
