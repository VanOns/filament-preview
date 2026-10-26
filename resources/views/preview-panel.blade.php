{{-- Split-view preview, added by the plugin to the create and edit pages of a previewable model. --}}
{{-- The key keeps Livewire from replacing the panel when the markup before it changes, such as Filament's action modals. --}}
<div
    wire:key="filament-preview-panel"
    wire:ignore
    x-data="{
        isOpen: false,
        isEditingInline: false,
        activeFieldPath: null,
        removeMorphHooks: [],
        refreshTimeout: null,
        removeMessageListener: null,
        entryUrl: null,
        // The device the preview is shown on, remembered across pages.
        device: 'desktop',
        isLandscape: false,
        stageWidth: 0,
        stageHeight: 0,
        // Names the stored preview. It is scoped to the user, so the browser can choose it.
        token: [...crypto.getRandomValues(new Uint8Array(20))].map((byte) => byte.toString(16).padStart(2, '0')).join(''),

        init() {
            try {
                ({ device: this.device = 'desktop', isLandscape: this.isLandscape = false } = JSON.parse(localStorage.getItem('filament-preview-device')) ?? {});
            } catch {}

            this.$watch('device', () => this.rememberDevice());
            this.$watch('isLandscape', () => this.rememberDevice());

            // A device that doesn't fit is scaled down, so track the room there is.
            new ResizeObserver(([entry]) => {
                this.stageWidth = entry.contentRect.width;
                this.stageHeight = entry.contentRect.height;
            }).observe(this.$refs.stage);

            const scheduleRefresh = () => {
                if (! this.isOpen || this.isEditingInline) {
                    return;
                }

                clearTimeout(this.refreshTimeout);
                this.refreshTimeout = setTimeout(() => this.refresh(), 400);
            };

            // Watching the form state catches every change, including fields that
            // update it without DOM events (searchable selects, tags) and server
            // round-trips. The watcher also fires when a response re-sets equal
            // data, so only an actual difference triggers a refresh.
            let lastFormState = JSON.stringify(this.$wire.data);

            this.$wire.$watch('data', () => {
                const formState = JSON.stringify(this.$wire.data);

                if (formState !== lastFormState) {
                    lastFormState = formState;
                    scheduleRefresh();
                }
            });

            const handleMessage = (event) => {
                if (event.origin !== window.location.origin) {
                    return;
                }

                if (event.source === this.$refs.entryFrame.contentWindow) {
                    if (event.data?.type === 'filament-preview:close-entry') {
                        this.closeEntry();
                    }

                    return;
                }

                if (event.source !== this.$refs.frame.contentWindow) {
                    return;
                }

                const { type, path, value, id, attachment } = event.data ?? {};

                // The preview may only write form state.
                if (path !== undefined && (typeof path !== 'string' || ! path.startsWith('data.'))) {
                    return;
                }

                if (type === 'filament-preview:edit-start') {
                    // Reloading would replace the text while it is being typed.
                    this.isEditingInline = true;
                    clearTimeout(this.refreshTimeout);
                } else if (type === 'filament-preview:input') {
                    this.$wire.$set(path, value, false);
                } else if (type === 'filament-preview:edit-end') {
                    this.isEditingInline = false;
                    this.setActiveField(null);
                    this.refresh();
                } else if (type === 'filament-preview:reveal-field') {
                    this.revealField(path);
                } else if (type === 'filament-preview:focus-field') {
                    this.revealField(path, { focus: true });
                } else if (type === 'filament-preview:edit-link') {
                    this.$wire.mountAction(@js(\VanOns\FilamentPreview\Support\PreviewPage::LINK_ACTION), { path });
                } else if (type === 'filament-preview:open-image' && typeof path === 'string') {
                    this.openImage(path, attachment);
                } else if (type === 'filament-preview:save') {
                    this.save();
                } else if (type === 'filament-preview:escape' && this.entryUrl) {
                    this.closeEntry();
                } else if (type === 'filament-preview:open-entry' && typeof id === 'string' && ! this.isEmbedded()) {
                    this.openEntry(id);
                }
            };

            window.addEventListener('message', handleMessage);

            // Livewire resets the classes of the form when it updates it, so put the outline
            // of the active field back. Partial updates, such as an item loading its fields,
            // are islands.
            const reapplyActiveField = ({ component }) => {
                if (component.id === this.$wire.$id) {
                    this.applyActiveField();
                }
            };

            this.removeMorphHooks = [
                Livewire.hook('morphed', reapplyActiveField),
                Livewire.hook('island.morphed', reapplyActiveField),
            ];

            // Cancel goes back in history or to the list, which would leave the page while the
            // preview is open: close the preview instead. The overlay of another preview closes
            // itself on cancel already.
            this.$wire.$el.addEventListener('click', (event) => {
                const button = event.target.closest('button, a');

                if (! this.isOpen || this.isEmbedded() || ! button?.getAttribute('x-on:click')?.includes('history.back()')) {
                    return;
                }

                event.preventDefault();
                event.stopImmediatePropagation();
                this.toggle();
            }, true);

            // Outline in the preview whatever the field that has focus in the form renders.
            this.$wire.$el.addEventListener('focusin', (event) => this.highlightInPreview(this.pathOf(event.target)));
            this.$wire.$el.addEventListener('focusout', () => this.highlightInPreview(null));
            this.removeMessageListener = () => window.removeEventListener('message', handleMessage);

            // Opened from the preview of another record, which asks for the split view.
            if (new URLSearchParams(window.location.search).get('filament-preview') === 'open') {
                this.toggle();
            }
        },

        destroy() {
            this.removeMessageListener?.();
            this.removeMorphHooks.forEach((removeHook) => removeHook());
            document.documentElement.classList.remove('filament-preview-open');
        },

        rememberDevice() {
            localStorage.setItem('filament-preview-device', JSON.stringify({ device: this.device, isLandscape: this.isLandscape }));
        },

        // The viewport of the device, in CSS pixels, so the front-end's breakpoints apply. Desktop
        // uses all the room there is.
        frameStyle() {
            const size = { tablet: [768, 1024], mobile: [390, 844] }[this.device];

            if (! size) {
                return {};
            }

            const [width, height] = this.isLandscape ? [size[1], size[0]] : size;
            const scale = Math.min(1, (this.stageWidth - 48) / width, (this.stageHeight - 48) / height);

            return { width: `${width}px`, height: `${height}px`, transform: `translate(-50%, -50%) scale(${Math.max(scale, 0.1)})` };
        },

        // Stores the form state for the preview and returns its URL.
        store() {
            return this.$wire.{{ \VanOns\FilamentPreview\Support\PreviewPage::STORE_METHOD }}(this.token);
        },

        // Shows the preview at a URL. The frame may have followed a link to another page,
        // which a refresh message doesn't bring back.
        show(url) {
            const frame = this.$refs.frame;
            let path = null;

            try {
                path = frame.contentWindow.location.pathname;
            } catch {}

            if (path === new URL(url).pathname) {
                frame.contentWindow.postMessage('filament-preview:refresh', window.location.origin);
            } else {
                frame.setAttribute('src', url);
            }
        },


        async toggle() {
            // There is no room for a split view on small screens. In an overlay, keep the
            // regular editor rather than leave it.
            if (window.matchMedia('(max-width: 1023px)').matches) {
                if (this.isEmbedded()) {
                    return;
                }

                const previewWindow = window.open('', '_blank');
                const url = await this.store();
                previewWindow ? previewWindow.location.href = url : window.open(url, '_blank');

                return;
            }

            this.isOpen = ! this.isOpen;
            document.documentElement.style.setProperty('--filament-preview-editor-width', @js(config('filament-preview.editor_width')));
            document.documentElement.classList.toggle('filament-preview-open', this.isOpen);

            if (! this.isOpen) {
                return;
            }

            this.show(await this.store());
        },

        // Opens the editor of another record shown in the preview, in the split view
        // when that record can be previewed too.
        async openEntry(id) {
            const entry = await this.$wire.{{ \VanOns\FilamentPreview\Support\PreviewPage::ENTRY_METHOD }}(this.token, id);

            if (! entry) {
                return;
            }

            const url = new URL(entry.url, window.location.origin);

            if (url.origin !== window.location.origin) {
                return;
            }

            if (entry.previewable) {
                url.searchParams.set('filament-preview', 'open');
            }

            this.entryUrl = url.href;
        },

        // The overlay shows this one record only. Leaving it, such as after a delete,
        // closes the overlay.
        handleEntryFrameLoad() {
            if (! this.entryUrl) {
                return;
            }

            let path = null;

            try {
                path = this.$refs.entryFrame.contentWindow.location.pathname;
            } catch {}

            if (path !== new URL(this.entryUrl).pathname) {
                this.closeEntry();

                return;
            }

            // Focus stays in the preview below otherwise, out of reach of Escape.
            this.$refs.entryFrame.contentWindow.focus();
        },

        // Shown in the overlay of another preview, which is only one layer deep.
        isEmbedded() {
            return document.documentElement.classList.contains('filament-preview-embedded');
        },

        // The record may have been saved, so render the preview again.
        closeEntry() {
            this.entryUrl = null;
            this.refresh();
        },

        // Saves like the Save button of the form, which Filament also binds to Mod+S.
        save() {
            this.$wire.$el.querySelector('form#form')?.requestSubmit();
        },

        async refresh() {
            this.show(await this.store());
        },

        // The state path of the form field an element belongs to.
        pathOf(element) {
            for (; element && element !== this.$wire.$el; element = element.parentElement) {
                const model = [...element.attributes].find((attribute) => attribute.name.startsWith('wire:model'));

                if (model) {
                    return model.value;
                }

                const entangled = element.getAttribute('x-data')?.match(/\$(?:wire\.)?entangle\('([^']+)'/);

                if (entangled) {
                    return entangled[1];
                }
            }

            return null;
        },

        highlightInPreview(path) {
            if (this.isOpen) {
                this.$refs.frame.contentWindow?.postMessage({ type: 'filament-preview:highlight', path }, window.location.origin);
            }
        },

        // Outlines the form field that is being edited in the preview.
        setActiveField(path) {
            this.activeFieldPath = path;
            this.applyActiveField();
        },

        applyActiveField() {
            const field = this.activeFieldPath ? this.findField(this.activeFieldPath) : null;
            const wrapper = field ? this.wrapperOf(field) : null;

            this.$wire.$el.querySelectorAll('.filament-preview-active-field').forEach((element) => {
                if (element !== wrapper) {
                    element.classList.remove('filament-preview-active-field');
                }
            });

            wrapper?.classList.add('filament-preview-active-field');
        },

        // An input sits inside its field wrapper. A script-driven field is found by its
        // component wrapper, which holds the field wrapper and the editor, or by an element
        // inside the field wrapper, such as an image field.
        wrapperOf(field) {
            if (field.matches('input, textarea, select, button')) {
                return field.closest('.fi-fo-field') ?? field;
            }

            return field.querySelector('.fi-fo-field') ?? field.closest('.fi-fo-field') ?? field;
        },

        // Inputs bind their state with wire:model; rich editors and other script-driven
        // fields carry it in their Alpine data instead. Older image fields only name it in
        // the click handler of their button.
        findField(path) {
            const elements = [...this.$wire.$el.querySelectorAll('input, textarea, select, [x-data], button')];
            const quoted = [`'${path}'`, `&quot;${path}&quot;`];

            return elements.find((element) => [...element.attributes].some((attribute) => attribute.name.startsWith('wire:model') && attribute.value === path))
                ?? elements.find((element) => quoted.some((value) => element.getAttribute('x-data')?.includes(value) || element.getAttribute('x-on:click')?.includes(value)));
        },

        // Does what clicking the image in the form does: opens the attachment library with
        // that image selected, or with the pick button where the image itself has no action.
        async openImage(path, attachment) {
            await this.revealField(path);

            const field = this.findField(path);

            if (! field) {
                return;
            }

            const handlers = [...this.wrapperOf(field).querySelectorAll('*')].filter((element) => element.hasAttribute('x-on:click'));
            const image = handlers.find((element) => element.closest(`[data-attachment-id='${attachment}']`) && element.getAttribute('x-on:click').includes('openBrowser'));
            const picker = handlers.find((element) => /openBrowser\(|open-attachment-modal/.test(element.getAttribute('x-on:click')));

            (image ?? picker)?.click();
        },

        // The deepest repeater or builder item of a path that is on the page. Its wire:key
        // holds the repeater name and item key, e.g. `….blocks.record-115.…`.
        findClosestItem(path) {
            const segments = path.split('.');
            const items = [...this.$wire.$el.querySelectorAll('.fi-fo-repeater-item, .fi-fo-builder-item')];

            for (let index = segments.length - 1; index > 0; index--) {
                const key = `.${segments[index - 1]}.${segments[index]}.`;
                const item = items.find((item) => item.getAttribute('wire:key')?.includes(key));

                if (item) {
                    return item;
                }
            }

            return null;
        },

        // Opens the collapsed containers around an element (repeater and builder items,
        // sections, tabs) with the expand event Filament uses to reveal invalid fields.
        expandAround(element) {
            for (; element; element = element.parentElement) {
                element.dispatchEvent(new CustomEvent('expand'));
            }
        },

        waitUntil(condition, timeout = 3000) {
            const startedAt = Date.now();

            return new Promise((resolve) => {
                const check = () => condition() || Date.now() - startedAt > timeout ? resolve() : setTimeout(check, 100);

                check();
            });
        },

        // Scrolls the form to a field. Focus stays in the preview, unless the text there
        // couldn't be edited in place.
        async revealField(path, { focus = false } = {}) {
            let field = this.findField(path);
            let openedItem = null;

            // A collapsed item only loads its fields once it is opened, so open the deepest
            // item that is on the page and wait, one level at a time.
            while (! field) {
                const item = this.findClosestItem(path);

                if (! item || item === openedItem) {
                    return;
                }

                openedItem = item;
                this.expandAround(item);
                await this.waitUntil(() => this.findField(path) || this.findClosestItem(path) !== item);
                field = this.findField(path);
            }

            this.expandAround(field);

            const wrapper = this.wrapperOf(field);
            const control = field.matches('input, textarea, select') ? field : field.querySelector('[contenteditable=true], input, textarea, select');

            // Wait for Alpine to show the expanded containers, so the field has a position.
            this.$nextTick(() => requestAnimationFrame(() => {
                wrapper.scrollIntoView({ block: 'center', behavior: 'smooth' });

                if (focus) {
                    control?.focus({ preventScroll: true });
                } else if (this.isEditingInline) {
                    this.setActiveField(path);
                }
            }));
        },
    }"
    x-on:toggle-filament-preview.window="toggle()"
    x-on:keydown.escape.window="entryUrl && closeEntry()"
>
    <div x-show="isOpen" x-cloak class="filament-preview-panel">
        {{-- These buttons work in the browser only. A target no request has keeps Filament from disabling them during the refreshes. --}}
        <div class="filament-preview-toolbar">
            <x-filament::button
                color="gray"
                size="sm"
                icon="heroicon-m-x-mark"
                x-on:click="toggle()"
                wire:target="filamentPreviewToolbar"
                class="filament-preview-toolbar-close"
            >
                {{ __('filament-preview::preview.actions.close') }}
            </x-filament::button>

            <div class="filament-preview-toolbar-devices" role="group" aria-label="{{ __('filament-preview::preview.devices.label') }}">
                @foreach (['desktop' => 'heroicon-o-computer-desktop', 'tablet' => 'heroicon-o-device-tablet', 'mobile' => 'heroicon-o-device-phone-mobile'] as $device => $icon)
                    <x-filament::icon-button
                        :icon="$icon"
                        color="gray"
                        :label="__('filament-preview::preview.devices.' . $device)"
                        :tooltip="__('filament-preview::preview.devices.' . $device)"
                        x-on:click="device = '{{ $device }}'"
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
                    x-on:click="isLandscape = ! isLandscape"
                    wire:target="filamentPreviewToolbar"
                    x-bind:disabled="device === 'desktop'"
                    x-bind:aria-pressed="isLandscape"
                    x-bind:class="{ 'filament-preview-toolbar-active': isLandscape && device !== 'desktop' }"
                />
            </div>
        </div>

        <div x-ref="stage" class="filament-preview-stage" x-bind:data-device="device">
            <iframe
                x-ref="frame"
                title="{{ __('filament-preview::preview.frame_title') }}"
                class="filament-preview-panel-frame"
                x-bind:style="frameStyle()"
            ></iframe>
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
                x-bind:src="entryUrl"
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
