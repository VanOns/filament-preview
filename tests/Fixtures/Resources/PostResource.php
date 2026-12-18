<?php

namespace Tests\Fixtures\Resources;

use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Tests\Fixtures\Fields\MediaUpload;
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

            TextInput::make('status')->disabled(),

            // Generated, like a slug: shown but not changed by the editor, and still saved.
            TextInput::make('code')->disabled()->dehydrated()->default('generated-code'),

            TextInput::make('subtitle')->visible(fn (Get $get): bool => $get('title') !== 'Without subtitle'),

            // Two fields that share one key.
            Group::make([
                Toggle::make('internal')->live(),
                Select::make('url')->options(['post::1' => 'Post'])->visible(fn (Get $get): bool => (bool) $get('internal')),
                TextInput::make('url')->hidden(fn (Get $get): bool => (bool) $get('internal')),
            ])->statePath('link'),

            Group::make([
                TextInput::make('seo_title'),
                TextInput::make('secret')->disabled(),
            ])->statePath('meta'),

            Group::make([
                TextInput::make('description'),
            ])->relationship('seo'),

            Builder::make('blocks')->blocks([
                Block::make('heading')->schema([
                    TextInput::make('text'),
                    TextInput::make('secret')->disabled(),
                ]),
                Block::make('divider'),
            ]),

            Repeater::make('faq')->schema([
                TextInput::make('question'),
                TextInput::make('secret')->hidden(),
            ]),

            Repeater::make('archivedSections')
                ->relationship()
                ->disabled()
                ->schema([
                    TextInput::make('heading'),
                ]),

            TextInput::make('team_id')->hidden(),

            // Matches a column, but Filament doesn't save it.
            Toggle::make('is_featured')->dehydrated(false),

            // Set by the code rather than the editor, like a type picked in afterStateUpdated(), and still saved.
            TextInput::make('type')->hidden()->dehydratedWhenHidden()->default('article'),

            Section::make([
                TextInput::make('internal_note'),
            ])->hidden(),

            Select::make('tags')->relationship('tags', 'name')->multiple(),

            Textarea::make('intro'),

            RichEditor::make('body'),

            // Filament adds a relationship save to every rich editor, for its file attachments only.
            RichEditor::make('summary')->dehydrated(false),

            CheckboxList::make('labels')->relationship('labels', 'name'),

            MediaUpload::make('gallery'),

            // Its marker id, 87400884, has digits only, which PHP turns into an integer key.
            TextInput::make('subtitle31'),

            Repeater::make('sections')
                ->relationship()
                ->orderColumn('sort')
                ->schema([
                    TextInput::make('heading'),
                    TextInput::make('locked')->disabled(),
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
