<?php

namespace VanOns\FilamentPreview;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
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

        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'filament-preview');

        FilamentAsset::register([
            Css::make('filament-preview', __DIR__ . '/../resources/css/filament-preview.css'),
            AlpineComponent::make('panel', __DIR__ . '/../resources/dist/components/panel.js'),
        ], package: 'van-ons/filament-preview');

        $this->registerLivewireHooks();

        if ($this->app->runningInConsole()) {
            $this->publishes(
                paths: [
                    __DIR__ . '/../config/filament-preview.php' => config_path('filament-preview.php'),
                ],
                groups: 'filament-preview-config',
            );

            $this->publishes(
                paths: [
                    __DIR__ . '/../resources/views' => resource_path('views/vendor/filament-preview'),
                ],
                groups: 'filament-preview-views',
            );

            $this->publishes(
                paths: [
                    __DIR__ . '/../resources/lang' => $this->app->langPath('vendor/filament-preview'),
                ],
                groups: 'filament-preview-lang',
            );
        }
    }

    /**
     * Previewable pages get their preview methods and actions from here, so
     * they don't need a trait.
     */
    protected function registerLivewireHooks(): void
    {
        // Before the page boots, which resolves a mounted action by its name.
        before('hydrate', function (object $component): void {
            if (PreviewPage::supports($component)) {
                $component->cacheAction(PreviewPage::linkAction());
                $component->cacheAction(PreviewPage::addItemAction());
            }
        });

        on('call', function (object $component, string $method, array $params, $componentContext, callable $returnEarly): ?callable {
            $methods = [PreviewPage::STORE_METHOD, PreviewPage::ENTRY_METHOD, PreviewPage::ADD_OPTIONS_METHOD];

            if (! in_array($method, $methods, true) || ! PreviewPage::supports($component)) {
                return null;
            }

            // Nothing on the page changes, so don't render the form again, unless something sent
            // along needs it. Filament decides then, see below.
            if (PreviewPage::canSkipRender($component)) {
                $component->skipRender();
            }

            if ($method === PreviewPage::ADD_OPTIONS_METHOD) {
                $returnEarly(PreviewPage::addOptions($component, (string) ($params[0] ?? '')));
            } else {
                $token = $params[0] ?? null;

                abort_unless(is_string($token) && preg_match('/^[A-Za-z0-9]{32,64}$/', $token), 400);

                $returnEarly($method === PreviewPage::STORE_METHOD
                    ? PreviewPage::store($component, $token, (bool) ($params[1] ?? false))
                    : PreviewPage::entry($token, (string) ($params[1] ?? '')));
            }

            // Livewire sends calls made at about the same time in one request. Filament only sends
            // the parts of the page the other calls render, such as a schema that loads deferred,
            // when every call renders one: this one renders nothing. After all listeners, so after
            // Filament has counted the call.
            return function () use ($component): void {
                app(PartialsComponentHook::class)->skipPartialRender($component);
            };
        });
    }
}
