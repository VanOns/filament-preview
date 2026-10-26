# Models

A model can be previewed when it implements `VanOns\FilamentPreview\Contracts\Previewable`. The interface asks for
two things: how to apply unsaved form state to the model, and which class renders it on the front-end.

```php
use Illuminate\Database\Eloquent\Model;
use VanOns\FilamentPreview\Concerns\IsPreviewable;
use VanOns\FilamentPreview\Contracts\Previewable;

class Page extends Model implements Previewable
{
    use IsPreviewable;

    public static function previewRenderer(): string
    {
        return PageController::class;
    }
}
```

## Filling the model

`fillForPreview()` receives the current form state, without validation, and should apply it to the model without
saving anything. For an existing record, the model is loaded from the database first, so anything the form doesn't
contain keeps its saved value.

Regular fields arrive dehydrated, the same way Filament would save them. Relationship fields arrive as they are in the
form:

| Field                                    | State                                       |
|------------------------------------------|---------------------------------------------|
| `Repeater::make('blocks')->relationship()` | A list of item states, in the order of the form |
| `Select::make('categories')->relationship()` | An array of the selected keys            |

The `IsPreviewable` trait provides a `fillForPreview()` that fills the model's own columns from the form state and
leaves everything else, such as relationship fields, out. Write your own when the model needs more:

```php
public function fillForPreview(array $state): void
{
    $this->fill(Arr::only($state, ['title', 'intro', 'body']));
}
```

## Relations

The `FillsRelationsForPreview` trait has helpers that replace a loaded relation with unsaved models:

```php
use VanOns\FilamentPreview\Concerns\FillsRelationsForPreview;
use VanOns\FilamentPreview\Concerns\IsPreviewable;

class Article extends Model implements Previewable
{
    use FillsRelationsForPreview;
    use IsPreviewable {
        fillForPreview as fillColumnsForPreview;
    }

    public function fillForPreview(array $state): void
    {
        $this->fillColumnsForPreview($state);

        $this->fillHasManyForPreview('blocks', $state['blocks'] ?? []);
        $this->fillBelongsToManyForPreview('categories', $state['categories'] ?? []);
    }
}
```

Unsaved related models have no key. If your front-end needs one, for example as the key of a list, pass
`withTemporaryKeys: true` to give them 1, 2, 3 and so on:

```php
$this->fillHasManyForPreview('blocks', $state['blocks'] ?? [], withTemporaryKeys: true);
```

## Rendering the model

The renderer implements `VanOns\FilamentPreview\Contracts\RendersPreview`. Usually that's the controller of your public
site, so the preview renders exactly like the published page. Split the lookup from the rendering, so both use the same
code:

```php
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;
use VanOns\FilamentPreview\Contracts\RendersPreview;

class PageController extends Controller implements RendersPreview
{
    public function show(string $slug)
    {
        return $this->renderPreview(Page::where('slug', $slug)->firstOrFail());
    }

    /**
     * @param  Page  $record
     */
    public function renderPreview(Model $record): Response
    {
        return Inertia::render('Page', ['page' => $record]);
    }
}
```

The record may not exist yet, when it's previewed from the create page. Check `$record->exists` before using its key,
for example to link to the edit page.

## Knowing you're in a preview

`VanOns\FilamentPreview\Facades\FilamentPreview::isActive()` tells you whether the current request renders a preview. Use
it to leave out things that don't belong in a preview, such as analytics, or to show content that normally animates in
on scroll straight away: the preview reloads as the editor types, and content that appears after an animation has run
might otherwise stay hidden.
