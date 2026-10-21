<?php

namespace Tests\Fixtures\Resources\PostResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Tests\Fixtures\Resources\PostResource;
use VanOns\FilamentPreview\Actions\PreviewAction;
use VanOns\FilamentPreview\Concerns\InteractsWithPreview;

class CreatePost extends CreateRecord
{
    use InteractsWithPreview;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [PreviewAction::make()];
    }
}
