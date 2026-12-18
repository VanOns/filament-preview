{{-- Split-view preview, added by the plugin to the create and edit pages of a previewable model. --}}
{{-- The key keeps Livewire from replacing the panel when the markup before it changes, such as Filament's action modals. --}}
@php
    $richTools = \VanOns\FilamentPreview\Support\PreviewPage::richTools(\Livewire\Livewire::current());

    $panelConfig = [
        'formatGroups' => array_map(fn (array $group): array => array_keys($group), $richTools),
        'devices' => config('filament-preview.devices'),
        'editorWidth' => config('filament-preview.editor_width'),
        'storeMethod' => \VanOns\FilamentPreview\Support\PreviewPage::STORE_METHOD,
        'entryMethod' => \VanOns\FilamentPreview\Support\PreviewPage::ENTRY_METHOD,
        'addOptionsMethod' => \VanOns\FilamentPreview\Support\PreviewPage::ADD_OPTIONS_METHOD,
        'linkAction' => \VanOns\FilamentPreview\Support\PreviewPage::LINK_ACTION,
        'addItemAction' => \VanOns\FilamentPreview\Support\PreviewPage::ADD_ITEM_ACTION,
        'emptyFieldsFailedMessage' => __('filament-preview::preview.empty_fields_failed'),
    ];
@endphp

<div wire:key="filament-preview-panel" wire:ignore x-data>
    {{-- In the body, out of reach of Livewire: updating the page around it can move it, and a frame that moves loads its page again. --}}
    <template x-teleport="body">
        <div
            x-load
            x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('panel', 'van-ons/filament-preview') }}"
            x-data="filamentPreviewPanel(@js($panelConfig))"
            x-on:toggle-filament-preview.window="toggle()"
            x-on:filament-preview-item-added.window="itemAdded($event.detail.path)"
            x-on:keydown.escape.window="entryUrl && closeEntry()"
        >
            <div x-show="isOpen" x-cloak class="filament-preview-panel">
                {{-- These buttons work in the browser only. A target no request has keeps Filament from disabling them during the refreshes. --}}
                <div class="filament-preview-toolbar">
                    <div class="filament-preview-toolbar-start">
                        <x-filament::button
                            color="gray"
                            size="sm"
                            icon="heroicon-m-x-mark"
                            x-on:click="toggle()"
                            wire:target="filamentPreviewToolbar"
                            class="filament-preview-toolbar-close"
                        >
                            <span class="filament-preview-toolbar-close-label">{{ __('filament-preview::preview.actions.close') }}</span>
                        </x-filament::button>

                        <div role="status" class="filament-preview-status">
                            <span x-show="status === 'loading' || status === 'refreshing'" x-cloak class="filament-preview-status-updating">
                                <x-filament::loading-indicator />
                                <span x-show="status === 'loading'" class="filament-preview-status-label">{{ __('filament-preview::preview.status.loading') }}</span>
                                <span x-show="status === 'refreshing'" class="filament-preview-status-label">{{ __('filament-preview::preview.status.updating') }}</span>
                            </span>

                            <span x-show="status === 'refreshed'" x-cloak x-transition.opacity.duration.300ms class="filament-preview-status-refreshed">
                                <x-filament::icon icon="heroicon-m-check-circle" />
                                <span class="filament-preview-status-label">{{ __('filament-preview::preview.status.refreshed') }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="filament-preview-toolbar-devices" role="group" aria-label="{{ __('filament-preview::preview.devices.label') }}">
                        @foreach (['desktop' => 'heroicon-o-computer-desktop', 'tablet' => 'heroicon-o-device-tablet', 'mobile' => 'heroicon-o-device-phone-mobile', 'responsive' => 'heroicon-o-arrows-pointing-out'] as $device => $icon)
                            <x-filament::icon-button
                                :icon="$icon"
                                color="gray"
                                :label="__('filament-preview::preview.devices.' . $device)"
                                :tooltip="__('filament-preview::preview.devices.' . $device)"
                                x-on:click="setDevice('{{ $device }}')"
                                wire:target="filamentPreviewToolbar"
                                x-bind:class="{ 'filament-preview-toolbar-active': device === '{{ $device }}' }"
                                x-bind:aria-pressed="device === '{{ $device }}'"
                            />
                        @endforeach

                        <span class="filament-preview-toolbar-separator"></span>

                        <x-filament::icon-button
                            icon="heroicon-o-arrow-path"
                            color="gray"
                            :label="__('filament-preview::preview.actions.rotate')"
                            :tooltip="__('filament-preview::preview.actions.rotate')"
                            x-on:click="rotate()"
                            wire:target="filamentPreviewToolbar"
                            x-bind:disabled="device === 'desktop'"
                            x-bind:class="{ 'filament-preview-toolbar-active': isLandscape && ['tablet', 'mobile'].includes(device) }"
                        />

                        <div x-show="device === 'responsive'" x-cloak class="filament-preview-toolbar-size">
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    type="number"
                                    inputmode="numeric"
                                    min="240"
                                    max="3840"
                                    x-model.number="width"
                                    :aria-label="__('filament-preview::preview.devices.width')"
                                />
                            </x-filament::input.wrapper>

                            <span aria-hidden="true">×</span>

                            <x-filament::input.wrapper>
                                <x-filament::input
                                    type="number"
                                    inputmode="numeric"
                                    min="240"
                                    max="3840"
                                    x-model.number="height"
                                    :aria-label="__('filament-preview::preview.devices.height')"
                                />
                            </x-filament::input.wrapper>
                        </div>
                    </div>

                    @if (config('filament-preview.inline_editing.enabled'))
                        {{-- Filament's toggle, bound to the panel: warning when the page broke on the empty fields. --}}
                        @php
                            $toggleClasses = fn (string $color, bool $isOn): string => \Illuminate\Support\Arr::toCssClasses([
                                $isOn ? 'fi-toggle-on' : 'fi-toggle-off',
                                ...\Filament\Support\get_component_color_classes(\Filament\Support\View\Components\ToggleComponent::class, $color),
                            ]);
                        @endphp

                        <label class="filament-preview-toolbar-empty">
                            <button
                                type="button"
                                role="switch"
                                x-on:click="toggleEmptyFields()"
                                x-bind:aria-checked="showsEmptyFields ? 'true' : 'false'"
                                x-bind:class="emptyFieldsFailed ? @js($toggleClasses('warning', true)) : (showsEmptyFields ? @js($toggleClasses('primary', true)) : @js($toggleClasses('gray', false)))"
                                class="fi-toggle"
                            >
                                <div>
                                    <div aria-hidden="true"></div>
                                    <div aria-hidden="true"></div>
                                </div>
                            </button>

                            <span class="filament-preview-toolbar-empty-label">{{ __('filament-preview::preview.actions.empty_fields') }}</span>
                        </label>
                    @endif
                </div>

                <div
                    x-ref="stage"
                    class="filament-preview-stage"
                    x-bind:data-device="device"
                    x-bind:class="{ 'filament-preview-resizing': isResizing }"
                >
                    {{-- Mousedown would take the focus out of the preview, ending the edit. --}}
                    <div
                        x-ref="format"
                        x-show="formatButtons"
                        x-cloak
                        x-bind:style="formatStyle()"
                        x-on:mousedown="$event.target.closest('input') || $event.preventDefault()"
                        class="filament-preview-format"
                        role="toolbar"
                    >
                        <div x-show="! isLinkOpen" class="filament-preview-format-buttons">
                            @foreach ($richTools as $index => $group)
                                <span x-show="showFormatSeparator({{ $index }})" class="filament-preview-toolbar-separator"></span>

                                @foreach ($group as $name => $tool)
                                    <x-filament::icon-button
                                        :icon="$tool->getIcon()"
                                        :icon-alias="$tool->getIconAlias()"
                                        color="gray"
                                        :label="$tool->getLabel()"
                                        :tooltip="$tool->getLabel()"
                                        x-show="formatButtons?.includes('{{ $name }}')"
                                        x-on:click="format('{{ $name }}')"
                                        wire:target="filamentPreviewToolbar"
                                        x-bind:class="{ 'filament-preview-toolbar-active': activeFormats.includes('{{ $name }}') }"
                                    />
                                @endforeach
                            @endforeach
                        </div>

                        <div x-show="isLinkOpen" class="filament-preview-format-link">
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    type="url"
                                    x-ref="linkInput"
                                    x-model="linkUrl"
                                    x-on:keydown.enter.prevent="applyLink()"
                                    x-on:keydown.escape.prevent.stop="cancelLink()"
                                    placeholder="https://"
                                    :aria-label="__('filament-preview::preview.link.url')"
                                />
                            </x-filament::input.wrapper>

                            <x-filament::icon-button
                                icon="heroicon-m-check"
                                color="primary"
                                size="sm"
                                :label="__('filament-preview::preview.link.apply')"
                                :tooltip="__('filament-preview::preview.link.apply')"
                                x-on:click="applyLink()"
                                wire:target="filamentPreviewToolbar"
                            />

                            <x-filament::icon-button
                                icon="heroicon-m-link-slash"
                                color="gray"
                                size="sm"
                                :label="__('filament-preview::preview.link.remove')"
                                :tooltip="__('filament-preview::preview.link.remove')"
                                x-show="linkHref"
                                x-on:click="applyLink('')"
                                wire:target="filamentPreviewToolbar"
                            />

                            <x-filament::icon-button
                                icon="heroicon-m-x-mark"
                                color="gray"
                                size="sm"
                                :label="__('filament-preview::preview.link.cancel')"
                                :tooltip="__('filament-preview::preview.link.cancel')"
                                x-on:click="cancelLink()"
                                wire:target="filamentPreviewToolbar"
                            />
                        </div>
                    </div>

                    {{-- The blocks to choose from for an item added in the preview. --}}
                    <div
                        x-ref="picker"
                        x-show="picker"
                        x-cloak
                        x-bind:style="pickerStyle()"
                        x-on:click.outside="closePicker()"
                        x-on:blur.window="closePicker()"
                        x-on:keydown.escape.prevent.stop="closePicker()"
                        x-on:keydown.down.prevent="$focus.within($refs.picker).wrap().next()"
                        x-on:keydown.up.prevent="$focus.within($refs.picker).wrap().previous()"
                        x-bind:aria-label="picker?.label"
                        class="filament-preview-picker"
                        role="menu"
                    >
                        <div class="filament-preview-picker-heading" x-text="picker?.label"></div>

                        <div class="fi-dropdown-list">
                            <template x-for="block in picker?.blocks ?? []" x-bind:key="block.name">
                                <x-filament::dropdown.list.item
                                    x-on:click="addItem(picker.path, picker.position, block.name)"
                                    wire:target="filamentPreviewToolbar"
                                >
                                    <span class="filament-preview-picker-block">
                                        <span x-show="block.icon" x-html="block.icon" class="filament-preview-picker-icon"></span>
                                        <span x-text="block.label"></span>
                                    </span>
                                </x-filament::dropdown.list.item>
                            </template>
                        </div>
                    </div>

                    {{-- Over the empty frame until the first page shows. --}}
                    <div x-show="status === 'loading'" x-cloak class="filament-preview-stage-loading">
                        <x-filament::loading-indicator />
                    </div>

                    <div class="filament-preview-device" x-bind:style="deviceStyle()">
                        <div class="filament-preview-device-screen">
                            @foreach (['A', 'B'] as $frame)
                                <iframe
                                    x-ref="frame{{ $frame }}"
                                    title="{{ __('filament-preview::preview.frame_title') }}"
                                    class="filament-preview-panel-frame"
                                    x-bind:class="{ 'filament-preview-panel-frame-loading': activeFrame !== '{{ $frame }}' }"
                                    x-bind:style="frameStyle()"
                                    x-on:load="handleFrameLoad('{{ $frame }}')"
                                ></iframe>
                            @endforeach
                        </div>

                        @foreach (['x', 'y', 'xy'] as $axis)
                            <span
                                x-show="device === 'responsive'"
                                x-on:pointerdown.prevent="startResize($event, '{{ $axis }}')"
                                class="filament-preview-handle filament-preview-handle-{{ $axis }}"
                                aria-hidden="true"
                            ></span>
                        @endforeach
                    </div>
                </div>
            </div>

            <div
                x-show="entryUrl"
                x-cloak
                x-transition.opacity
                x-on:click.self="closeEntry()"
                class="filament-preview-entry"
            >
                <div class="filament-preview-entry-dialog">
                    <iframe
                        x-ref="entryFrame"
                        x-bind:src="entryUrl ?? 'about:blank'"
                        x-on:load="handleEntryFrameLoad()"
                        title="{{ __('filament-preview::preview.entry_frame_title') }}"
                        class="filament-preview-entry-frame"
                    ></iframe>
                </div>

                <x-filament::icon-button
                    icon="heroicon-m-x-mark"
                    color="gray"
                    size="lg"
                    :label="__('filament-preview::preview.actions.close_entry')"
                    :tooltip="__('filament-preview::preview.actions.close_entry')"
                    x-on:click="closeEntry()"
                    class="filament-preview-entry-close"
                />
            </div>
        </div>
    </template>
</div>
