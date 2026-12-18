<?php

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Tests\Fixtures\PostRenderer;
use VanOns\FilamentPreview\Contracts\Previewable;
use VanOns\FilamentPreview\Traits\FillsRelationsForPreview;
use VanOns\FilamentPreview\Traits\IsPreviewable;

/**
 * @property string $title
 * @property ?string $slug
 * @property ?string $status
 * @property ?int $team_id
 * @property ?string $code
 * @property ?string $subtitle
 * @property ?string $type
 * @property ?int $views
 * @property bool $is_featured
 * @property ?array<string, mixed> $meta
 * @property ?array<int|string, mixed> $blocks
 * @property ?array<int|string, mixed> $faq
 * @property ?array<string, mixed> $link
 * @property ?string $intro
 * @property ?string $body
 * @property ?string $summary
 */
class Post extends Model implements Previewable
{
    use FillsRelationsForPreview;
    use IsPreviewable {
        fillForPreview as fillColumnsForPreview;
    }

    protected $guarded = [];

    protected $casts = [
        'meta' => 'array',
        'blocks' => 'array',
        'faq' => 'array',
        'link' => 'array',
        'is_featured' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->where('archived', false)->orderBy('sort');
    }

    /**
     * The same tags, picked with a checkbox list.
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag');
    }

    public function seo(): HasOne
    {
        return $this->hasOne(Seo::class);
    }

    public function archivedSections(): HasMany
    {
        return $this->hasMany(Section::class)->where('archived', true)->orderBy('sort');
    }

    public function fillForPreview(array $state): void
    {
        $this->fillColumnsForPreview($state);

        $this->fillHasManyForPreview('sections', $state['sections'] ?? []);

        // Left out of the state when the editor can't change it, so it keeps its saved items.
        if (array_key_exists('archivedSections', $state)) {
            $this->fillHasManyForPreview('archivedSections', $state['archivedSections']);
        }

        if (array_key_exists('seo', $state)) {
            $this->setRelation('seo', $this->seo()->make($state['seo'] ?? []));
        }

        if (array_key_exists('tags', $state)) {
            $this->fillBelongsToManyForPreview('tags', $state['tags']);
        }
    }

    public static function previewRenderer(): string
    {
        return PostRenderer::class;
    }
}
