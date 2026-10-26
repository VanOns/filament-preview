<?php

namespace VanOns\FilamentPreview\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Panel;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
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

    public const LINK_ACTION = 'editPreviewLink';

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
     */
    public static function store(CreateRecord|EditRecord $page, string $token): string
    {
        $previewState = new PreviewState(
            $page->getSchema('form'),
            fn (Field $field): bool => static::isInlineEditable($page, $field),
        );

        $isEnabled = config('filament-preview.inline_editing.enabled');
        $fields = $isEnabled ? $previewState->editableFields() : [];
        $images = $isEnabled ? $previewState->editableImages() : [];
        $tenant = Filament::getTenant();

        $state = $previewState->toArray($fields);
        $fields = $previewState->markedFields($fields);

        PreviewStore::put($token, [
            'model' => $page->getModel(),
            'key' => $page->getRecord()?->getKey(),
            'state' => $state,
            // Shared with the front-end as one map: fields by marker id, images by file path. A
            // union, as spreading would renumber the ids PHP turns into integers, such as `68698777`.
            'fields' => $fields + $images,
            'panel' => Filament::getCurrentPanel()?->getId(),
            'tenant' => $tenant ? [$tenant::class, $tenant->getKey()] : null,
        ]);

        return route(config('filament-preview.route.name'), ['token' => $token]);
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

    /**
     * A page can decide per field by defining `isInlineEditable(Field $field): bool`,
     * see {@see \VanOns\FilamentPreview\Traits\InteractsWithPreview}.
     */
    protected static function isInlineEditable(object $page, Field $field): bool
    {
        if (method_exists($page, 'isInlineEditable')) {
            return (bool) $page->isInlineEditable($field);
        }

        return PreviewState::isTextField($field) || PreviewState::isImageField($field);
    }
}
