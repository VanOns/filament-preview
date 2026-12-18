<?php

namespace Tests\Fixtures\Resources;

use Filament\Resources\Resource;
use Tests\Fixtures\Models\Tag;

class TagResource extends Resource
{
    protected static ?string $model = Tag::class;
}
