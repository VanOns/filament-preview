<?php

namespace VanOns\FilamentPreview;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\ServiceProvider;

use function Livewire\before;
use function Livewire\on;

use VanOns\FilamentPreview\Support\PreviewPage;

/**
 * Registers the preview route, the Livewire methods of previewable pages, and
 * the assets, config, views and translations. The panel parts are added by
 * {@see FilamentPreviewPlugin}.
 */
class FilamentPreviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/filament-preview.php', 'filament-preview');

        $this->app->scoped(FilamentPreview::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'filament-preview');

        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'filament-preview');

        FilamentAsset::register([
            Css::make('filament-preview', __DIR__ . '/../resources/css/filament-preview.css'),
        ], package: 'van-ons/filament-preview');

        $this->registerLivewireHooks();

        if ($this->app->runningInConsole()) {
            $this->publishes(
                paths: [
                    __DIR__ . '/../config/filament-preview.php' => config_path('filament-preview.php'),
                ],
                groups: 'vanons-filament-preview-config',
            );

            $this->publishes(
                paths: [
                    __DIR__ . '/../resources/views' => resource_path('views/vendor/filament-preview'),
                ],
                groups: 'vanons-filament-preview-views',
            );

            $this->publishes(
                paths: [
                    __DIR__ . '/../lang' => lang_path('vendor/filament-preview'),
                ],
                groups: 'vanons-filament-preview-translations',
            );
        }
    }

    /**
     * Previewable pages get their preview methods and link action from here,
     * so they don't need a trait.
     */
    protected function registerLivewireHooks(): void
    {
        // Before the page boots, which resolves a mounted action by its name.
        before('hydrate', function (object $component): void {
            if (PreviewPage::supports($component)) {
                $component->cacheAction(PreviewPage::linkAction());
            }
        });

        on('call', function (object $component, string $method, array $params, $componentContext, callable $returnEarly): void {
            if (! in_array($method, [PreviewPage::STORE_METHOD, PreviewPage::ENTRY_METHOD], true) || ! PreviewPage::supports($component)) {
                return;
            }

            $token = $params[0] ?? null;

            abort_unless(is_string($token) && preg_match('/^[A-Za-z0-9]{32,64}$/', $token), 400);

            // Nothing on the page changes, so don't render the form again.
            $component->skipRender();

            $returnEarly($method === PreviewPage::STORE_METHOD
                ? PreviewPage::store($component, $token)
                : PreviewPage::entry($token, (string) ($params[1] ?? '')));
        });
    }
}
