<?php

namespace Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Tests\Fixtures\Models\Team;
use Tests\Fixtures\Resources\PostResource;
use Tests\Fixtures\Resources\TagResource;
use VanOns\FilamentPreview\FilamentPreviewPlugin;

/**
 * A panel with tenancy, whose records belong to a team.
 */
class TeamPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('team')
            ->path('team')
            ->tenant(Team::class)
            ->resources([PostResource::class, TagResource::class])
            ->plugin(FilamentPreviewPlugin::make());
    }
}
