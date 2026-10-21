# Installation

Start by installing the package via Composer:

```bash
composer require van-ons/filament-preview
```

Next, publish Filament's assets, so the stylesheet of the split view is available:

```bash
php artisan filament:assets
```

> Most Filament projects already run `php artisan filament:upgrade` after `composer update`, which publishes the
> assets for you.

Then set up previewing for a resource:

1. [Make the model previewable](usage/models.md).
2. [Add the preview to the resource pages](usage/resources.md).
3. Optionally, [enable inline editing on the front-end](usage/front-end.md).

If needed, you can also publish the configuration file, the views and the translations:

```bash
php artisan vendor:publish --tag=vanons-filament-preview-config
php artisan vendor:publish --tag=vanons-filament-preview-views
php artisan vendor:publish --tag=vanons-filament-preview-translations
```
