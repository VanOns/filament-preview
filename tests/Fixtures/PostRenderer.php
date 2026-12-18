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
            'summary' => $record->summary,
            'status' => $record->status,
            'team_id' => $record->team_id,
            'tags' => $record->tags->pluck('name')->all(),
            'sections' => $record->sections->pluck('heading')->all(),
            'section_locks' => $record->sections->pluck('locked')->all(),
            'section_archived' => $record->sections->pluck('archived')->all(),
            'archived_sections' => $record->archivedSections->pluck('heading')->all(),
            'code' => $record->code,
            'subtitle' => $record->subtitle,
            'type' => $record->type,
            'views' => $record->views,
            'is_featured' => $record->is_featured,
            'internal_note' => $record->getAttributes()['internal_note'] ?? null,
            'meta' => $record->meta,
            'seo' => $record->seo?->only(['description', 'noindex']),
            'blocks' => $record->blocks,
            'faq' => $record->faq,
            'link' => $record->link,
            'reloaded' => $record->exists ? Post::query()->find($record->getKey())?->title : null,
            'others' => Post::query()->whereKeyNot($record->getKey() ?? 0)->get()->pluck('title')->all(),
            'preview' => FilamentPreview::isActive(),
            'fields' => FilamentPreview::fields(),
            'entries' => FilamentPreview::entries(),
        ]);
    }
}
