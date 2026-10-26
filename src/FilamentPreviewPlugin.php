<?php

namespace VanOns\FilamentPreview;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Livewire\Livewire;
use VanOns\FilamentPreview\Support\PreviewPage;

/**
 * Adds the split-view preview to every create and edit page of the panel
 * whose resource model implements {@see Contracts\Previewable}.
 */
class FilamentPreviewPlugin implements Plugin
{
    public const ID = 'filament-preview';

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static */
        return filament(static::ID);
    }

    public function getId(): string
    {
        return static::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->renderHook(
            PanelsRenderHook::HEAD_END,
            fn (): View => view('filament-preview::embedded'),
        );

        $panel->renderHook(
            PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE,
            fn (array $scopes): ?View => $this->supports($scopes) && ! PreviewPage::hasPreviewAction(Livewire::current())
                ? view('filament-preview::header-button')
                : null,
        );

        $panel->renderHook(
            PanelsRenderHook::PAGE_END,
            fn (array $scopes): ?View => $this->supports($scopes)
                ? view('filament-preview::preview-panel')
                : null,
        );
    }

    public function boot(Panel $panel): void
    {
    }

    /**
     * @param  array<int, string>  $scopes
     */
    protected function supports(array $scopes): bool
    {
        return isset($scopes[0]) && PreviewPage::supports($scopes[0]);
    }
}
