<?php

namespace Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Tests\Fixtures\Resources\PostResource;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->resources([PostResource::class]);
    }
}
