# Models

A model can be previewed when it implements `VanOns\FilamentPreview\Contracts\Previewable`. The interface asks for
two things: how to apply unsaved form state to the model, and which class renders it on the front-end.

```php
use Illuminate\Database\Eloquent\Model;
use VanOns\FilamentPreview\Traits\IsPreviewable;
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

Regular fields arrive dehydrated, the same way Filament would save them. Only the fields Filament would save are
included: a hidden field, a disabled field, or a value the form has no field for is left out, at any level, such as a
key inside a builder block or a group, even when the browser sends it. A field that is still saved, such as a disabled
slug with `dehydrated()` or a hidden type with `dehydratedWhenHidden()`, is included. Relationship fields arrive as they
are in the form:

| Field                                    | State                                       |
|------------------------------------------|---------------------------------------------|
| `Repeater::make('blocks')->relationship()` | A list of item states, in the order of the form |
| `Select::make('categories')->relationship()` | An array of the selected keys            |

A disabled or hidden relationship repeater is left out entirely, so check that its key exists before replacing the
relation, as the record then keeps its saved items.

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
use VanOns\FilamentPreview\Traits\FillsRelationsForPreview;
use VanOns\FilamentPreview\Traits\IsPreviewable;

class Article extends Model implements Previewable
{
    use FillsRelationsForPreview;
    use IsPreviewable {
        fillForPreview as fillColumnsForPreview;
    }

    public function fillForPreview(array $state): void
    {
        $this->fillColumnsForPreview($state);

        if (array_key_exists('blocks', $state)) {
            $this->fillHasManyForPreview('blocks', $state['blocks']);
        }

        if (array_key_exists('categories', $state)) {
            $this->fillBelongsToManyForPreview('categories', $state['categories']);
        }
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

The preview calls `renderPreview()` directly, from its own route. The middleware of your public routes doesn't run,
and neither does anything bound to the controller action, such as route model binding, middleware attributes or a
package that sets the page title and SEO tags from the route. Put what the page needs in `renderPreview()` itself, or
in something both the route and `renderPreview()` call.

## Knowing you're in a preview

`VanOns\FilamentPreview\Facades\FilamentPreview::isActive()` tells you whether the current request renders a preview. Use
it to:

- leave out things that don't belong in a preview, such as analytics, cookie banners, or an admin toolbar with edit
  buttons, which the preview already is;
- set the page title and SEO tags from the unsaved record, where your public route does that in middleware or with a
  controller attribute;
- skip side effects of code it shares with the public page, such as a view counter, since writes to the database
  aren't undone after a preview;
- show content that normally animates in on scroll straight away: the preview reloads as the editor types, and content
  that appears after an animation has run might otherwise stay hidden.

With `show()` calling `renderPreview()`, as above, the public page and the preview share that code, and `isActive()`
tells them apart. A side effect that only belongs to the public page can also go in `show()` itself, which the preview
never calls:

```php
use VanOns\FilamentPreview\Facades\FilamentPreview;

public function show(string $slug): Response
{
    $page = Page::where('slug', $slug)->firstOrFail();
    $page->increment('views');

    return $this->renderPreview($page);
}

public function renderPreview(Model $record): Response
{
    return response()->view('pages.show', [
        'page' => $record,
        // Set here, not in middleware, so the preview gets the title of the unsaved record.
        'title' => $record->seo_title ?? $record->title,
        'showAdminBar' => ! FilamentPreview::isActive(),
    ]);
}
```
