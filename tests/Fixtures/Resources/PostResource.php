<?php

namespace Tests\Fixtures\Resources;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Resources\PostResource\Pages\CreatePost;
use Tests\Fixtures\Resources\PostResource\Pages\EditPost;
use Tests\Fixtures\Resources\PostResource\Pages\ListPosts;

class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required(),

            TextInput::make('slug'),

            Textarea::make('intro'),

            RichEditor::make('body'),

            // Its marker id, 87400884, has digits only, which PHP turns into an integer key.
            TextInput::make('subtitle31')->dehydrated(false),

            Repeater::make('sections')
                ->relationship()
                ->orderColumn('sort')
                ->schema([
                    TextInput::make('heading'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
