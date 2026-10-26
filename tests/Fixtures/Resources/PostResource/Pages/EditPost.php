<?php

namespace Tests\Fixtures\Resources\PostResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Tests\Fixtures\Resources\PostResource;

class EditPost extends EditRecord
{
    protected static string $resource = PostResource::class;
}
