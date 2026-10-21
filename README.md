# Filament Preview

[![Latest version on GitHub](https://img.shields.io/github/release/VanOns/filament-preview.svg?style=flat-square)](https://github.com/VanOns/filament-preview/releases)
[![Total downloads](https://img.shields.io/packagist/dt/van-ons/filament-preview.svg?style=flat-square)](https://packagist.org/packages/van-ons/filament-preview)
[![GitHub issues](https://img.shields.io/github/issues/VanOns/filament-preview?style=flat-square)](https://github.com/VanOns/filament-preview/issues)
[![License](https://img.shields.io/github/license/VanOns/filament-preview?style=flat-square)](https://github.com/VanOns/filament-preview/blob/main/LICENSE.md)

Live split-view preview with inline editing for Filament resources. Editors see the real front-end next to the form,
updated as they type, and can edit text by clicking it in the preview, all before saving.

## Quick start

> For Filament version compatibility, see [Compatibility](docs/compatibility.md).

### Requirements

- PHP 8.2 or higher
- Laravel 11, 12 or 13
- Filament 4 or 5

### Installation

Install the package via Composer and publish Filament's assets:

```bash
composer require van-ons/filament-preview
php artisan filament:assets
```

Make the model previewable, and point it at the class that renders it on the front-end:

```php
use VanOns\FilamentPreview\Contracts\Previewable;

class Page extends Model implements Previewable
{
    public function fillForPreview(array $state): void
    {
        $this->fill($state);
    }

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

Finally, add the trait and the action to the create and edit pages of the resource:

```php
use VanOns\FilamentPreview\Actions\PreviewAction;
use VanOns\FilamentPreview\Concerns\InteractsWithPreview;

class EditPage extends EditRecord
{
    use InteractsWithPreview;

    protected function getHeaderActions(): array
    {
        return [
            PreviewAction::make(),
        ];
    }
}
```

The preview now opens next to the form and follows every change. To edit text by clicking it in the preview, add the
front-end script as described in [Front-end](docs/usage/front-end.md).

## Documentation

Please see the [documentation](docs) for detailed information about installation and usage.

## Contributing

Please see [Contributing](CONTRIBUTING.md) for more information about how you can contribute.

## Testing

```bash
composer test
```

## Changelog

Please see [Changelog](CHANGELOG.md) for more information about what has changed recently.

## Upgrading

Please see [Upgrading](UPGRADING.md) for more information about how to upgrade.

## Security

Please see [Security](SECURITY.md) for more information about how we deal with security.

## Credits

We would like to thank the following contributors for their contributions to this project:

- [All contributors](../../contributors)

## License

The scripts and documentation in this project are released under the [MIT License](LICENSE.md).

---

<p align="center"><a href="https://van-ons.nl/" target="_blank"><img src="https://opensource.van-ons.nl/files/cow.png" width="50" alt="Logo of Van Ons"></a></p>
