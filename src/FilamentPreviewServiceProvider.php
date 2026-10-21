<?php

namespace VanOns\FilamentPreview;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use VanOns\FilamentPreview\Concerns\InteractsWithPreview;

/**
 * Registers the preview route, the split-view panel on pages that use
 * {@see InteractsWithPreview}, the overlay mode of every panel page, and the
 * assets, config, views and translations.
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
        Event::listen('eloquent.retrieved: *', function (string $event, array $payload): void {
            $this->app->make(FilamentPreview::class)->markEntry($payload[0]);
        });

        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'filament-preview');

        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'filament-preview');

        FilamentAsset::register([
            Css::make('filament-preview', __DIR__ . '/../resources/css/filament-preview.css'),
        ], package: 'van-ons/filament-preview');

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): View => view('filament-preview::embedded'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_END,
            fn (array $scopes): ?View => $this->usesPreview($scopes)
                ? view('filament-preview::preview-panel')
                : null,
        );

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
     * @param  array<int, string>  $scopes
     */
    protected function usesPreview(array $scopes): bool
    {
        foreach ($scopes as $scope) {
            if (class_exists($scope) && in_array(InteractsWithPreview::class, class_uses_recursive($scope), true)) {
                return true;
            }
        }

        return false;
    }
}
