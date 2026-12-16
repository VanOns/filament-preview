<?php

namespace VanOns\FilamentPreview\Support;

use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Turns the current, unsaved state of a Filament form into the state a
 * previewed model is filled with, and marks the text fields and images that
 * can be edited inline in the preview.
 */
class PreviewState
{
    /**
     * The image field of van-ons/filament-attachment-library, optional.
     */
    public const ATTACHMENT_FIELD = 'VanOns\\FilamentAttachmentLibrary\\Forms\\Components\\AttachmentField';

    /**
     * The rich editor buttons the preview can apply to text it edits inline,
     * grouped like the toolbar of the rich editor.
     */
    public const RICH_TOOLBAR = [
        ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
        ['h1', 'h2', 'h3', 'paragraph'],
        ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
        ['blockquote', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule'],
        ['clearFormatting'],
        ['undo', 'redo'],
    ];

    /**
     * The ids of the fields {@see toArray()} put a marker in, and whether the
     * value was a rich-text document, which has a marker in each of its texts.
     *
     * @var array<int|string, bool>
     */
    protected array $markedIds = [];

    /**
     * The ids of the fields {@see toArray()} filled with a placeholder.
     *
     * @var array<int|string, true>
     */
    protected array $emptyIds = [];

    /**
     * What {@see toArray()} fills an empty field with, by field id.
     *
     * @var array<int|string, string|array<string, mixed>>
     */
    protected array $placeholders = [];

    /**
     * Empty URLs of buttons and links {@see toArray()} fills, by state path, as
     * a front-end often leaves out a button without one.
     *
     * @var array<string, string>
     */
    protected array $linkPlaceholders = [];

    /**
     * @var array<string, array{path: string, label: string, addable: bool, addLabel: string}>|null
     */
    protected ?array $items = null;

    /**
     * The name of the field of each simple repeater, by the state path of the repeater.
     *
     * @var array<string, string|null>|null
     */
    protected ?array $simpleRepeaters = null;

    /**
     * @param  (Closure(Field): bool)|null  $isInlineEditable  Decides per field whether it can be edited inline.
     * @param  bool  $showsEmptyFields  Fills empty text fields with their label, so the preview shows where they go.
     */
    public function __construct(
        protected Schema $form,
        protected ?Closure $isInlineEditable = null,
        protected bool $showsEmptyFields = false,
    ) {
    }

    /**
     * The dehydrated form state, without running validation so incomplete
     * drafts can be previewed too. Relationship fields aren't dehydrated, so
     * they are taken from the raw state, with the items of relationship
     * repeaters dehydrated one by one. Only the values of fields the user can
     * change count, see {@see onlyEditableFields()}.
     *
     * @param  array<string, array{path: string, type: string}>  $editableFields  Fields to append a marker to.
     * @return array<string, mixed>
     */
    public function toArray(array $editableFields = []): array
    {
        $rawState = $this->rawState();

        $state = $this->onlyEditableFields($this->form, [
            ...$rawState,
            ...$this->form->getStateSnapshot(),
        ]);

        foreach ($this->relationshipRepeaters() as $repeater) {
            $path = $this->toPreviewStatePath($rawState, $state, $repeater->getStatePath());

            // Left out, so the record keeps its saved items.
            if (! static::isEditable($repeater)) {
                Arr::forget($state, implode('.', $path));

                continue;
            }

            $items = array_values(array_map(
                fn (Schema $item): array => $this->onlyEditableFields($item, $item->getStateSnapshot()),
                $repeater->getItems(),
            ));

            data_set($state, $path, $items);
        }

        return $this->markEditableValues($this->withoutUploads($state), $rawState, $editableFields);
    }

    /**
     * Leaves out the values of fields that are hidden or can't be changed, and
     * of keys no field has, at every level: the browser can set any of those,
     * such as a column the form doesn't show, which the previewed model would
     * be filled with.
     *
     * @param  array<array-key, mixed>  $state  The state of the schema, keyed from its own state path.
     * @return array<array-key, mixed>
     */
    protected function onlyEditableFields(Schema $schema, array $state): array
    {
        $fields = collect($this->allFields($schema))
            ->filter(fn (Field $field): bool => static::isEditable($field))
            ->mapWithKeys(fn (Field $field): array => [$this->relativeStatePath($schema, $field) => $field]);

        $containers = $fields->filter(fn (Field $field): bool => $field instanceof Builder || $field instanceof Repeater);
        // PHP turns numeric keys into integers, while paths hold strings.
        $positions = $containers->map(fn (Builder|Repeater $field): array => array_flip(array_map('strval', array_keys(Arr::wrap($field->getRawState())))))->all();
        $paths = $fields->keys()->map(fn (string $path): string => $this->toStateKeys($path, $positions, $state))->all();

        // The items of a builder or repeater are kept whatever fields they have, such as a block without any.
        foreach ($containers as $path => $field) {
            $path = $this->toStateKeys($path, $positions, $state);

            foreach (array_keys(Arr::wrap(data_get($state, $path))) as $key) {
                $paths[] = "{$path}.{$key}";

                if ($field instanceof Builder) {
                    $paths[] = "{$path}.{$key}.type";
                    $paths[] = "{$path}.{$key}.data";
                }
            }
        }

        return $this->onlyPaths($state, $paths);
    }

    /**
     * All fields of a schema, hidden ones included. Unlike getFlatFields(),
     * keeps every field when several share a state path.
     *
     * @return list<Field>
     */
    protected function allFields(Schema $schema): array
    {
        $fields = [];

        foreach ($schema->getComponents(withActions: false, withHidden: true) as $component) {
            if ($component instanceof Field) {
                $fields[] = $component;
            }

            foreach ($component->getChildSchemas(withHidden: true) as $childSchema) {
                array_push($fields, ...$this->allFields($childSchema));
            }
        }

        return $fields;
    }

    /**
     * A field path with the item keys of builders and repeaters swapped for
     * their position where the state holds their items as a list, see
     * {@see toPreviewStatePath()}.
     *
     * @param  array<string, array<string, int>>  $positions  The position of each item key, by builder or repeater path.
     * @param  array<array-key, mixed>  $state
     */
    protected function toStateKeys(string $path, array $positions, array $state): string
    {
        $segments = explode('.', $path);
        $items = $state;
        $statePath = [];

        foreach ($segments as $index => $segment) {
            $containerPath = implode('.', array_slice($segments, 0, $index));

            if (isset($positions[$containerPath][$segment]) && is_array($items) && array_is_list($items)) {
                $segment = (string) $positions[$containerPath][$segment];
            }

            $statePath[] = $segment;
            $items = is_array($items) ? ($items[$segment] ?? null) : null;
        }

        return implode('.', $statePath);
    }

    /**
     * The keys of a state that are in the paths, or hold one of them. A key in
     * the paths that holds none of them, such as a select with several
     * options, keeps its whole value.
     *
     * @param  array<array-key, mixed>  $state
     * @param  array<int, string>  $paths
     * @return array<array-key, mixed>
     */
    protected function onlyPaths(array $state, array $paths): array
    {
        $ancestors = [];

        foreach ($paths as $path) {
            $segments = explode('.', $path);

            for ($length = count($segments) - 1; $length > 0; $length--) {
                $ancestors[implode('.', array_slice($segments, 0, $length))] = true;
            }
        }

        return $this->onlyKeys($state, array_flip($paths), $ancestors);
    }

    /**
     * @param  array<array-key, mixed>  $state
     * @param  array<string, int>  $paths
     * @param  array<string, true>  $ancestors  The paths that hold one of the paths.
     * @return array<array-key, mixed>
     */
    protected function onlyKeys(array $state, array $paths, array $ancestors, string $prefix = ''): array
    {
        $kept = [];

        foreach ($state as $key => $value) {
            $path = "{$prefix}{$key}";

            if (isset($ancestors[$path]) && is_array($value)) {
                $kept[$key] = $this->onlyKeys($value, $paths, $ancestors, "{$path}.");
            } elseif (isset($paths[$path])) {
                $kept[$key] = $value;
            }
        }

        return $kept;
    }

    /**
     * Whether Filament would save the value of a field: it is dehydrated, or
     * saved through a relationship; it is enabled, or disabled but still
     * dehydrated, such as a generated slug; and it is shown, or hidden but
     * still dehydrated, such as a type set in afterStateUpdated(). The last
     * two go for every component it is in too, such as a repeater or a
     * section.
     */
    public static function isEditable(Field $field): bool
    {
        if (! $field->isDehydrated() && ! static::savesRelationships($field)) {
            return false;
        }

        for ($component = $field; $component !== null; $component = $component->getContainer()->getParentComponent()) {
            if ($component->isDisabled() && ! $component->isDehydrated()) {
                return false;
            }

            if ($component->isHiddenAndNotDehydratedWhenHidden() || $component->getContainer()->isHiddenAndNotDehydratedWhenHidden()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a field saves its value through a relationship rather than
     * dehydrating it, such as a select or repeater with relationship() or a
     * media upload. A rich editor only saves its file attachments that way.
     * Filament has no getter for the callback, so it is read directly.
     */
    protected static function savesRelationships(Field $field): bool
    {
        if (method_exists($field, 'getRelationshipName')) {
            return filled($field->getRelationshipName());
        }

        if ($field instanceof RichEditor) {
            return false;
        }

        // @phpstan-ignore function.alreadyNarrowedType (guards against Filament renaming the property)
        return (fn (): bool => property_exists($this, 'saveRelationshipsUsing') && $this->saveRelationshipsUsing !== null)->call($field);
    }

    /**
     * The state path of a field within a schema, such as `title` for `data.title`.
     */
    protected function relativeStatePath(Schema $schema, Field $field): string
    {
        $schemaStatePath = $schema->getStatePath();
        $statePath = (string) $field->getStatePath();

        return filled($schemaStatePath) ? Str::after($statePath, $schemaStatePath . '.') : $statePath;
    }

    /**
     * Leaves out files that are uploaded but not saved yet, which can't be
     * stored. The record keeps showing its saved files instead.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<array-key, mixed>
     */
    protected function withoutUploads(array $state): array
    {
        foreach ($state as $key => $value) {
            if ($value instanceof TemporaryUploadedFile) {
                unset($state[$key]);
            } elseif (is_array($value)) {
                $state[$key] = $this->withoutUploads($value);
            }
        }

        return $state;
    }

    /**
     * The fields of {@see editableFields()} that {@see toArray()} marked. A
     * value without text has no marker and can't be clicked. Rich text stored
     * as a document is flagged, so the front-end edits all of its texts, and
     * so is a field that shows a placeholder.
     *
     * @param  array<string, array{path: string, type: string}>  $editableFields
     * @return array<string, array{path: string, type: string, document?: true, empty?: true}>
     */
    public function markedFields(array $editableFields): array
    {
        $fields = array_intersect_key($editableFields, $this->markedIds);

        foreach ($fields as $id => $field) {
            if ($this->markedIds[$id]) {
                $fields[$id]['document'] = true;
            }

            if (isset($this->emptyIds[$id])) {
                $fields[$id]['empty'] = true;
            }
        }

        return $fields;
    }

    /**
     * Text fields that can be edited by clicking their text in the preview,
     * keyed by {@see PreviewMarker::id()}.
     *
     * @return array<string, array{path: string, type: string}>
     */
    public function editableFields(): array
    {
        $fields = [];
        $allFields = $this->form->getFlatFields(withHidden: true);

        foreach ($this->form->getFlatFields() as $field) {
            $statePath = $field->getStatePath();

            if (
                (! $this->showsEmptyFields && blank(data_get($this->form->getLivewire(), $statePath)))
                || static::isImageField($field)
                || ! $this->isInlineEditable($field)
            ) {
                continue;
            }

            if ($this->showsEmptyFields && static::isEmpty(data_get($this->form->getLivewire(), $statePath))) {
                $this->placeholders[PreviewMarker::id($statePath)] = static::placeholder($field);
            }

            $linkFields = static::linkFields($allFields, $field);

            if ($this->showsEmptyFields) {
                $this->addLinkPlaceholders($linkFields);
            }

            $fields[PreviewMarker::id($statePath)] = [
                'path' => $statePath,
                'type' => match (true) {
                    $field instanceof RichEditor => 'rich',
                    $field instanceof Textarea => 'multiline',
                    default => 'text',
                },
                ...($linkFields === [] ? [] : ['link' => true]),
                ...($field instanceof RichEditor ? ['toolbar' => static::richToolbar($field)] : []),
                ...$this->itemsOf((string) $statePath),
            ];
        }

        return $fields;
    }

    /**
     * The fields of the button or link a text field is the label of: the
     * fields next to it that share its name prefix, such as `primary_label`
     * and `primary_url`, `button.label` and `button.url`, or the fields of
     * the repeater item of a `label` that aren't part of another button,
     * such as `secondary_label` and `secondary_url`. Empty when none of them
     * holds a URL, a link or a page.
     *
     * @param  array<Field>  $allFields  All fields of the form, hidden ones too.
     * @return array<string, Field> Keyed by their name.
     */
    public static function linkFields(array $allFields, Field $label): array
    {
        $name = $label->getName();
        $statePath = $label->getStatePath();

        if (! str_ends_with($statePath, ".{$name}")) {
            return [];
        }

        $parentPath = substr($statePath, 0, -strlen(".{$name}"));
        $prefix = (string) preg_replace('/[^._]+$/', '', $name);
        $fields = [];

        foreach ($allFields as $field) {
            $fieldName = $field->getName();

            // Only fields of the same item, not those of a repeater nested in it. Without a
            // prefix, dotted names belong to a group of their own, such as `seo.*`.
            $isInGroup = str_starts_with($fieldName, $prefix) && ($prefix !== '' || ! str_contains($fieldName, '.'));

            if ($field->getStatePath() === "{$parentPath}.{$fieldName}" && $isInGroup) {
                $fields[$fieldName] = $field;
            }
        }

        if ($prefix === '') {
            // Fields of other labelled buttons next to it, such as `secondary_*` next to `secondary_label`.
            $otherButtons = collect($fields)->keys()
                ->filter(fn (string $fieldName): bool => preg_match('/^(.+[._])(label|title|text|name)$/', $fieldName) === 1)
                ->map(fn (string $fieldName): string => (string) preg_replace('/[^._]+$/', '', $fieldName));

            $fields = array_filter(
                $fields,
                fn (string $fieldName): bool => ! $otherButtons->contains(fn (string $otherPrefix): bool => str_starts_with($fieldName, $otherPrefix)),
                ARRAY_FILTER_USE_KEY,
            );
        }

        $hasLink = collect($fields)->keys()->contains(
            fn (string $fieldName): bool => $fieldName !== $name
                && preg_match('/(^|[._])(url|link|href|page|page_id|link_type)$/i', $fieldName) === 1,
        );

        return $hasLink ? $fields : [];
    }

    /**
     * Images that can be changed by clicking them in the preview, keyed by the
     * path of their file and the field. A URL can't carry a marker, so the
     * preview finds an image by the file path in its URL instead, and tells
     * fields that show the same file apart by the item the image is in.
     *
     * @return array<string, array{path: string, type: string, file: string, attachment: int|string|null}>
     */
    public function editableImages(): array
    {
        $images = [];

        foreach ($this->form->getFlatFields() as $field) {
            if (! static::isImageField($field) || ! $this->isInlineEditable($field) || ! method_exists($field, 'getAttachments')) {
                continue;
            }

            $statePath = (string) $field->getStatePath();

            foreach ($field->getAttachments() as $attachment) {
                $filePath = data_get($attachment, 'attachment.full_path');

                if (is_string($filePath) && filled($filePath)) {
                    $images[$filePath . '#' . PreviewMarker::id($statePath)] = [
                        'path' => $statePath,
                        'type' => 'image',
                        'file' => $filePath,
                        'attachment' => data_get($attachment, 'id'),
                        ...$this->itemsOf($statePath),
                    ];
                }
            }
        }

        return $images;
    }

    /**
     * The items of the builders and repeaters in the form, such as the blocks of a page and the
     * questions of a FAQ, keyed by state path, outermost first.
     *
     * @return array<string, array{path: string, label: string, addable: bool, addLabel: string}>
     */
    public function items(): array
    {
        if ($this->items !== null) {
            return $this->items;
        }

        $containers = array_filter(
            $this->form->getFlatComponents(withActions: false, withHidden: true),
            fn (Component $component): bool => $component instanceof Builder || $component instanceof Repeater,
        );

        usort($containers, fn (Builder|Repeater $a, Builder|Repeater $b): int => substr_count((string) $a->getStatePath(), '.') <=> substr_count((string) $b->getStatePath(), '.'));

        $items = [];

        foreach ($containers as $container) {
            $path = (string) $container->getStatePath();
            $state = data_get($this->form->getLivewire(), $path);

            if (! is_array($state)) {
                continue;
            }

            $isAddable = $container->isAddable()
                && ! $container->isHidden()
                && ($container instanceof Repeater || $container->getBlockPickerBlocks() !== []);

            foreach (array_keys($state) as $index => $key) {
                $items["{$path}.{$key}"] = [
                    'path' => "{$path}.{$key}",
                    'label' => $this->itemLabel($container, $state[$key], (string) $key, $index),
                    'addable' => $isAddable,
                    'addLabel' => $container->getAddActionLabel(),
                ];
            }
        }

        return $this->items = $items;
    }

    /**
     * The label of an item as its builder or repeater shows it, empty when it has none.
     */
    protected function itemLabel(Builder|Repeater $container, mixed $item, string $key, int $index): string
    {
        if ($container instanceof Builder) {
            $block = is_array($item) ? $container->getBlock((string) ($item['type'] ?? '')) : null;
            $label = $block ? rescue(fn () => $block->getLabel($item['data'] ?? [], $key, $index), $block->getName(), report: false) : null;
        } else {
            $label = rescue(fn () => $container->getItemLabel($key, $index), report: false);
        }

        return strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label);
    }

    /**
     * The items a field belongs to, outermost first, see {@see items()}.
     *
     * @return array{items?: list<array{path: string, label: string, addable: bool, addLabel: string}>}
     */
    protected function itemsOf(string $statePath): array
    {
        $items = array_values(array_filter(
            $this->items(),
            fn (array $item): bool => str_starts_with($statePath, "{$item['path']}."),
        ));

        return $items === [] ? [] : ['items' => $items];
    }

    /**
     * The buttons of a rich editor's toolbar the preview can apply.
     *
     * @return array<int, string>
     */
    public static function richToolbar(RichEditor $field): array
    {
        $buttons = [];

        foreach ($field->getToolbarButtons() as $group) {
            foreach ($group as $button) {
                array_push($buttons, ...($button instanceof ToolbarButtonGroup ? $button->getButtons() : [$button]));
            }
        }

        return array_values(array_intersect(Arr::flatten(static::RICH_TOOLBAR), $buttons));
    }

    /**
     * Image fields of the attachment library, when that is installed.
     */
    public static function isImageField(Field $field): bool
    {
        return is_a($field, static::ATTACHMENT_FIELD) && ! $field->isDisabled();
    }

    /**
     * Only fields shown as text on the front-end qualify: a marker in a value
     * used as a slug, URL, number or JSON would break that value.
     */
    public static function isTextField(Field $field): bool
    {
        if ($field->isDisabled()) {
            return false;
        }

        $isText = $field instanceof RichEditor
            || $field instanceof Textarea
            || ($field instanceof TextInput && $field->getType() === 'text' && ! $field->isNumeric());

        if (! $isText) {
            return false;
        }

        return ! Str::is(
            config('filament-preview.inline_editing.excluded_fields', []),
            Str::afterLast($field->getName(), '.'),
        );
    }

    protected function isInlineEditable(Field $field): bool
    {
        return $this->isInlineEditable
            ? (bool) ($this->isInlineEditable)($field)
            : static::isTextField($field) || static::isImageField($field);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rawState(): array
    {
        $rawState = $this->form->getRawState();

        return $rawState instanceof Arrayable ? $rawState->toArray() : $rawState;
    }

    /**
     * Relationship repeaters, outermost first, so a nested repeater is added to
     * an item that already exists in the state.
     *
     * @return array<int, Repeater>
     */
    protected function relationshipRepeaters(): array
    {
        $repeaters = array_filter(
            $this->form->getFlatComponents(withActions: false, withHidden: true),
            fn (Component $component): bool => $component instanceof Repeater && filled($component->getRelationshipName()),
        );

        usort($repeaters, fn (Repeater $a, Repeater $b): int => substr_count($a->getStatePath(), '.') <=> substr_count($b->getStatePath(), '.'));

        return $repeaters;
    }

    /**
     * Appends a marker to every inline-editable value. Rich text stored as HTML
     * gets one after its HTML, so it ends up directly inside the element the
     * text renders in. Rich text stored as a document, such as a rich editor
     * with `json()`, gets one in each of its texts.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $rawState
     * @param  array<string, array{path: string, type: string}>  $editableFields
     * @return array<string, mixed>
     */
    protected function markEditableValues(array $state, array $rawState, array $editableFields): array
    {
        $this->markedIds = [];
        $this->emptyIds = [];

        foreach ($editableFields as $id => $field) {
            $path = $this->toPreviewStatePath($rawState, $state, $field['path']);

            // The items of a simple repeater are the values of its field themselves.
            if ($this->isSimpleRepeaterField($field['path'])) {
                array_pop($path);
            }

            $value = data_get($state, $path);

            if (isset($this->placeholders[$id]) && $this->canFill($state, $path)) {
                $value = $this->placeholders[$id];
                $this->emptyIds[$id] = true;
            }

            $marker = PreviewMarker::encode((string) $id);

            if (is_string($value) && filled($value)) {
                data_set($state, $path, $value . $marker);
                $this->markedIds[$id] = false;
            } elseif (is_array($value) && ($value['type'] ?? null) === 'doc') {
                $count = 0;
                $document = $this->markDocument($value, $marker, $count);

                if ($count > 0) {
                    data_set($state, $path, $document);
                    $this->markedIds[$id] = true;
                }
            }
        }

        foreach ($this->linkPlaceholders as $statePath => $url) {
            $path = $this->toPreviewStatePath($rawState, $state, $statePath);

            if ($this->canFill($state, $path)) {
                data_set($state, $path, $url);
            }
        }

        return $state;
    }

    /**
     * Whether the value at a path is empty and can be filled. Not where the
     * state has another shape than the form, which a value would break.
     *
     * @param  array<string, mixed>  $state
     * @param  array<int, int|string>  $path
     */
    protected function canFill(array $state, array $path): bool
    {
        return static::isEmpty(data_get($state, $path)) && is_array(data_get($state, array_slice($path, 0, -1)));
    }

    /**
     * Fills the empty URLs of a button or link, so it is shown with the label of
     * its text. Only fields that hold a URL as text, not a page or a record.
     *
     * @param  array<string, Field>  $linkFields  See {@see linkFields()}.
     */
    protected function addLinkPlaceholders(array $linkFields): void
    {
        foreach ($linkFields as $name => $field) {
            $statePath = (string) $field->getStatePath();

            if (
                preg_match('/(^|[._])(url|href|link)$/i', $name) === 1
                && ($field instanceof TextInput || $field instanceof Select || $field instanceof Hidden)
                && static::isEmpty(data_get($this->form->getLivewire(), $statePath))
            ) {
                $this->linkPlaceholders[$statePath] = '#';
            }
        }
    }

    /**
     * Whether a field is that of a simple repeater, whose items are the values of
     * the field rather than arrays of fields.
     */
    protected function isSimpleRepeaterField(string $statePath): bool
    {
        $this->simpleRepeaters ??= collect($this->form->getFlatComponents(withActions: false, withHidden: true))
            ->filter(fn (Component $component): bool => $component instanceof Repeater && $component->isSimple())
            ->mapWithKeys(fn (Repeater $repeater): array => [(string) $repeater->getStatePath() => $repeater->getSimpleField()?->getName()])
            ->all();

        $repeaterPath = Str::beforeLast(Str::beforeLast($statePath, '.'), '.');

        return isset($this->simpleRepeaters[$repeaterPath])
            && $this->simpleRepeaters[$repeaterPath] === Str::afterLast($statePath, '.');
    }

    /**
     * The label of a field, in the format of its value: an empty field shows
     * it in the preview instead, so it can be filled in where it goes.
     *
     * @return string|array<string, mixed>
     */
    protected static function placeholder(Field $field): string|array
    {
        $label = $field->getLabel();
        $text = trim(strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label));
        $text = $text === '' ? Str::headline(Str::afterLast($field->getName(), '.')) : $text;

        if (! $field instanceof RichEditor) {
            return $text;
        }

        return $field->isJson()
            ? ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]
            : '<p>' . e($text) . '</p>';
    }

    /**
     * Whether a value shows no text, such as a rich editor with an empty paragraph.
     */
    protected static function isEmpty(mixed $value): bool
    {
        if (is_array($value)) {
            return ($value['type'] ?? null) === 'doc' && collect($value['content'] ?? [])->every(
                fn (mixed $node): bool => is_array($node) && ($node['type'] ?? null) === 'paragraph' && empty($node['content']),
            );
        }

        return $value === null || (is_string($value) && blank(preg_replace('/<\/?p>|<br\s*\/?>/i', '', $value)));
    }

    /**
     * Appends a marker to every text of a rich-text document.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function markDocument(array $node, string $marker, int &$count): array
    {
        if (($node['type'] ?? null) === 'text' && is_string($node['text'] ?? null) && $node['text'] !== '') {
            $node['text'] .= $marker;
            $count++;
        }

        if (is_array($node['content'] ?? null)) {
            foreach ($node['content'] as $index => $child) {
                if (is_array($child)) {
                    $node['content'][$index] = $this->markDocument($child, $marker, $count);
                }
            }
        }

        return $node;
    }

    /**
     * Repeaters are keyed by item key in the form but are lists in the preview
     * state, so item keys are swapped for their position.
     *
     * @param  array<string, mixed>  $rawState
     * @param  array<string, mixed>  $state
     * @return array<int, int|string>
     */
    protected function toPreviewStatePath(array $rawState, array $state, string $statePath): array
    {
        $formStatePath = $this->form->getStatePath();

        if (filled($formStatePath)) {
            $statePath = Str::after($statePath, $formStatePath . '.');
        }

        $raw = $rawState;
        $preview = $state;
        $segments = [];

        foreach (explode('.', $statePath) as $segment) {
            $isRepeaterItem = is_array($raw) && ! array_is_list($raw) && is_array($preview) && array_is_list($preview);
            // PHP turns numeric keys into integers, while the path holds strings.
            $position = $isRepeaterItem ? array_search($segment, array_map('strval', array_keys($raw)), true) : false;
            $previewSegment = $position === false ? $segment : $position;

            $segments[] = $previewSegment;
            $raw = $raw[$segment] ?? null;
            $preview = $preview[$previewSegment] ?? null;
        }

        return $segments;
    }
}
