<?php

namespace VanOns\FilamentPreview\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Panel;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;

use function Filament\Support\generate_icon_html;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use VanOns\FilamentPreview\Actions\PreviewAction;
use VanOns\FilamentPreview\Contracts\Previewable;
use VanOns\FilamentPreview\FilamentPreviewPlugin;

/**
 * The preview of a create or edit page whose resource model implements
 * {@see Previewable}. The plugin adds it to such pages, so they need no
 * changes; the page calls these methods through Livewire.
 */
class PreviewPage
{
    public const STORE_METHOD = 'filamentPreviewStore';

    public const ENTRY_METHOD = 'filamentPreviewEntry';

    public const ADD_OPTIONS_METHOD = 'filamentPreviewAddOptions';

    public const LINK_ACTION = 'filamentPreviewEditLink';

    public const ADD_ITEM_ACTION = 'filamentPreviewAddItem';

    /**
     * @param  object|class-string  $page
     * @param  Panel|null  $panel  The current panel by default.
     */
    public static function supports(object|string $page, ?Panel $panel = null): bool
    {
        if (! is_a($page, CreateRecord::class, true) && ! is_a($page, EditRecord::class, true)) {
            return false;
        }

        if (! ($panel ?? Filament::getCurrentPanel())?->hasPlugin(FilamentPreviewPlugin::ID)) {
            return false;
        }

        return is_subclass_of($page::getResource()::getModel(), Previewable::class);
    }

    /**
     * Stores the current, unsaved form state for the preview and returns the
     * URL it is shown at.
     *
     * @param  bool  $showsEmptyFields  Shows empty text fields in the preview with their label, to fill them in there.
     */
    public static function store(CreateRecord|EditRecord $page, string $token, bool $showsEmptyFields = false): string
    {
        $isEnabled = config('filament-preview.inline_editing.enabled');

        $previewState = new PreviewState(
            $page->getSchema('form'),
            // A page can decide per field, see InteractsWithPreview.
            method_exists($page, 'isInlineEditable') ? fn (Field $field): bool => (bool) $page->isInlineEditable($field) : null,
            $isEnabled && $showsEmptyFields,
        );

        $fields = $isEnabled ? $previewState->editableFields() : [];
        $images = $isEnabled ? $previewState->editableImages() : [];
        $tenant = Filament::getTenant();

        $state = $previewState->toArray($fields);
        $fields = $previewState->markedFields($fields);

        PreviewStore::put($token, [
            'model' => $page->getModel(),
            'resource' => $page::getResource(),
            'key' => $page->getRecord()?->getKey(),
            'state' => $state,
            // Shared with the front-end as one map: fields by marker id, images by file path and field. A
            // union, as spreading would renumber the ids PHP turns into integers, such as `68698777`.
            'fields' => $fields + $images,
            'panel' => Filament::getCurrentPanel()?->getId(),
            'tenant' => $tenant ? [$tenant::class, $tenant->getKey()] : null,
        ]);

        return route(config('filament-preview.route.name'), ['token' => $token]);
    }

    /**
     * Whether a request to the page that calls a method of the preview can leave the form
     * unrendered. Livewire sends what happens at about the same time in one request: another
     * call, such as one that loads the fields of a block, or a change of a live field may need
     * the form rendered, which skipping would lose. Changes of other fields need nothing.
     */
    public static function canSkipRender(CreateRecord|EditRecord $page): bool
    {
        $payload = Arr::first(
            (array) request()->input('components', []),
            fn (mixed $component): bool => is_array($component)
                && (json_decode((string) ($component['snapshot'] ?? ''), associative: true)['memo']['id'] ?? null) === $page->getId(),
        );

        if (! is_array($payload) || count((array) ($payload['calls'] ?? [])) !== 1) {
            return false;
        }

        $updatedPaths = array_keys((array) ($payload['updates'] ?? []));

        if ($updatedPaths === []) {
            return true;
        }

        foreach ($page->getSchema('form')->getFlatFields(withHidden: true) as $field) {
            if (! $field->isLive()) {
                continue;
            }

            $statePath = (string) $field->getStatePath();

            foreach ($updatedPaths as $updatedPath) {
                if ($updatedPath === $statePath || str_starts_with((string) $updatedPath, "{$statePath}.") || str_starts_with($statePath, "{$updatedPath}.")) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The editor of a record clicked in the preview, or null when it isn't one.
     *
     * @return array{url: string, previewable: bool}|null
     */
    public static function entry(string $token, string $id): ?array
    {
        return PreviewStore::entries($token)[$id] ?? null;
    }

    /**
     * Edits a button or link clicked in the preview: its text, URL and other
     * settings, with the fields of the form itself. Applying puts the values
     * in the form, which saves them with the rest of the record.
     */
    public static function linkAction(): Action
    {
        return Action::make(static::LINK_ACTION)
            ->modalHeading(__('filament-preview::preview.link.heading'))
            ->modalSubmitActionLabel(__('filament-preview::preview.link.apply'))
            ->modalWidth('lg')
            ->schema(fn (array $arguments, CreateRecord|EditRecord $livewire): array => array_values(array_map(
                fn (Field $field): Field => $field->getClone(),
                static::linkFields($livewire, $arguments['path'] ?? null),
            )))
            ->fillForm(fn (array $arguments, CreateRecord|EditRecord $livewire): array => Arr::undot(array_map(
                fn (Field $field): mixed => data_get($livewire, $field->getStatePath()),
                static::linkFields($livewire, $arguments['path'] ?? null),
            )))
            ->action(function (array $data, array $arguments, CreateRecord|EditRecord $livewire): void {
                foreach (static::linkFields($livewire, $arguments['path'] ?? null) as $name => $field) {
                    // Hidden fields, such as the URL of a link to a page, aren't in the data.
                    if (Arr::has($data, $name)) {
                        data_set($livewire, (string) $field->getStatePath(), data_get($data, $name));
                    }
                }
            });
    }

    /**
     * What can be added next to an item clicked in the preview: the label of the add button of its
     * builder or repeater, and the blocks of a builder. Null when nothing can be added there.
     *
     * @return array{label: string, blocks: list<array{name: string, label: string, icon: string|null}>}|null
     */
    public static function addOptions(CreateRecord|EditRecord $page, string $itemPath): ?array
    {
        $container = static::itemContainer($page, $itemPath);

        if (! $container?->isAddable()) {
            return null;
        }

        $blocks = $container instanceof Builder ? array_values(array_map(
            function (Block $block): array {
                $label = $block->getLabel();

                return [
                    'name' => $block->getName(),
                    'label' => strip_tags($label instanceof Htmlable ? $label->toHtml() : $label),
                    'icon' => generate_icon_html($block->getIcon())?->toHtml(),
                ];
            },
            $container->getBlockPickerBlocks(),
        )) : [];

        if ($container instanceof Builder && $blocks === []) {
            return null;
        }

        return ['label' => $container->getAddActionLabel(), 'blocks' => $blocks];
    }

    /**
     * Adds an item to a builder or repeater, before or after an item clicked in the preview,
     * like the add buttons of the builder or repeater in the form do. A modal asks for the
     * fields of the new item first, so the preview has something to show.
     */
    public static function addItemAction(): Action
    {
        return Action::make(static::ADD_ITEM_ACTION)
            ->modal(fn (array $arguments, CreateRecord|EditRecord $livewire): bool => static::newItemComponents($livewire, $arguments) !== [])
            ->modalHeading(function (array $arguments, CreateRecord|EditRecord $livewire): string|Htmlable {
                $container = static::itemContainer($livewire, (string) ($arguments['path'] ?? ''));

                return $container instanceof Builder
                    ? static::addableBlock($container, $arguments)?->getLabel() ?? $container->getAddActionLabel()
                    : $container?->getAddActionLabel() ?? '';
            })
            ->modalSubmitActionLabel(__('filament-forms::components.builder.actions.add.modal.actions.add.label'))
            ->schema(function (array $arguments, CreateRecord|EditRecord $livewire): array {
                $container = static::itemContainer($livewire, (string) ($arguments['path'] ?? ''));
                $components = static::newItemComponents($livewire, $arguments);

                // The modal shows this one item, so its fields load right away rather than deferred.
                // @phpstan-ignore function.alreadyNarrowedType (older Filament 4 versions lack it)
                if ($components instanceof Schema && method_exists($components, 'deferLoading')) {
                    $components->deferLoading(false);
                }

                // Like the item in the form, the group gives a schema of its own the Livewire
                // component, and the fields of a relationship repeater its related model.
                return [
                    Group::make()
                        ->model($container instanceof Repeater && $container->getRelationship() ? $container->getRelatedModel() : null)
                        ->schema($components),
                ];
            })
            ->action(function (array $data, array $arguments, CreateRecord|EditRecord $livewire): void {
                $itemPath = (string) ($arguments['path'] ?? '');
                $container = static::itemContainer($livewire, $itemPath);

                if (! $container?->isAddable()) {
                    return;
                }

                $block = $container instanceof Builder ? static::addableBlock($container, $arguments) : null;

                if ($container instanceof Builder && ! $block) {
                    return;
                }

                $state = $container->getRawState() ?? [];
                $itemKey = Str::afterLast($itemPath, '.');

                if (! array_key_exists($itemKey, $state)) {
                    return;
                }

                $newKey = $container->generateUuid();

                if (! $newKey) {
                    $state[] = [];
                    $newKey = array_key_last($state);
                    unset($state[$newKey]);
                }

                $newItem = $block ? ['type' => $block->getName(), 'data' => $data] : $data;
                $isBefore = ($arguments['position'] ?? null) === 'before';
                $items = [];

                foreach ($state as $key => $item) {
                    if ($isBefore && (string) $key === $itemKey) {
                        $items[$newKey] = $newItem;
                    }

                    $items[$key] = $item;

                    if (! $isBefore && (string) $key === $itemKey) {
                        $items[$newKey] = $newItem;
                    }
                }

                $container->rawState($items);
                $container->getChildSchema($newKey)->fill(filled($data) ? $data : null);
                $container->collapsed(false, shouldMakeComponentCollapsible: false);
                $container->callAfterStateUpdated();

                // The editor opens the new item in the form and scrolls the preview to it.
                $livewire->dispatch('filament-preview-item-added', path: "{$container->getStatePath()}.{$newKey}");
            });
    }

    /**
     * The block an item added in the preview gets, when its builder allows adding it.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected static function addableBlock(Builder $builder, array $arguments): ?Block
    {
        $name = (string) ($arguments['block'] ?? '');

        return Arr::first($builder->getBlockPickerBlocks(), fn (Block $block): bool => $block->getName() === $name);
    }

    /**
     * The fields of an item added in the preview: those of its block, or those of an item of its
     * repeater. Copies, so the modal leaves the form alone.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<Component|Action|ActionGroup|string|Htmlable>|Schema
     */
    protected static function newItemComponents(CreateRecord|EditRecord $page, array $arguments): array|Schema
    {
        $container = static::itemContainer($page, (string) ($arguments['path'] ?? ''));

        if ($container instanceof Builder) {
            return static::addableBlock($container, $arguments)?->getClone()->getDefaultChildComponents() ?? [];
        }

        if ($container?->isSimple()) {
            return array_filter([$container->getSimpleField()?->getClone()]);
        }

        return $container?->getClone()->getDefaultChildComponents() ?? [];
    }

    /**
     * The tools of the rich editor the preview can apply, grouped like its
     * toolbar, with their icons and labels. Empty when they can't be resolved.
     *
     * @return array<int, array<string, RichEditorTool>>
     */
    public static function richTools(?object $page): array
    {
        if (! $page instanceof CreateRecord && ! $page instanceof EditRecord) {
            return [];
        }

        $tools = rescue(
            fn (): array => RichEditor::make('filamentPreviewToolbar')->container(Schema::make($page))->getTools(),
            [],
            report: false,
        );

        return array_map(
            fn (array $group): array => array_filter(array_combine($group, array_map(fn (string $name) => $tools[$name] ?? null, $group))),
            PreviewState::RICH_TOOLBAR,
        );
    }

    /**
     * Whether the page already shows a {@see PreviewAction} of its own.
     */
    public static function hasPreviewAction(?object $page): bool
    {
        if (! $page || ! method_exists($page, 'getCachedHeaderActions')) {
            return false;
        }

        foreach ($page->getCachedHeaderActions() as $action) {
            $actions = $action instanceof ActionGroup ? $action->getFlatActions() : [$action];

            foreach ($actions as $flatAction) {
                if ($flatAction instanceof PreviewAction) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The builder or repeater of an item, by the state path of the item. Hidden ones can't be added to.
     */
    protected static function itemContainer(CreateRecord|EditRecord $page, string $itemPath): Builder|Repeater|null
    {
        $containerPath = Str::beforeLast($itemPath, '.');

        foreach ($page->getSchema('form')->getFlatComponents(withActions: false) as $component) {
            if (($component instanceof Builder || $component instanceof Repeater) && $component->getStatePath() === $containerPath) {
                return $component;
            }
        }

        return null;
    }

    /**
     * @return array<string, Field>
     */
    protected static function linkFields(CreateRecord|EditRecord $page, mixed $labelPath): array
    {
        $fields = $page->getSchema('form')->getFlatFields(withHidden: true);

        foreach ($fields as $field) {
            if ($field->getStatePath() === $labelPath) {
                return PreviewState::linkFields($fields, $field);
            }
        }

        return [];
    }
}
