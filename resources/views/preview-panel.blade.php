{{-- Split-view preview, added by the plugin to the create and edit pages of a previewable model. --}}
{{-- The key keeps Livewire from replacing the panel when the markup before it changes, such as Filament's action modals. --}}
@php
    $richTools = \VanOns\FilamentPreview\Support\PreviewPage::richTools(\Livewire\Livewire::current());
@endphp

<div wire:key="filament-preview-panel" wire:ignore x-data>
    {{-- In the body, out of reach of Livewire: updating the page around it can move it, and a frame that moves loads its page again. --}}
    <template x-teleport="body">
        <div
            x-data="{
                isOpen: false,
                isEditingInline: false,
                // The value of the field edited in the preview as it was, put back when the edit is cancelled.
                editOriginal: null,
                activeFieldPath: null,
                // The field that has focus in the form, outlined in the preview.
                highlightedPath: null,
                removeMorphHooks: [],
                refreshTimeout: null,
                // The form state the preview was last refreshed for.
                lastFormState: null,
                removeMessageListener: null,
                entryUrl: null,
                // The device the preview is shown on. It opens on desktop; the responsive size is
                // remembered across pages.
                device: 'desktop',
                isLandscape: false,
                // The size of the responsive view, typed or dragged.
                width: null,
                height: null,
                isResizing: false,
                // A refresh loads the page in the other frame, which takes the place of the shown one once
                // it has rendered, so the preview never shows a page that is still loading.
                activeFrame: 'A',
                isLoadingFrame: false,
                swapTimeout: null,
                // A refresh asked for while the other frame loads, which loads once that one has rendered.
                pendingUrl: null,
                // Whether the shown front-end reloads itself, such as with Inertia's router.reload().
                softReload: false,
                // The toolbar of a rich text being edited in the preview: its buttons, the active ones,
                // the link at the caret and where the text is.
                formatButtons: null,
                formatGroups: @js(array_map(fn (array $group): array => array_keys($group), $richTools)),
                activeFormats: [],
                formatRect: null,
                linkHref: null,
                isLinkOpen: false,
                linkUrl: '',
                // The blocks to choose from for an item added in the preview, where it goes and where its
                // button is.
                picker: null,
                // An item just added from the preview, which the preview scrolls to once it shows it.
                addedItemPath: null,
                isAddingItem: false,
                // Whether empty text fields show their label in the preview, remembered across pages.
                showsEmptyFields: false,
                // Whether the page broke on those labels, so it is shown without them until they are turned on again.
                emptyFieldsFailed: false,
                // Whether the stored preview has those labels.
                storedWithEmptyFields: false,
                // 'loading' until the preview first shows, 'refreshing' while a change is on its way to it,
                // 'refreshed' for a moment after.
                status: null,
                statusTimeout: null,
                devices: @js(config('filament-preview.devices')),
                stageWidth: 0,
                stageHeight: 0,
                // Names the stored preview. It is scoped to the user, so the browser can choose it.
                token: [...crypto.getRandomValues(new Uint8Array(20))].map((byte) => byte.toString(16).padStart(2, '0')).join(''),

                init() {
                    try {
                        ({ width: this.width = null, height: this.height = null } = JSON.parse(localStorage.getItem('filament-preview-size')) ?? {});
                        this.showsEmptyFields = localStorage.getItem('filament-preview-empty-fields') === '1';
                    } catch {}

                    ['width', 'height'].forEach((property) => this.$watch(property, () => this.rememberSize()));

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
                        this.startRefresh();
                    };

                    // Watching the form state catches every change, including fields that
                    // update it without DOM events (searchable selects, tags) and server
                    // round-trips. The watcher also fires when a response re-sets equal
                    // data, so only an actual difference triggers a refresh.
                    this.lastFormState = JSON.stringify(this.$wire.data);

                    this.$wire.$watch('data', () => {
                        const formState = JSON.stringify(this.$wire.data);

                        if (formState !== this.lastFormState) {
                            this.lastFormState = formState;
                            scheduleRefresh();
                        }
                    });

                    const handleMessage = (event) => this.handlePreviewFrameMessage(event);

                    window.addEventListener('message', handleMessage);

                    // Livewire resets the classes of the form when it updates it, so put the outline
                    // of the active field back. Partial updates, such as an item loading its fields,
                    // are islands.
                    const reapplyActiveField = (hook) => this.reapplyActiveField(hook);

                    this.removeMorphHooks = [
                        Livewire.hook('morphed', reapplyActiveField),
                        Livewire.hook('island.morphed', reapplyActiveField),
                    ];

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
                    clearTimeout(this.refreshTimeout);
                    clearTimeout(this.swapTimeout);
                    clearTimeout(this.statusTimeout);
                    this.removeMessageListener?.();
                    this.removeMorphHooks.forEach((removeHook) => removeHook());
                    document.documentElement.classList.remove('filament-preview-open');
                },

                rememberSize() {
                    try {
                        localStorage.setItem('filament-preview-size', JSON.stringify({ width: this.width, height: this.height }));
                    } catch {}
                },

                // Routes a postMessage from the preview's frame or its overlay's entry frame. The
                // type strings here must match the ones resources/js/index.js posts with.
                handlePreviewFrameMessage(event) {
                    if (event.origin !== window.location.origin) {
                        return;
                    }

                    if (event.source === this.$refs.entryFrame.contentWindow) {
                        if (event.data?.type === 'filament-preview:close-entry') {
                            this.closeEntry();
                        }

                        return;
                    }

                    if (event.data?.type === 'filament-preview:ready') {
                        this.handleFrameReady(event);

                        return;
                    }

                    if (event.source !== this.frame().contentWindow) {
                        return;
                    }

                    const { type, path } = event.data ?? {};

                    // The preview may only write form state.
                    if (path !== undefined && (typeof path !== 'string' || ! path.startsWith('data.'))) {
                        return;
                    }

                    this.handlePreviewMessage(type, event.data);
                },

                // A page says it has rendered, either the shown one or one loading in the other
                // frame, which takes the shown one's place once it has.
                handleFrameReady(event) {
                    const isLoaded = this.isLoadingFrame && event.source === this.loadingFrame().contentWindow;

                    if (isLoaded || event.source === this.frame().contentWindow) {
                        this.softReload = Boolean(event.data.softReload);

                        if (event.data.failed && this.storedWithEmptyFields) {
                            this.showWithoutEmptyFields(isLoaded ? this.loadingFrame() : this.frame());

                            return;
                        }
                    }

                    if (isLoaded) {
                        this.swapFrames();
                    } else if (event.source === this.frame().contentWindow && ! this.isLoadingFrame) {
                        // The first page, or one loaded again in its place.
                        this.finishRefresh();
                    }
                },

                // What the preview sends while it is open, by message type. See postToEditor() in
                // resources/js/index.js for where each of these is sent from.
                handlePreviewMessage(type, { path, value, id, attachment, toolbar, active, link, rect, position, isCancelled }) {
                    switch (type) {
                        case 'filament-preview:edit-start':
                            // Reloading would replace the text while it is being typed.
                            this.isEditingInline = true;
                            clearTimeout(this.refreshTimeout);
                            this.stopLoading();
                            this.editOriginal = { path, value: JSON.parse(JSON.stringify(this.$wire.$get(path) ?? null)) };
                            this.formatButtons = toolbar?.length ? toolbar : null;
                            this.isLinkOpen = false;
                            break;
                        case 'filament-preview:format-state':
                            this.activeFormats = active ?? [];
                            this.linkHref = link ?? null;
                            this.formatRect = rect ?? null;
                            break;
                        case 'filament-preview:link-cancel':
                            this.isLinkOpen = false;
                            break;
                        case 'filament-preview:input':
                            this.$wire.$set(path, value, false);
                            break;
                        case 'filament-preview:edit-end':
                            if (isCancelled && this.editOriginal) {
                                this.$wire.$set(this.editOriginal.path, this.editOriginal.value, false);
                            }

                            this.editOriginal = null;
                            this.formatButtons = null;
                            this.isLinkOpen = false;
                            this.isEditingInline = false;
                            this.setActiveField(null);
                            this.refresh();
                            break;
                        case 'filament-preview:item-shown':
                            if (path === this.addedItemPath) {
                                this.addedItemPath = null;
                            }
                            break;
                        case 'filament-preview:reveal-item':
                            this.revealItem(path);
                            break;
                        case 'filament-preview:add-item':
                            if (typeof path === 'string' && ['before', 'after'].includes(position)) {
                                this.openPicker(path, position, rect);
                            }
                            break;
                        case 'filament-preview:reveal-field':
                            this.revealField(path);
                            break;
                        case 'filament-preview:focus-field':
                            this.revealField(path, { focus: true });
                            break;
                        case 'filament-preview:edit-link':
                            this.$wire.mountAction(@js(\VanOns\FilamentPreview\Support\PreviewPage::LINK_ACTION), { path });
                            break;
                        case 'filament-preview:open-image':
                            if (typeof path === 'string') {
                                this.openImage(path, attachment);
                            }
                            break;
                        case 'filament-preview:save':
                            this.save();
                            break;
                        case 'filament-preview:escape':
                            if (this.entryUrl) {
                                this.closeEntry();
                            }
                            break;
                        case 'filament-preview:open-entry':
                            if (typeof id === 'string' && ! this.isEmbedded()) {
                                this.openEntry(id);
                            }
                            break;
                    }
                },

                // Shows that the preview is refreshing, and for a moment once it is up to date.
                setStatus(status) {
                    clearTimeout(this.statusTimeout);
                    this.status = status;

                    if (status === 'refreshed') {
                        this.statusTimeout = setTimeout(() => this.status = null, 2000);
                    }
                },

                // The first page is still loading, which a change doesn't make a refresh.
                startRefresh() {
                    if (this.status !== 'loading') {
                        this.setStatus('refreshing');
                    }
                },

                finishRefresh() {
                    if (this.status === 'loading') {
                        this.setStatus(null);
                    } else if (this.status === 'refreshing') {
                        this.setStatus('refreshed');
                    }
                },

                reapplyActiveField({ component }) {
                    if (component.id === this.$wire.$id) {
                        this.applyActiveField();
                    }
                },

                // After the page broke on them, tries them again.
                toggleEmptyFields() {
                    this.showsEmptyFields = this.emptyFieldsFailed || ! this.showsEmptyFields;
                    this.emptyFieldsFailed = false;

                    try {
                        localStorage.setItem('filament-preview-empty-fields', this.showsEmptyFields ? '1' : '0');
                    } catch {}

                    if (this.isOpen) {
                        this.refresh();
                    }
                },

                setDevice(device) {
                    // The responsive view starts at the room there is.
                    if (device === 'responsive' && ! this.width) {
                        this.width = Math.round(this.stageWidth - 48);
                        this.height = Math.round(this.stageHeight - 48);
                    }

                    this.device = device;
                },

                rotate() {
                    if (this.device === 'responsive') {
                        [this.width, this.height] = [this.height, this.width];
                    } else {
                        this.isLandscape = ! this.isLandscape;
                    }
                },

                // The size the front-end renders at, in CSS pixels so its breakpoints apply, and the scale
                // it is shown at to fit the preview.
                viewport() {
                    const [roomWidth, roomHeight] = [Math.max(this.stageWidth, 1), Math.max(this.stageHeight, 1)];

                    // Desktop is at least as wide as a desktop and fills the preview, so a small screen
                    // shows the desktop layout too, zoomed out.
                    if (this.device === 'desktop') {
                        const width = Math.max(this.devices.desktop[0], roomWidth);
                        const scale = Math.min(1, roomWidth / width);

                        return { width, height: roomHeight / scale, scale };
                    }

                    let [width, height] = this.device === 'responsive'
                        ? [this.clampSize(this.width ?? roomWidth - 48), this.clampSize(this.height ?? roomHeight - 48)]
                        : this.devices[this.device];

                    if (this.isLandscape && this.device !== 'responsive') {
                        [width, height] = [height, width];
                    }

                    const scale = Math.max(0.1, Math.min(1, (roomWidth - 48) / width, (roomHeight - 48) / height));

                    return { width, height, scale };
                },

                clampSize(size) {
                    return Math.round(Math.min(Math.max(Number(size) || 0, 240), 3840));
                },

                deviceStyle() {
                    const { width, height, scale } = this.viewport();

                    return { width: `${width * scale}px`, height: `${height * scale}px` };
                },

                frameStyle() {
                    const { width, height, scale } = this.viewport();

                    return { width: `${width}px`, height: `${height}px`, transform: `scale(${scale})` };
                },

                // Drags the edge of the responsive view. The view stays centred, so it grows on both
                // sides: twice the distance dragged.
                startResize(event, axis) {
                    const handle = event.currentTarget;
                    const start = { x: event.clientX, y: event.clientY, ...this.viewport() };

                    this.isResizing = true;

                    // Keeps the pointer events on the grip while it moves over the frame.
                    try {
                        handle.setPointerCapture(event.pointerId);
                    } catch {}

                    const move = (moveEvent) => {
                        if (axis !== 'y') {
                            this.width = this.clampSize(start.width + 2 * (moveEvent.clientX - start.x) / start.scale);
                        }

                        if (axis !== 'x') {
                            this.height = this.clampSize(start.height + 2 * (moveEvent.clientY - start.y) / start.scale);
                        }
                    };

                    const end = () => {
                        this.isResizing = false;
                        handle.removeEventListener('pointermove', move);
                        handle.removeEventListener('pointerup', end);
                        handle.removeEventListener('pointercancel', end);
                    };

                    handle.addEventListener('pointermove', move);
                    handle.addEventListener('pointerup', end);
                    handle.addEventListener('pointercancel', end);
                },

                // Applies a button of the toolbar to the rich text being edited in the preview.
                format(name) {
                    if (name === 'link') {
                        // The URL is typed here, so the preview keeps the edit and its selection meanwhile.
                        this.postToFrame({ type: 'filament-preview:hold' });
                        this.linkUrl = this.linkHref ?? '';
                        this.isLinkOpen = true;

                        this.$nextTick(() => {
                            // Placed again, as the link form is wider than the buttons.
                            this.formatRect &&= { ...this.formatRect };
                            this.$refs.linkInput?.focus();
                        });

                        return;
                    }

                    this.postToFrame({ type: 'filament-preview:format', name });
                },

                applyLink(url = this.linkUrl.trim()) {
                    this.isLinkOpen = false;
                    this.postToFrame({ type: 'filament-preview:format', name: 'link', url });
                },

                cancelLink() {
                    this.isLinkOpen = false;
                    this.postToFrame({ type: 'filament-preview:release' });
                },

                postToFrame(message) {
                    this.frame().contentWindow?.postMessage(message, window.location.origin);
                },

                showFormatSeparator(index) {
                    const isShown = (group) => group.some((name) => this.formatButtons?.includes(name));

                    return isShown(this.formatGroups[index]) && this.formatGroups.slice(0, index).some(isShown);
                },

                // Above the text being edited, or below it when there is no room, within the preview.
                formatStyle() {
                    if (! this.formatRect || ! this.$refs.format) {
                        return {};
                    }

                    const frame = this.frame().getBoundingClientRect();
                    const stage = this.$refs.stage.getBoundingClientRect();
                    const { scale } = this.viewport();
                    const height = this.$refs.format.offsetHeight;
                    const width = this.$refs.format.offsetWidth;

                    let top = frame.top - stage.top + this.formatRect.top * scale - height - 8;

                    if (top < 8) {
                        top = frame.top - stage.top + this.formatRect.bottom * scale + 8;
                    }

                    const left = frame.left - stage.left + this.formatRect.left * scale;

                    return {
                        top: `${Math.min(Math.max(top, 8), stage.height - height - 8)}px`,
                        left: `${Math.min(Math.max(left, 8), Math.max(stage.width - width - 8, 8))}px`,
                    };
                },

                // Adds an item next to one clicked in the preview. A builder with several blocks asks which
                // block first, next to the button that was clicked.
                async openPicker(path, position, rect) {
                    // One at a time, also when the button is clicked twice.
                    if (this.isAddingItem) {
                        return;
                    }

                    this.closePicker();
                    this.isAddingItem = true;

                    const options = await this.$wire.{{ \VanOns\FilamentPreview\Support\PreviewPage::ADD_OPTIONS_METHOD }}(path)
                        .finally(() => this.isAddingItem = false);

                    if (! options) {
                        return;
                    }

                    if (options.blocks.length <= 1) {
                        this.addItem(path, position, options.blocks[0]?.name);

                        return;
                    }

                    this.picker = { ...options, path, position, rect };

                    // x-show shows it a frame later.
                    this.$nextTick(() => requestAnimationFrame(() => {
                        if (! this.picker) {
                            return;
                        }

                        // Placed again, now that it has a size.
                        this.picker.rect = { ...rect };

                        // Focus comes back from the preview, so a click there closes it again. Without
                        // scrolling, which would move the preview in its stage.
                        this.$nextTick(() => this.$refs.picker.querySelector('button')?.focus({ preventScroll: true }));

                        // It stays where the button was, so close it when the page under it scrolls.
                        try {
                            const frameWindow = this.frame().contentWindow;
                            const close = () => this.closePicker();

                            frameWindow.addEventListener('scroll', close, { once: true });
                            this.picker.stopWatchingScroll = () => frameWindow.removeEventListener('scroll', close);
                        } catch {}
                    }));
                },

                async addItem(path, position, block = null) {
                    if (this.isAddingItem) {
                        return;
                    }

                    this.closePicker();
                    this.isAddingItem = true;

                    await this.$wire.mountAction(@js(\VanOns\FilamentPreview\Support\PreviewPage::ADD_ITEM_ACTION), { path, position, block })
                        .finally(() => this.isAddingItem = false);
                },

                closePicker() {
                    this.picker?.stopWatchingScroll?.();
                    this.picker = null;
                },

                // Below the button that opened it, or above it when there is no room, within the preview.
                pickerStyle() {
                    if (! this.picker?.rect || ! this.$refs.picker) {
                        return {};
                    }

                    const frame = this.frame().getBoundingClientRect();
                    const stage = this.$refs.stage.getBoundingClientRect();
                    const { scale } = this.viewport();
                    const height = this.$refs.picker.offsetHeight;
                    const width = this.$refs.picker.offsetWidth;
                    const { top, bottom, left, right } = this.picker.rect;

                    let y = frame.top - stage.top + bottom * scale + 8;

                    if (y + height > stage.height - 8) {
                        y = frame.top - stage.top + top * scale - height - 8;
                    }

                    const x = frame.left - stage.left + (left + right) / 2 * scale - width / 2;

                    return {
                        top: `${Math.min(Math.max(y, 8), Math.max(stage.height - height - 8, 8))}px`,
                        left: `${Math.min(Math.max(x, 8), Math.max(stage.width - width - 8, 8))}px`,
                    };
                },

                // Stores the form state for the preview and returns its URL.
                store() {
                    this.storedWithEmptyFields = this.showsEmptyFields && ! this.emptyFieldsFailed;

                    return this.$wire.{{ \VanOns\FilamentPreview\Support\PreviewPage::STORE_METHOD }}(this.token, this.storedWithEmptyFields);
                },

                // Loads a page that broke on the labels of empty fields again without them, in the same frame.
                async showWithoutEmptyFields(frame) {
                    this.emptyFieldsFailed = true;

                    new FilamentNotification()
                        .title(@js(__('filament-preview::preview.empty_fields_failed')))
                        .warning()
                        .send();

                    frame.setAttribute('src', await this.store());
                },

                frame() {
                    return this.$refs[`frame${this.activeFrame}`];
                },

                loadingFrame() {
                    return this.$refs[`frame${this.activeFrame === 'A' ? 'B' : 'A'}`];
                },

                // Double buffering: `frameA`/`frameB` swap which one is shown (activeFrame) and
                // which one loads the next URL, so the visible frame never shows a blank or
                // half-rendered page. show() starts the load, handleFrameLoad() falls back to a
                // timeout for a page without the preview's script, and swapFrames() does the swap
                // once the loading frame has rendered (or that timeout fires).

                // Shows the preview at a URL, by loading it in the other frame. Not while the shown one
                // is edited: the edit refreshes it when it ends.
                show(url) {
                    if (this.isEditingInline) {
                        this.setStatus(null);

                        return;
                    }

                    const frame = this.frame();

                    if (! frame.getAttribute('src')) {
                        frame.setAttribute('src', url);

                        return;
                    }

                    // The page it replaces would still say it has rendered, and take the place of the shown one.
                    if (this.isLoadingFrame) {
                        this.pendingUrl = url;

                        return;
                    }

                    let path = null;

                    try {
                        path = frame.contentWindow.location.pathname;
                    } catch {}

                    // A front-end that reloads itself keeps doing so, unless it followed a link to
                    // another page, which that doesn't bring back.
                    if (this.softReload && path === new URL(url).pathname) {
                        this.postToFrame({ type: 'filament-preview:refresh' });
                        this.finishRefresh();

                        return;
                    }

                    clearTimeout(this.swapTimeout);
                    this.isLoadingFrame = true;
                    this.loadingFrame().setAttribute('src', url);
                },

                // A page without the preview's script never says it has rendered: show it shortly after
                // it has loaded.
                handleFrameLoad(frame) {
                    const loaded = this.$refs[`frame${frame}`];
                    let url = null;

                    try {
                        url = loaded.contentWindow.location.href;
                    } catch {}

                    // Not the blank page the frame was emptied with, which can load after the next page started to.
                    if (this.isLoadingFrame && loaded === this.loadingFrame() && url !== 'about:blank') {
                        clearTimeout(this.swapTimeout);
                        this.swapTimeout = setTimeout(() => this.swapFrames(), 1000);
                    } else if (! this.isLoadingFrame && loaded === this.frame() && url !== 'about:blank') {
                        setTimeout(() => this.finishRefresh(), 1000);
                    }
                },

                swapFrames() {
                    clearTimeout(this.swapTimeout);

                    if (! this.isLoadingFrame) {
                        return;
                    }

                    const shown = this.frame();
                    const loaded = this.loadingFrame();
                    let wasHighlighted = false;

                    try {
                        // Instant, also on a page that scrolls smoothly.
                        loaded.contentWindow.scrollTo({ left: shown.contentWindow.scrollX, top: shown.contentWindow.scrollY, behavior: 'instant' });
                        wasHighlighted = Boolean(shown.contentDocument.querySelector('[data-preview-active]'));
                    } catch {}

                    this.isLoadingFrame = false;
                    this.activeFrame = this.activeFrame === 'A' ? 'B' : 'A';

                    // Stops the page that is no longer shown, such as a video in it.
                    shown.setAttribute('src', 'about:blank');

                    // Scrolled to when the previous page didn't show it yet, such as a field of a block that was just added.
                    if (this.highlightedPath) {
                        this.postToFrame({ type: 'filament-preview:highlight', path: this.highlightedPath, scroll: ! wasHighlighted });
                    }

                    if (this.addedItemPath) {
                        this.postToFrame({ type: 'filament-preview:show-item', path: this.addedItemPath });
                    }

                    if (this.pendingUrl) {
                        const url = this.pendingUrl;

                        this.pendingUrl = null;
                        this.show(url);
                    } else {
                        this.finishRefresh();
                    }
                },

                // Drops the page loading in the other frame.
                stopLoading() {
                    clearTimeout(this.swapTimeout);
                    this.pendingUrl = null;
                    this.setStatus(null);

                    if (this.isLoadingFrame) {
                        this.isLoadingFrame = false;
                        this.loadingFrame().setAttribute('src', 'about:blank');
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
                    this.closePicker();
                    this.addedItemPath = null;

                    if (this.isOpen) {
                        this.device = 'desktop';
                        this.isLandscape = false;
                    }
                    document.documentElement.style.setProperty('--filament-preview-editor-width', @js(config('filament-preview.editor_width')));
                    document.documentElement.classList.toggle('filament-preview-open', this.isOpen);

                    if (! this.isOpen) {
                        this.setStatus(null);

                        return;
                    }

                    this.setStatus('loading');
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
                    this.startRefresh();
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
                    this.highlightedPath = path;

                    if (this.isOpen) {
                        this.postToFrame({ type: 'filament-preview:highlight', path });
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

                // The repeater or builder item at a path, when it is on the page. Its wire:key holds its
                // state path within the form, with `data` after a builder item, which holds its fields:
                // `....form.content.{uuid}.data.item`, `....form.content.{uuid}.data.buttons.{uuid}.item`.
                findItem(path) {
                    const key = `.form.${path.split('.').slice(1).join('.')}`;
                    const items = this.$wire.$el.querySelectorAll('.fi-fo-repeater-item, .fi-fo-simple-repeater-item, .fi-fo-builder-item, .fi-fo-table-repeater tr');

                    return [...items].find((item) => [`${key}.item`, `${key}.data.item`].some((suffix) => item.getAttribute('wire:key')?.endsWith(suffix))) ?? null;
                },

                // The deepest repeater or builder item around a path that is on the page.
                findClosestItem(path) {
                    const segments = path.split('.');

                    for (let length = segments.length - 1; length > 1; length--) {
                        const item = this.findItem(segments.slice(0, length).join('.'));

                        if (item) {
                            return item;
                        }
                    }

                    return null;
                },

                // Opens an item of a builder or repeater in the form, such as a block clicked in the
                // preview, and points it out.
                async revealItem(path) {
                    const item = await this.load(path, () => this.findItem(path));

                    if (! item) {
                        return;
                    }

                    this.expandAround(item);

                    this.$nextTick(() => requestAnimationFrame(() => {
                        item.scrollIntoView({ block: 'start', behavior: 'smooth' });
                        item.classList.add('filament-preview-active-field');
                        setTimeout(() => item.classList.remove('filament-preview-active-field'), 1500);
                    }));
                },

                // Shows an item added from the preview in the form, and in the preview once that has
                // rendered it. A front-end that reloads itself shows it in the page that is shown.
                itemAdded(path) {
                    this.addedItemPath = path;
                    this.postToFrame({ type: 'filament-preview:show-item', path });

                    // Shown right away, rather than after the pause a change in the form waits for. The
                    // form state the preview is refreshed for doesn't ask for another refresh.
                    clearTimeout(this.refreshTimeout);
                    this.lastFormState = JSON.stringify(this.$wire.data);
                    this.refresh();

                    // Once Alpine has started the new item, which only then opens on the expand event.
                    requestAnimationFrame(() => this.revealItem(path));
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

                // Finds an element of the form at a path. A collapsed item only loads its fields once it is
                // open and on screen, so open the deepest item around the path that is on the page, bring
                // it into view and wait, one level at a time.
                async load(path, find) {
                    let element = find();
                    let openedItem = null;

                    while (! element) {
                        const item = this.findClosestItem(path);

                        if (! item || item === openedItem) {
                            return null;
                        }

                        openedItem = item;
                        this.expandAround(item);
                        await this.$nextTick();
                        item.scrollIntoView({ block: 'nearest' });
                        await this.waitUntil(() => find() || this.findClosestItem(path) !== item, 5000);
                        element = find();
                    }

                    return element;
                },

                // Scrolls the form to a field. Focus stays in the preview, unless the text there
                // couldn't be edited in place.
                async revealField(path, { focus = false } = {}) {
                    const field = await this.load(path, () => this.findField(path));

                    if (! field) {
                        return;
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
