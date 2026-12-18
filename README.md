<p align="center" class="filament-hidden"><img src="https://raw.githubusercontent.com/VanOns/filament-preview/main/art/social-card.png" alt="Social card of Filament Preview"></p>

# Filament Preview

[![Latest version on GitHub](https://img.shields.io/github/release/VanOns/filament-preview.svg?style=flat-square)](https://github.com/VanOns/filament-preview/releases)
[![Total downloads](https://img.shields.io/packagist/dt/van-ons/filament-preview.svg?style=flat-square)](https://packagist.org/packages/van-ons/filament-preview)
[![GitHub issues](https://img.shields.io/github/issues/VanOns/filament-preview?style=flat-square)](https://github.com/VanOns/filament-preview/issues)
[![License](https://img.shields.io/github/license/VanOns/filament-preview?style=flat-square)](https://github.com/VanOns/filament-preview/blob/main/LICENSE.md)
[![Plumb score](https://img.shields.io/badge/dynamic/regex?url=https%3A%2F%2Fplumbphp.dev%2Fbadges%2Fvan-ons%2Ffilament-preview%2Fcomposite.svg&search=%3Ctitle%3Eplumb%3A%5Cs%2A%28%5B%5E%3C%5D%2B%29%3C&replace=%241&label=plumb&style=flat-square)](https://plumbphp.dev/van-ons/filament-preview)

Live split-view preview with inline editing for Filament resources. Editors see the real front-end next to the form,
updated as they type, and can edit text by clicking it in the preview, all before saving.

## Quick start

> For Filament version compatibility, see [Compatibility](https://github.com/VanOns/filament-preview/blob/main/docs/compatibility.md).

### Requirements

- PHP 8.2 or higher
- Laravel 12 or 13
- Filament 4.17 or higher, or 5.10 or higher

### Installation

Install the package via Composer and publish Filament's assets:

```bash
composer require van-ons/filament-preview
php artisan filament:assets
```

Make the model previewable, and point it at the class that renders it on the front-end:

```php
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

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use VanOns\FilamentPreview\Contracts\RendersPreview;

class PageController extends Controller implements RendersPreview
{
    public function renderPreview(Model $record): Response
    {
        return response()->view('pages.show', ['page' => $record]);
    }
}
```

Finally, register the plugin in your panel provider:

```php
use VanOns\FilamentPreview\FilamentPreviewPlugin;

$panel->plugin(FilamentPreviewPlugin::make());
```

The create and edit pages of every resource whose model is previewable now have a preview button. The preview opens
next to the form, follows every change, and lets editors edit text by clicking it, without changes to your front-end.

## Documentation

Please see the [documentation](https://github.com/VanOns/filament-preview/tree/main/docs) for detailed information about installation and usage.

## Contributing

Please see [Contributing](https://github.com/VanOns/filament-preview/blob/main/CONTRIBUTING.md) for more information about how you can contribute.

## Testing

```bash
composer test
npm test
```

## Changelog

Please see [Changelog](https://github.com/VanOns/filament-preview/blob/main/CHANGELOG.md) for more information about what has changed recently.

## Upgrading

Please see [Upgrading](https://github.com/VanOns/filament-preview/blob/main/UPGRADING.md) for more information about how to upgrade.

## Security

Please see [Security](https://github.com/VanOns/filament-preview/blob/main/SECURITY.md) for more information about how we deal with security.

## Credits

We would like to thank the following contributors for their contributions to this project:

- [All contributors](https://github.com/VanOns/filament-preview/graphs/contributors)

## License

The scripts and documentation in this project are released under the [MIT License](https://github.com/VanOns/filament-preview/blob/main/LICENSE.md).

---

<p align="center"><a href="https://van-ons.nl/" target="_blank"><img src="https://opensource.van-ons.nl/files/cow.png" width="50" alt="Logo of Van Ons"></a></p>
