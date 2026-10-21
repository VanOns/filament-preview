---
name: make-resource-previewable
description: Add the Filament Preview split-view preview, with inline editing, to a Filament resource. Use when the user wants editors to see unsaved changes on the front-end next to the form, a "preview" or "voorbeeld" button on a resource, live preview, or editing text by clicking it in the preview.
---

# Make a Filament resource previewable

## When to use this skill

Use this when the user asks to:

- Add a preview of unsaved changes to a Filament resource (pages, articles, products, …).
- Show the front-end next to the form while editing.
- Let editors edit text by clicking it in the preview.

Do **not** use this skill for:

- The package install itself (`composer require van-ons/filament-preview`, `php artisan filament:assets`), which is covered by the always-loaded guidelines.
- Previewing something that isn't a model with a Filament create or edit page.

## Step 1 — Make the model previewable

Implement `VanOns\FilamentPreview\Contracts\Previewable` on the model.

- `fillForPreview(array $state)`: apply the form state with `fill()`, never `save()`. Only fill attributes the form actually has.
- For a relationship repeater, use `fillHasManyForPreview('blocks', $state['blocks'] ?? [])` from `FillsRelationsForPreview`. Pass `withTemporaryKeys: true` when the front-end keys a list by id.
- For a relationship select (many-to-many), use `fillBelongsToManyForPreview('categories', $state['categories'] ?? [])`.
- `previewRenderer()`: return the front-end controller class.

## Step 2 — Render through the front-end controller

Implement `VanOns\FilamentPreview\Contracts\RendersPreview` on the controller that shows the model publicly. Move the rendering out of the route action into `renderPreview(Model $record)`, and let the route action find the record and call it:

```php
public function show(string $slug)
{
    return $this->renderPreview(Page::where('slug', $slug)->firstOrFail());
}

public function renderPreview(Model $record): Response
{
    // The existing rendering code, unchanged.
}
```

Check `$record->exists` before using the record's key: a preview from the create page has none.

## Step 3 — Add the preview to the resource pages

On both the create and the edit page of the resource:

1. `use InteractsWithPreview;`
2. Add `PreviewAction::make()` to `getHeaderActions()` (first, so it sits next to the other header actions).

## Step 4 — Inline editing on the front-end (optional)

Follow `docs/usage/front-end.md` of the package:

- **Inertia:** share `'preview' => fn () => FilamentPreview::isActive() ? ['fields' => FilamentPreview::fields()] : null` in `HandleInertiaRequests`, and render a component that calls `createInlineEditor({ getFields, reload: () => router.reload() })` from `vendor/van-ons/filament-preview/resources/js/index.js` while `preview` is set.
- **Blade:** render `<x-filament-preview::fields />` in the layout and call `createInlineEditor()` when `#filament-preview-fields` exists.
- Optionally set `--filament-preview-accent` in the site's CSS; the editor adds its own base styles while previewing.

## Step 5 — Check values that aren't shown as text

Inline-editable values carry invisible markers in the preview. Look for text fields whose value is used as a URL, slug, number, key or comparison on the front-end. Either exclude them (`inline_editing.excluded_fields`, or override `isInlineEditable()` on the page) or strip the markers where they're used (`stripPreviewMarkers()` in JS, `PreviewMarker::strip()` in PHP).

Also make content that animates in on scroll render immediately while `FilamentPreview::isActive()`: the preview reloads as the editor types, and content mounted after a reveal animation ran may stay hidden.

## Verify

- Open the edit page, click the preview action: the front-end shows next to the form.
- Change a field: the preview updates within a second, and nothing is saved.
- Add a relationship-repeater item: it appears in the preview.
- Open the create page: the preview works before the record exists.
