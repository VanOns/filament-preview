# Upgrading

We aim to make upgrading between versions as smooth as possible, but sometimes it involves specific steps to be taken.
This document will outline those steps. And as much as we try to cover all cases, we might miss some. If you come
across such a case, please let us know by [opening an issue](https://github.com/VanOns/filament-preview/issues), or by adding it yourself and creating a pull request.

## v0.0.x to the next release

Nothing has to change in most apps. Check these behaviour changes:

* **Laravel 11:** this release drops Laravel 11, which no longer gets security fixes: Laravel 12 and 13 and PHP 8.2 and
  up stay supported.
* **Filament:** Filament 4.17 or 5.10 is now the minimum. Upgrade Filament first if you use an older version.
* **Guard:** an empty `guard` config (`FILAMENT_PREVIEW_GUARD`) now means the guard of the panel the preview was opened
  from, instead of the application's default guard. Set `guard` to keep using one guard for every panel.
* **Open previews:** the cache key of a preview now includes the guard. A preview that is open while you deploy shows a
  404 once; refreshing it from the editor opens it again.
* **Form state:** `fillForPreview()` no longer receives the values of fields Filament wouldn't save: hidden fields,
  disabled fields, fields with `dehydrated(false)`, and keys the form has no field for, at any level. A field that is
  still saved, such as a disabled slug with `dehydrated()` or a hidden field with `dehydratedWhenHidden()`, is still
  passed. A disabled or hidden relationship repeater is left out entirely, so check that its key exists before you
  replace the relation, see [Models](docs/usage/models.md).
* **Access:** each time a preview is opened or refreshed, the user must still be allowed to use the panel
  (`canAccessPanel()`), be a member of the tenant (`canAccessTenant()`), open the resource (`canAccess()`, the `viewAny`
  policy by default), and edit the record, or create one for a new record. A preview of a tenant that was deleted, or
  of a panel that no longer exists, returns a 404. In a panel with tenancy, the panel's tenant scopes apply while the
  preview renders, also to the queries of your front-end, see [Configuration](docs/configuration.md).
* **Translations:** the package's translations moved from `lang` to `resources/lang`. Translations you published keep
  working, and they are still published with the `filament-preview-lang` tag.

<!-- EXAMPLE -->
<!--
## v1 to v2

* Remove the `foo` column from the `bar` table.
* Add the `baz` column to the `bar` table.
* Run `php artisan migrate` to update the database.
-->
