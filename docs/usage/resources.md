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
the top of the preview next to the form, returns to the normal layout, keeping any unsaved changes. The form's Cancel
button leaves the page as usual.

The buttons in the middle of that bar show the preview on a desktop, a tablet (768 × 1024) or a phone (390 × 844), and
rotate the tablet or phone between portrait and landscape. The page is rendered at the size of the device, so your
front-end's breakpoints apply, and scaled down when it doesn't fit. Desktop is at least 1440 pixels wide and fills the
preview, so on a smaller screen it shows the desktop layout zoomed out instead of the tablet layout.

**Responsive** shows the page at a size of your own: type the width and height in the bar, or drag the grips on the
right edge, bottom edge and corner of the page. Rotate swaps the width and height. The sizes of the devices can be
changed in the [configuration](../configuration.md#devices). The preview always opens on desktop; the responsive size
is remembered in the browser.

Every change to the form, from typing to adding a repeater item, stores the current form state and reloads the preview
shortly after. Nothing is saved to the database until the editor saves the form as usual.

Following a link in the preview shows that page until the next change to the form, which brings the preview back.

On a narrow window, less than 1024 pixels wide, there is no room for the form and the front-end side by side. The
preview button then opens the preview in a new browser tab instead, without inline editing. It shows the form state at
the moment the button was clicked; click the button again to see later changes.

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
