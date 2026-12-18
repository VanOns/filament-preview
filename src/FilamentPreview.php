<?php

namespace VanOns\FilamentPreview;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use VanOns\FilamentPreview\Support\PreviewMarker;
use VanOns\FilamentPreview\Support\PreviewPage;
use WeakMap;

/**
 * Knows whether the current request renders a preview, and which form fields
 * can be edited inline in it. Use it to share that state with your front-end.
 */
class FilamentPreview
{
    protected bool $isActive = false;

    /**
     * @var array<string, array{path: string, type: string, attachment?: int|string|null}>
     */
    protected array $fields = [];

    /**
     * @var array<string, array{url: string, previewable: bool}>
     */
    protected array $entries = [];

    protected ?Model $record = null;

    /**
     * The panel and tenant the preview was opened from, used to link other records to their editor.
     */
    protected ?string $panel = null;

    protected ?Model $tenant = null;

    protected bool $isMarkingEntries = true;

    /**
     * The records whose title got a marker: the record, the attribute, the title and the marked title.
     *
     * @var list<array{Model, string, string, string}>
     */
    protected array $markedTitles = [];

    /**
     * What {@see entryFor()} found for each record loaded so far, by marker id.
     *
     * @var array<string, array{resource: class-string<\Filament\Resources\Resource>, entry: array{url: string, previewable: bool}}|null>
     */
    protected array $entryCandidates = [];

    /**
     * @var WeakMap<Dispatcher, true>|null
     */
    protected static ?WeakMap $listeningOn = null;

    /**
     * The resource and panel of each model class, or null when it has none.
     *
     * @var array<class-string<Model>, array{class-string<\Filament\Resources\Resource>, string}|null>
     */
    protected array $resources = [];

    /**
     * Marks the current request as a preview. Called by the preview route.
     *
     * @param  array<string, array{path: string, type: string, attachment?: int|string|null}>  $fields
     */
    public function activate(array $fields, ?Model $record = null, ?string $panel = null, ?Model $tenant = null): void
    {
        $this->isActive = true;
        $this->fields = $fields;
        $this->record = $record;
        $this->panel = $panel;
        $this->tenant = $tenant;

        $this->listenForEntries();
    }

    /**
     * Whether the current request renders a preview.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * The inline-editable fields, keyed by the id of the marker in their value.
     *
     * @return array<string, array{path: string, type: string, attachment?: int|string|null}>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * The other records shown in the preview that can be opened in their own
     * editor, keyed by the id of the marker in their title. Complete once the
     * response has been rendered.
     *
     * @return array<string, array{url: string, previewable: bool}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * Marks the title of a record loaded while rendering the preview, so it
     * can be clicked to edit that record, if the user may edit it. Called for
     * every record loaded once a preview is active.
     */
    public function markEntry(Model $model): void
    {
        if (! $this->isActive || ! $this->isMarkingEntries || ! config('filament-preview.entries.enabled')) {
            return;
        }

        foreach (config('filament-preview.entries.excluded_models') as $excluded) {
            if ($model instanceof $excluded) {
                return;
            }
        }

        // Without its key, such as when only some columns were selected, the record can't be opened.
        if ($model->getKey() === null || $this->record?->is($model)) {
            return;
        }

        $id = PreviewMarker::id('entry:' . $model->getMorphClass() . ':' . $model->getKey());

        // A record is often loaded more than once, such as in a list and in a menu.
        if (! array_key_exists($id, $this->entryCandidates)) {
            $this->entryCandidates[$id] = $this->entryFor($model);
        }

        $candidate = $this->entryCandidates[$id];
        $attribute = $candidate ? $this->titleAttributeOf($model, $candidate['resource']) : null;

        if (! $candidate || ! $attribute) {
            return;
        }

        $this->entries[$id] = $candidate['entry'];

        $title = $model->getAttributes()[$attribute];
        $markedTitle = $title . PreviewMarker::encodeEntry($id);

        // Synced, so the marker never counts as a change if the record is saved.
        $model->setRawAttributes([...$model->getAttributes(), $attribute => $markedTitle], sync: true);

        $this->markedTitles[] = [$model, $attribute, $title, $markedTitle];
    }

    /**
     * The resource of another record and what opens it in its editor, or null
     * when the user may not edit it there.
     *
     * @return array{resource: class-string<\Filament\Resources\Resource>, entry: array{url: string, previewable: bool}}|null
     */
    protected function entryFor(Model $model): ?array
    {
        [$resource, $panel] = $this->resourceFor($model) ?? [null, null];

        if (! $resource || ! $resource::hasPage('edit') || ! $resource::canEdit($model)) {
            return null;
        }

        // A resource whose URL needs more than the record and tenant can't be opened.
        $url = rescue(fn (): string => $resource::getUrl(
            'edit',
            ['record' => $model],
            panel: $panel,
            tenant: $panel === $this->panel ? $this->tenant : null,
        ), report: false);

        if (! $url) {
            return null;
        }

        return [
            'resource' => $resource,
            'entry' => [
                'url' => $url,
                'previewable' => PreviewPage::supports($resource::getPages()['edit']->getPage(), Filament::getPanel($panel)),
            ],
        ];
    }

    /**
     * Whether the title of another record got a marker.
     */
    public function hasMarkedEntries(): bool
    {
        return $this->markedTitles !== [];
    }

    /**
     * Takes the markers off the titles of other records and stops marking them, for a
     * front-end that uses a title as more than text, such as in a route name.
     */
    public function withoutEntries(): void
    {
        foreach ($this->markedTitles as [$model, $attribute, $title, $markedTitle]) {
            if (($model->getAttributes()[$attribute] ?? null) === $markedTitle) {
                $model->setRawAttributes([...$model->getAttributes(), $attribute => $title], sync: true);
            }
        }

        $this->isMarkingEntries = false;
        $this->markedTitles = [];
        $this->entries = [];
    }

    /**
     * @return array{class-string<\Filament\Resources\Resource>, string}|null
     */
    protected function resourceFor(Model $model): ?array
    {
        if (array_key_exists($model::class, $this->resources)) {
            return $this->resources[$model::class];
        }

        // The panel the preview was opened from first, as that is where its tenant applies.
        $panels = Filament::getPanels();
        uasort($panels, fn ($a, $b): int => ($b->getId() === $this->panel) <=> ($a->getId() === $this->panel));

        foreach ($panels as $panel) {
            $resource = $panel->getModelResource($model);

            if ($resource) {
                return $this->resources[$model::class] = [$resource, $panel->getId()];
            }
        }

        return $this->resources[$model::class] = null;
    }

    /**
     * The attribute that holds the record's title as plain text: the record
     * title attribute of its resource, or the first configured one it has.
     * Attributes with a cast or a JSON value, such as translations, don't count.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected function titleAttributeOf(Model $model, string $resource): ?string
    {
        $attributes = $model->getAttributes();

        $candidates = [
            $resource::getRecordTitleAttribute(),
            ...config('filament-preview.entries.title_attributes'),
        ];

        foreach (array_filter($candidates) as $attribute) {
            $value = $attributes[$attribute] ?? null;

            // A marker would break a value the model decodes, such as JSON or an encrypted string.
            if (! is_string($value) || $value === '' || $model->hasCast($attribute) || $this->isJsonStructure($value)) {
                continue;
            }

            return $attribute;
        }

        return null;
    }

    /**
     * A JSON object or list, not a title such as "2025" that happens to be valid JSON.
     */
    protected function isJsonStructure(string $value): bool
    {
        return in_array($value[0], ['{', '['], true) && Str::isJson($value);
    }

    /**
     * Records are marked as they are loaded, once a preview is active.
     */
    protected function listenForEntries(): void
    {
        $events = app('events');

        static::$listeningOn ??= new WeakMap();

        if (isset(static::$listeningOn[$events])) {
            return;
        }

        static::$listeningOn[$events] = true;

        $events->listen('eloquent.retrieved: *', function (string $event, array $payload): void {
            app(static::class)->markEntry($payload[0]);
        });
    }
}
