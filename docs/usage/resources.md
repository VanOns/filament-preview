# Resources

Register the plugin in the panel provider of every panel that should have the preview:

```php
use VanOns\FilamentPreview\FilamentPreviewPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(FilamentPreviewPlugin::make());
}
```

The create and edit pages of every resource whose model is [previewable](models.md) now get a preview button next to
their header actions. The pages themselves need no changes.

## How it works

Clicking the button opens the split view: the page's sidebar, top bar and header are hidden, the form becomes a narrow
column and the front-end is shown next to it. The save buttons stick to the bottom of the column. **Close preview**, at
the top of the preview next to the form, or the form's Cancel button returns to the normal layout, keeping any unsaved
changes. While the preview is closed, Cancel leaves the page as usual.

The buttons in the middle of that bar show the preview on a desktop, a tablet (768 × 1024) or a phone (390 × 844), and
rotate the tablet or phone between portrait and landscape. The page is rendered at the width of the device, so your
front-end's breakpoints apply, and scaled down when the device doesn't fit. The choice is remembered in the browser.

Every change to the form, from typing to adding a repeater item, stores the current form state and reloads the preview
shortly after. Nothing is saved to the database until the editor saves the form as usual.

Following a link in the preview shows that page until the next change to the form, which brings the preview back.

## Placing the button yourself

To put the button somewhere else, such as in an action group, add the `PreviewAction` to the page's header actions. The
plugin then leaves out its own button on that page. `PreviewAction` is a regular Filament action, so it can be
configured as such:

```php
use VanOns\FilamentPreview\Actions\PreviewAction;

protected function getHeaderActions(): array
{
    return [
        PreviewAction::make()
            ->label('Show preview')
            ->icon('heroicon-o-computer-desktop'),
    ];
}
```

The label and the other texts of the split view can also be changed by
[publishing the translations](../installation.md).

## Per page

To change which fields of a page can be edited inline, use the `InteractsWithPreview` trait on the page, see
[Which fields can be edited](inline-editing.md#which-fields-can-be-edited).
