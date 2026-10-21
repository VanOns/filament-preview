<?php

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Tests\Fixtures\Models\Post;
use VanOns\FilamentPreview\Contracts\RendersPreview;
use VanOns\FilamentPreview\Facades\FilamentPreview;

/**
 * Renders the previewed post as JSON, so tests can inspect what it was filled with.
 */
class PostRenderer implements RendersPreview
{
    /**
     * @param  Post  $record
     */
    public function renderPreview(Model $record): JsonResponse
    {
        return response()->json([
            'exists' => $record->exists,
            'title' => $record->title,
            'intro' => $record->intro,
            'sections' => $record->sections->pluck('heading')->all(),
            'reloaded' => $record->exists ? Post::query()->find($record->getKey())?->title : null,
            'others' => Post::query()->whereKeyNot($record->getKey() ?? 0)->get()->pluck('title')->all(),
            'preview' => FilamentPreview::isActive(),
            'fields' => FilamentPreview::fields(),
            'entries' => FilamentPreview::entries(),
        ]);
    }
}
