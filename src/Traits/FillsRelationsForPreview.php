<?php

namespace VanOns\FilamentPreview\Traits;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Helpers for {@see \VanOns\FilamentPreview\Contracts\Previewable::fillForPreview()}
 * that replace a loaded relation with unsaved models built from form state.
 *
 * @mixin Model
 */
trait FillsRelationsForPreview
{
    /**
     * Replaces a has-many relation with unsaved related models, one per item of
     * a relationship repeater, in the order of the form.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  bool  $withTemporaryKeys  Gives each model a key (1, 2, ...), for front-ends that need one to render a list.
     */
    protected function fillHasManyForPreview(string $relation, array $items, bool $withTemporaryKeys = false): void
    {
        $models = collect(array_values($items))->map(function (array $item, int $index) use ($relation, $withTemporaryKeys): Model {
            $model = $this->{$relation}()->make($item);

            if ($withTemporaryKeys) {
                $model->setAttribute($model->getKeyName(), $index + 1);
            }

            return $model;
        });

        $this->setRelation($relation, new Collection($models->all()));
    }

    /**
     * Replaces a belongs-to-many relation with the related models whose keys
     * are selected in the form. They are looked up with the global scopes of
     * the related model, such as the tenant scope of the panel the preview was
     * opened in, so a key of a record the editor can't select isn't shown.
     *
     * @param  array<int, int|string>|null  $keys
     */
    protected function fillBelongsToManyForPreview(string $relation, ?array $keys): void
    {
        $related = $this->{$relation}()->getRelated();

        $this->setRelation($relation, $related->newQuery()->whereKey($keys ?? [])->get());
    }
}
