# Configuration

Publish the configuration file to change any of the options below:

```bash
php artisan vendor:publish --tag=filament-preview-config
```

## Route

The preview is served from `/filament-preview/{token}`, named `filament-preview.show`, with the `web` middleware. Change
the prefix, name or middleware under `route`:

```php
'route' => [
    'prefix' => 'preview',
    'name' => 'filament-preview.show',
    'middleware' => ['web'],
],
```

The prefix can also be set with `FILAMENT_PREVIEW_ROUTE_PREFIX` in your `.env` file.

## Access

Only a logged-in user can open a preview, and only the preview they opened themselves. They are recognised by the
authentication guard of the panel they opened it from. Set `guard`, or `FILAMENT_PREVIEW_GUARD`, to use another guard
for every panel.

Each time the preview is opened or refreshed, the user's access is checked again as Filament does for the panel: they
must still be allowed to use the panel (`canAccessPanel()`), be a member of the tenant (`canAccessTenant()`), open the
resource (`canAccess()`, the `viewAny` policy by default), and edit the record, or create one for a new record.

In a panel with tenancy, the preview applies the panel's tenant scopes as the panel itself does. They also apply to the
front-end while it renders the preview: a query of your front-end for a model with a resource in that panel, such as
the latest articles in a sidebar, only finds the records of the tenant the preview was opened in.

## Cache

The unsaved form state is kept in the cache between the editor and the preview, for 12 hours by default. Set
`cache.store`, or `FILAMENT_PREVIEW_CACHE_STORE`, to use another store than the default, and `cache.ttl` to change the
lifetime in seconds.

While a preview renders, what your front-end writes to the default cache, such as a cached menu or page fragment,
stays in memory for that request: unsaved content never ends up in the cache your visitors are served from. Reading
from the cache works as usual, except for tagged values, and locks are taken in memory too. Set `cache.isolate` to
`false` to turn this off.

Only the default cache store is isolated: a front-end that writes to another store, such as
`Cache::store('redis')->put(...)`, writes the unsaved content to it as usual. Writes to the database aren't isolated
either: a preview renders with your front-end's own code, so anything it saves, such as a view counter or a record it
creates on first visit, is saved for real. Use `FilamentPreview::isActive()` to skip those while previewing, see
[Knowing you're in a preview](usage/models.md#knowing-youre-in-a-preview).

## Editor width

`editor_width` sets the width of the editor column while the split view is open. Any CSS length works:

```php
'editor_width' => '40rem',
```

## Devices

`devices` sets the width and height, in CSS pixels, of the devices the preview can be shown on. Desktop is at least
as wide as its width and fills the preview:

```php
'devices' => [
    'desktop' => [1440, 900],
    'tablet' => [768, 1024],
    'mobile' => [390, 844],
],
```

## Search engines

Every preview response gets the `X-Robots-Tag` header from `robots`, `noindex, nofollow` by default.

## Inline editing

Set `inline_editing.enabled`, or `FILAMENT_PREVIEW_INLINE_EDITING`, to `false` to turn inline editing off. The preview
still updates live.

The inline editor is added to the HTML of every preview. Set `inline_editing.inject_script`, or
`FILAMENT_PREVIEW_INJECT_SCRIPT`, to `false` when your front-end [starts it itself](usage/front-end.md#starting-the-editor-yourself).

`inline_editing.excluded_fields` lists the field names that are never editable inline, because their value isn't shown
as text. Wildcards are supported:

```php
'excluded_fields' => [
    'slug',
    '*url',
    '*path',
    '*link',
    '*href',
    '*email',
    '*alt',
    'meta_*',
    '*_json',
    '*icon',
],
```

See [Inline editing](usage/inline-editing.md#which-fields-can-be-edited) for the other rules.

## Linked records

Other records shown in the preview open in their own editor when clicked, see
[Linked records](usage/linked-records.md). Set `entries.enabled`, or `FILAMENT_PREVIEW_ENTRIES`, to `false` to turn this
off. A record is recognised by its title: the record title attribute of its resource, or else the first of
`entries.title_attributes` it has:

```php
'entries' => [
    'enabled' => true,
    'title_attributes' => ['title', 'name'],
    'excluded_models' => [Audience::class],
],
```

`entries.excluded_models` leaves out models whose title your front-end uses as more than text, such as in a route
name or as a key.
