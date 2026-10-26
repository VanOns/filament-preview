<?php

namespace VanOns\FilamentPreview\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * A default {@see \VanOns\FilamentPreview\Contracts\Previewable::fillForPreview()}
 * that fills the model's own columns from the form state. Relationship fields
 * are left out; fill those yourself, see {@see FillsRelationsForPreview}.
 *
 * @mixin Model
 */
trait IsPreviewable
{
    /**
     * @var array<string, array<int, string>>
     */
    protected static array $previewColumns = [];

    /**
     * @param  array<string, mixed>  $state
     */
    public function fillForPreview(array $state): void
    {
        $this->fill(Arr::only($state, $this->previewColumns()));
    }

    /**
     * @return array<int, string>
     */
    protected function previewColumns(): array
    {
        $table = $this->getConnectionName() . '.' . $this->getTable();

        return static::$previewColumns[$table] ??= array_values(array_diff(
            $this->getConnection()->getSchemaBuilder()->getColumnListing($this->getTable()),
            [$this->getKeyName()],
        ));
    }
}
