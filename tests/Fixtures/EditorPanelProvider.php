<?php

namespace Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Tests\Fixtures\Resources\PostResource;
use VanOns\FilamentPreview\FilamentPreviewPlugin;

/**
 * A panel whose users log in with a guard other than the default one.
 */
class EditorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('editor')
            ->path('editor')
            ->authGuard('editor')
            ->resources([PostResource::class])
            ->plugin(FilamentPreviewPlugin::make());
    }
}
