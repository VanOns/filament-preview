<?php

namespace Tests\Fixtures\Resources\PostResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Tests\Fixtures\Resources\PostResource;
use VanOns\FilamentPreview\Actions\PreviewAction;
use VanOns\FilamentPreview\Concerns\InteractsWithPreview;

class EditPost extends EditRecord
{
    use InteractsWithPreview;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [PreviewAction::make()];
    }
}
