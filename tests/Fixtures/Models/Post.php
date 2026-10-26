<?php

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\Fixtures\PostRenderer;
use VanOns\FilamentPreview\Concerns\FillsRelationsForPreview;
use VanOns\FilamentPreview\Concerns\IsPreviewable;
use VanOns\FilamentPreview\Contracts\Previewable;

/**
 * @property string $title
 * @property ?string $slug
 * @property ?string $intro
 * @property ?string $body
 */
class Post extends Model implements Previewable
{
    use FillsRelationsForPreview;
    use IsPreviewable {
        fillForPreview as fillColumnsForPreview;
    }

    protected $guarded = [];

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('sort');
    }

    public function fillForPreview(array $state): void
    {
        $this->fillColumnsForPreview($state);

        $this->fillHasManyForPreview('sections', $state['sections'] ?? []);
    }

    public static function previewRenderer(): string
    {
        return PostRenderer::class;
    }
}
