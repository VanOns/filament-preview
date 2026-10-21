# Resources

Add the `InteractsWithPreview` trait and the `PreviewAction` to the create and edit pages of a resource whose model is
[previewable](models.md):

```php
use Filament\Resources\Pages\EditRecord;
use VanOns\FilamentPreview\Actions\PreviewAction;
use VanOns\FilamentPreview\Concerns\InteractsWithPreview;

class EditPage extends EditRecord
{
    use InteractsWithPreview;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PreviewAction::make(),
            DeleteAction::make(),
        ];
    }
}
```

Do the same for the create page, so a new record can be previewed before it is created.

## How it works

Clicking the action opens the split view: the page's sidebar, top bar and header are hidden, the form becomes a narrow
column and the front-end is shown next to it. The save buttons stick to the bottom of the column. Clicking the action
again, the close button in the corner of the preview, or the form's Cancel button returns to the normal layout, keeping
any unsaved changes. While the preview is closed, Cancel leaves the page as usual.

Every change to the form, from typing to adding a repeater item, stores the current form state and reloads the preview
shortly after. Nothing is saved to the database until the editor saves the form as usual.

## Customising the action

`PreviewAction` is a regular Filament action, so it can be configured as such:

```php
PreviewAction::make()
    ->label('Show preview')
    ->icon('heroicon-o-computer-desktop')
```

The label and the other texts of the split view can also be changed by
[publishing the translations](../installation.md).
