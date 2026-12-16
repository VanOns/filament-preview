<?php

namespace Tests\Fixtures\Fields;

use Filament\Forms\Components\TextInput;

/**
 * Saved through a relationship rather than dehydrated, like Spatie's media library upload.
 */
class MediaUpload extends TextInput
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->dehydrated(false);
        $this->saveRelationshipsUsing(static function (): void {
        });
    }
}
