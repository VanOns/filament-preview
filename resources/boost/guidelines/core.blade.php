## Filament Preview (`van-ons/filament-preview`)

Live split-view preview with inline editing for Filament resources. With the panel plugin, every create and edit page of a previewable model gets a preview button that shows the front-end next to the form, rendered from the unsaved form state by the app's own front-end controller. Text, textarea and rich-text values can be edited by clicking them in the preview; the package adds the inline editor to the preview's HTML itself. Service provider is auto-registered.

### Setup

@verbatim
<code-snippet name="Install" lang="bash">
composer require van-ons/filament-preview
php artisan filament:assets
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Previewable model and renderer" lang="php">
use VanOns\FilamentPreview\Traits\IsPreviewable;
use VanOns\FilamentPreview\Contracts\Previewable;

class Page extends Model implements Previewable
{
    use IsPreviewable; // fillForPreview() fills the model's own columns

    public static function previewRenderer(): string
    {
        return PageController::class; // implements RendersPreview::renderPreview(Model $record)
    }
}
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Panel plugin" lang="php">
use VanOns\FilamentPreview\FilamentPreviewPlugin;

$panel->plugin(FilamentPreviewPlugin::make());
</code-snippet>
@endverbatim

### Public API

| Class | Purpose |
|-------|---------|
| `VanOns\FilamentPreview\Contracts\Previewable` | Model interface. `fillForPreview(array $state)` applies unsaved form state without saving; `previewRenderer()` returns the renderer class. |
| `VanOns\FilamentPreview\Contracts\RendersPreview` | Renderer interface. `renderPreview(Model $record): Response\|Responsable`. Usually the front-end controller. |
| `VanOns\FilamentPreview\FilamentPreviewPlugin` | Panel plugin. Adds the preview to the create and edit pages of previewable models; pages need no changes. |
| `VanOns\FilamentPreview\Traits\IsPreviewable` | Model trait. Default `fillForPreview()` that fills the model's own columns. |
| `VanOns\FilamentPreview\Traits\InteractsWithPreview` | Optional page trait. Override `public function isInlineEditable(Field $field): bool` to pick inline-editable fields. |
| `VanOns\FilamentPreview\Actions\PreviewAction` | Optional header action that opens and closes the split view; the plugin leaves out its own button on pages that have it. |
| `VanOns\FilamentPreview\Traits\FillsRelationsForPreview` | Model trait. `fillHasManyForPreview($relation, $items, $withTemporaryKeys = false)`, `fillBelongsToManyForPreview($relation, $keys)`. |
| `VanOns\FilamentPreview\Facades\FilamentPreview` | `isActive()` and `fields()` for the current request; share them with the front-end. |
| `VanOns\FilamentPreview\Support\PreviewMarker` | `strip($value)` removes inline-editing markers from a value used as something other than text. |
| `resources/js/index.js` | `createInlineEditor({ getFields, reload })` and `stripPreviewMarkers()`, for front-ends that start the editor themselves. |
| `<x-filament-preview::fields />` | Renders the inline-editable fields for Blade front-ends that start the editor themselves. |

### Config (`config/filament-preview.php`)

| Key | Default | Notes |
|-----|---------|-------|
| `route.prefix` | `filament-preview` | Env: `FILAMENT_PREVIEW_ROUTE_PREFIX`. |
| `route.name` | `filament-preview.show` | |
| `route.middleware` | `['web']` | |
| `guard` | `null` | Guard a visitor must be logged in with. Env: `FILAMENT_PREVIEW_GUARD`. |
| `cache.store` / `cache.ttl` | `null` / `43200` | Where unsaved state is kept, in seconds. |
| `cache.isolate` | `true` | Cache writes while a preview renders stay in memory, so unsaved content never reaches visitors. |
| `editor_width` | `36rem` | Width of the editor column in the split view. |
| `devices` | desktop `[1440, 900]`, tablet `[768, 1024]`, mobile `[390, 844]` | Preview sizes in CSS pixels; desktop is at least this wide and fills the preview. |
| `robots` | `noindex, nofollow` | `X-Robots-Tag` on preview responses. |
| `inline_editing.enabled` | `true` | Env: `FILAMENT_PREVIEW_INLINE_EDITING`. |
| `inline_editing.inject_script` | `true` | Adds the inline editor to the preview's HTML. Turn off when the front-end starts it itself. Env: `FILAMENT_PREVIEW_INJECT_SCRIPT`. |
| `inline_editing.excluded_fields` | `slug`, `*url`, `*path`, `*link`, `*href`, `*email`, `*alt`, `meta_*`, `*_json`, `*icon` | Field names never editable inline; wildcards supported. |
| `entries.enabled` | `true` | Other records in the preview open in their editor when clicked. Env: `FILAMENT_PREVIEW_ENTRIES`. |
| `entries.title_attributes` | `['title', 'name']` | Fallback when the resource has no record title attribute. |
| `entries.excluded_models` | `[]` | Models whose title is used as more than text, such as in a route name. A preview that fails with titles marked renders again without them and logs a warning. |

Publish tags: `filament-preview-config`, `filament-preview-views`, `filament-preview-lang`.

### Conventions

- **Render through the real front-end controller.** Split the lookup from the rendering (`show()` finds the record, `renderPreview()` renders it) instead of building a separate preview view.
- **Never save in `fillForPreview()`.** Use `fill()` and `setRelation()` only; the record may be unsaved (`$record->exists === false`) when previewed from the create page.
- **Strip markers from values not shown as text** (slugs, URLs, comparisons) with `stripPreviewMarkers()` or `PreviewMarker::strip()`, or exclude the field via `inline_editing.excluded_fields`.
- **Buttons are found by field name.** A label opens an "edit link" modal with its siblings when one ends in `url`, `link`, `href`, `page`, `page_id` or `link_type`: name pairs as `primary_label`/`primary_url`, dotted groups as `button.label`/`button.url`, or a `label` with the fields of its repeater item.
- **Images are matched by file path.** `AttachmentField` images open the attachment library when clicked in the preview; the front-end URL must end in the attachment's `full_path` (plain or Glide). Fill relationship image fields in `fillForPreview()` and load relations with `loadMissing()` in the renderer.
- **Linked records need no setup.** Records loaded while rendering get an entry marker on their title when a panel resource can edit them; load them with their key (not `get(['title'])` alone) so they can be opened. In panels with tenancy they open in the tenant the preview was opened from.
- **Show scroll-reveal content immediately while previewing** (`FilamentPreview::isActive()`); the preview reloads while typing.
