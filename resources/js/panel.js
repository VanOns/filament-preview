// The split-view preview panel's Alpine component, registered as an AlpineComponent asset and
// loaded with x-load/x-load-src by resources/views/preview-panel.blade.php.
export default function filamentPreviewPanel(config) {
    return {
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
        formatGroups: config.formatGroups,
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
        devices: config.devices,
        stageWidth: 0,
        stageHeight: 0,
        // Names the stored preview. It is scoped to the user, so the browser can choose it.
        token: [...crypto.getRandomValues(new Uint8Array(20))]
            .map((byte) => byte.toString(16).padStart(2, '0'))
            .join(''),

        init() {
            try {
                ;({ width: this.width = null, height: this.height = null } =
                    JSON.parse(localStorage.getItem('filament-preview-size')) ?? {})
                this.showsEmptyFields = localStorage.getItem('filament-preview-empty-fields') === '1'
            } catch {}

            ;['width', 'height'].forEach((property) => this.$watch(property, () => this.rememberSize()))

            // A device that doesn't fit is scaled down, so track the room there is.
            new ResizeObserver(([entry]) => {
                this.stageWidth = entry.contentRect.width
                this.stageHeight = entry.contentRect.height
            }).observe(this.$refs.stage)

            const scheduleRefresh = () => {
                if (!this.isOpen || this.isEditingInline) {
                    return
                }

                clearTimeout(this.refreshTimeout)
                this.refreshTimeout = setTimeout(() => this.refresh(), 400)
                this.startRefresh()
            }

            // Watching the form state catches every change, including fields that
            // update it without DOM events (searchable selects, tags) and server
            // round-trips. The watcher also fires when a response re-sets equal
            // data, so only an actual difference triggers a refresh.
            this.lastFormState = JSON.stringify(this.$wire.data)

            this.$wire.$watch('data', () => {
                const formState = JSON.stringify(this.$wire.data)

                if (formState !== this.lastFormState) {
                    this.lastFormState = formState
                    scheduleRefresh()
                }
            })

            const handleMessage = (event) => this.handlePreviewFrameMessage(event)

            window.addEventListener('message', handleMessage)

            // Livewire resets the classes of the form when it updates it, so put the outline
            // of the active field back. Partial updates, such as an item loading its fields,
            // are islands.
            const reapplyActiveField = (hook) => this.reapplyActiveField(hook)

            this.removeMorphHooks = [
                Livewire.hook('morphed', reapplyActiveField),
                Livewire.hook('island.morphed', reapplyActiveField),
            ]

            // Outline in the preview whatever the field that has focus in the form renders.
            this.$wire.$el.addEventListener('focusin', (event) => this.highlightInPreview(this.pathOf(event.target)))
            this.$wire.$el.addEventListener('focusout', () => this.highlightInPreview(null))
            this.removeMessageListener = () => window.removeEventListener('message', handleMessage)

            // Opened from the preview of another record, which asks for the split view.
            if (new URLSearchParams(window.location.search).get('filament-preview') === 'open') {
                this.toggle()
            }
        },

        destroy() {
            clearTimeout(this.refreshTimeout)
            clearTimeout(this.swapTimeout)
            clearTimeout(this.statusTimeout)
            this.removeMessageListener?.()
            this.removeMorphHooks.forEach((removeHook) => removeHook())
            document.documentElement.classList.remove('filament-preview-open')
        },

        rememberSize() {
            try {
                localStorage.setItem(
                    'filament-preview-size',
                    JSON.stringify({ width: this.width, height: this.height }),
                )
            } catch {}
        },

        // Routes a postMessage from the preview's frame or its overlay's entry frame. The
        // type strings here must match the ones resources/js/index.js posts with.
        handlePreviewFrameMessage(event) {
            if (event.origin !== window.location.origin) {
                return
            }

            if (event.source === this.$refs.entryFrame.contentWindow) {
                if (event.data?.type === 'filament-preview:close-entry') {
                    this.closeEntry()
                }

                return
            }

            if (event.data?.type === 'filament-preview:ready') {
                this.handleFrameReady(event)

                return
            }

            if (event.source !== this.frame().contentWindow) {
                return
            }

            const { type, path } = event.data ?? {}

            // The preview may only write form state.
            if (path !== undefined && (typeof path !== 'string' || !path.startsWith('data.'))) {
                return
            }

            this.handlePreviewMessage(type, event.data)
        },

        // A page says it has rendered, either the shown one or one loading in the other
        // frame, which takes the shown one's place once it has.
        handleFrameReady(event) {
            const isLoaded = this.isLoadingFrame && event.source === this.loadingFrame().contentWindow

            if (isLoaded || event.source === this.frame().contentWindow) {
                this.softReload = Boolean(event.data.softReload)

                if (event.data.failed && this.storedWithEmptyFields) {
                    this.showWithoutEmptyFields(isLoaded ? this.loadingFrame() : this.frame())

                    return
                }
            }

            if (isLoaded) {
                this.swapFrames()
            } else if (event.source === this.frame().contentWindow && !this.isLoadingFrame) {
                // The first page, or one loaded again in its place.
                this.finishRefresh()
            }
        },

        // What the preview sends while it is open, by message type. See postToEditor() in
        // resources/js/index.js for where each of these is sent from.
        handlePreviewMessage(
            type,
            { path, value, id, attachment, toolbar, active, link, rect, position, isCancelled },
        ) {
            switch (type) {
                case 'filament-preview:edit-start':
                    // Reloading would replace the text while it is being typed.
                    this.isEditingInline = true
                    clearTimeout(this.refreshTimeout)
                    this.stopLoading()
                    this.editOriginal = { path, value: JSON.parse(JSON.stringify(this.$wire.$get(path) ?? null)) }
                    this.formatButtons = toolbar?.length ? toolbar : null
                    this.isLinkOpen = false
                    break
                case 'filament-preview:format-state':
                    this.activeFormats = active ?? []
                    this.linkHref = link ?? null
                    this.formatRect = rect ?? null
                    break
                case 'filament-preview:link-cancel':
                    this.isLinkOpen = false
                    break
                case 'filament-preview:input':
                    this.$wire.$set(path, value, false)
                    break
                case 'filament-preview:edit-end':
                    if (isCancelled && this.editOriginal) {
                        this.$wire.$set(this.editOriginal.path, this.editOriginal.value, false)
                    }

                    this.editOriginal = null
                    this.formatButtons = null
                    this.isLinkOpen = false
                    this.isEditingInline = false
                    this.setActiveField(null)
                    this.refresh()
                    break
                case 'filament-preview:item-shown':
                    if (path === this.addedItemPath) {
                        this.addedItemPath = null
                    }
                    break
                case 'filament-preview:reveal-item':
                    this.revealItem(path)
                    break
                case 'filament-preview:add-item':
                    if (typeof path === 'string' && ['before', 'after'].includes(position)) {
                        this.openPicker(path, position, rect)
                    }
                    break
                case 'filament-preview:reveal-field':
                    this.revealField(path)
                    break
                case 'filament-preview:focus-field':
                    this.revealField(path, { focus: true })
                    break
                case 'filament-preview:edit-link':
                    this.$wire.mountAction(config.linkAction, { path })
                    break
                case 'filament-preview:open-image':
                    if (typeof path === 'string') {
                        this.openImage(path, attachment)
                    }
                    break
                case 'filament-preview:save':
                    this.save()
                    break
                case 'filament-preview:escape':
                    if (this.entryUrl) {
                        this.closeEntry()
                    }
                    break
                case 'filament-preview:open-entry':
                    if (typeof id === 'string' && !this.isEmbedded()) {
                        this.openEntry(id)
                    }
                    break
            }
        },

        // Shows that the preview is refreshing, and for a moment once it is up to date.
        setStatus(status) {
            clearTimeout(this.statusTimeout)
            this.status = status

            if (status === 'refreshed') {
                this.statusTimeout = setTimeout(() => (this.status = null), 2000)
            }
        },

        // The first page is still loading, which a change doesn't make a refresh.
        startRefresh() {
            if (this.status !== 'loading') {
                this.setStatus('refreshing')
            }
        },

        finishRefresh() {
            if (this.status === 'loading') {
                this.setStatus(null)
            } else if (this.status === 'refreshing') {
                this.setStatus('refreshed')
            }
        },

        reapplyActiveField({ component }) {
            if (component.id === this.$wire.$id) {
                this.applyActiveField()
            }
        },

        // After the page broke on them, tries them again.
        toggleEmptyFields() {
            this.showsEmptyFields = this.emptyFieldsFailed || !this.showsEmptyFields
            this.emptyFieldsFailed = false

            try {
                localStorage.setItem('filament-preview-empty-fields', this.showsEmptyFields ? '1' : '0')
            } catch {}

            if (this.isOpen) {
                this.refresh()
            }
        },

        setDevice(device) {
            // The responsive view starts at the room there is.
            if (device === 'responsive' && !this.width) {
                this.width = Math.round(this.stageWidth - 48)
                this.height = Math.round(this.stageHeight - 48)
            }

            this.device = device
        },

        rotate() {
            if (this.device === 'responsive') {
                ;[this.width, this.height] = [this.height, this.width]
            } else {
                this.isLandscape = !this.isLandscape
            }
        },

        // The size the front-end renders at, in CSS pixels so its breakpoints apply, and the scale
        // it is shown at to fit the preview.
        viewport() {
            const [roomWidth, roomHeight] = [Math.max(this.stageWidth, 1), Math.max(this.stageHeight, 1)]

            // Desktop is at least as wide as a desktop and fills the preview, so a small screen
            // shows the desktop layout too, zoomed out.
            if (this.device === 'desktop') {
                const width = Math.max(this.devices.desktop[0], roomWidth)
                const scale = Math.min(1, roomWidth / width)

                return { width, height: roomHeight / scale, scale }
            }

            let [width, height] =
                this.device === 'responsive'
                    ? [this.clampSize(this.width ?? roomWidth - 48), this.clampSize(this.height ?? roomHeight - 48)]
                    : this.devices[this.device]

            if (this.isLandscape && this.device !== 'responsive') {
                ;[width, height] = [height, width]
            }

            const scale = Math.max(0.1, Math.min(1, (roomWidth - 48) / width, (roomHeight - 48) / height))

            return { width, height, scale }
        },

        clampSize(size) {
            return Math.round(Math.min(Math.max(Number(size) || 0, 240), 3840))
        },

        deviceStyle() {
            const { width, height, scale } = this.viewport()

            return { width: `${width * scale}px`, height: `${height * scale}px` }
        },

        frameStyle() {
            const { width, height, scale } = this.viewport()

            return { width: `${width}px`, height: `${height}px`, transform: `scale(${scale})` }
        },

        // Drags the edge of the responsive view. The view stays centred, so it grows on both
        // sides: twice the distance dragged.
        startResize(event, axis) {
            const handle = event.currentTarget
            const start = { x: event.clientX, y: event.clientY, ...this.viewport() }

            this.isResizing = true

            // Keeps the pointer events on the grip while it moves over the frame.
            try {
                handle.setPointerCapture(event.pointerId)
            } catch {}

            const move = (moveEvent) => {
                if (axis !== 'y') {
                    this.width = this.clampSize(start.width + (2 * (moveEvent.clientX - start.x)) / start.scale)
                }

                if (axis !== 'x') {
                    this.height = this.clampSize(start.height + (2 * (moveEvent.clientY - start.y)) / start.scale)
                }
            }

            const end = () => {
                this.isResizing = false
                handle.removeEventListener('pointermove', move)
                handle.removeEventListener('pointerup', end)
                handle.removeEventListener('pointercancel', end)
            }

            handle.addEventListener('pointermove', move)
            handle.addEventListener('pointerup', end)
            handle.addEventListener('pointercancel', end)
        },

        // Applies a button of the toolbar to the rich text being edited in the preview.
        format(name) {
            if (name === 'link') {
                // The URL is typed here, so the preview keeps the edit and its selection meanwhile.
                this.postToFrame({ type: 'filament-preview:hold' })
                this.linkUrl = this.linkHref ?? ''
                this.isLinkOpen = true

                this.$nextTick(() => {
                    // Placed again, as the link form is wider than the buttons.
                    this.formatRect &&= { ...this.formatRect }
                    this.$refs.linkInput?.focus()
                })

                return
            }

            this.postToFrame({ type: 'filament-preview:format', name })
        },

        applyLink(url = this.linkUrl.trim()) {
            this.isLinkOpen = false
            this.postToFrame({ type: 'filament-preview:format', name: 'link', url })
        },

        cancelLink() {
            this.isLinkOpen = false
            this.postToFrame({ type: 'filament-preview:release' })
        },

        postToFrame(message) {
            this.frame().contentWindow?.postMessage(message, window.location.origin)
        },

        showFormatSeparator(index) {
            const isShown = (group) => group.some((name) => this.formatButtons?.includes(name))

            return isShown(this.formatGroups[index]) && this.formatGroups.slice(0, index).some(isShown)
        },

        // Above the text being edited, or below it when there is no room, within the preview.
        formatStyle() {
            if (!this.formatRect || !this.$refs.format) {
                return {}
            }

            const frame = this.frame().getBoundingClientRect()
            const stage = this.$refs.stage.getBoundingClientRect()
            const { scale } = this.viewport()
            const height = this.$refs.format.offsetHeight
            const width = this.$refs.format.offsetWidth

            let top = frame.top - stage.top + this.formatRect.top * scale - height - 8

            if (top < 8) {
                top = frame.top - stage.top + this.formatRect.bottom * scale + 8
            }

            const left = frame.left - stage.left + this.formatRect.left * scale

            return {
                top: `${Math.min(Math.max(top, 8), stage.height - height - 8)}px`,
                left: `${Math.min(Math.max(left, 8), Math.max(stage.width - width - 8, 8))}px`,
            }
        },

        // Adds an item next to one clicked in the preview. A builder with several blocks asks which
        // block first, next to the button that was clicked.
        async openPicker(path, position, rect) {
            // One at a time, also when the button is clicked twice.
            if (this.isAddingItem) {
                return
            }

            this.closePicker()
            this.isAddingItem = true

            const options = await this.$wire[config.addOptionsMethod](path).finally(() => (this.isAddingItem = false))

            if (!options) {
                return
            }

            if (options.blocks.length <= 1) {
                this.addItem(path, position, options.blocks[0]?.name)

                return
            }

            this.picker = { ...options, path, position, rect }

            // x-show shows it a frame later.
            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    if (!this.picker) {
                        return
                    }

                    // Placed again, now that it has a size.
                    this.picker.rect = { ...rect }

                    // Focus comes back from the preview, so a click there closes it again. Without
                    // scrolling, which would move the preview in its stage.
                    this.$nextTick(() => this.$refs.picker.querySelector('button')?.focus({ preventScroll: true }))

                    // It stays where the button was, so close it when the page under it scrolls.
                    try {
                        const frameWindow = this.frame().contentWindow
                        const close = () => this.closePicker()

                        frameWindow.addEventListener('scroll', close, { once: true })
                        this.picker.stopWatchingScroll = () => frameWindow.removeEventListener('scroll', close)
                    } catch {}
                }),
            )
        },

        async addItem(path, position, block = null) {
            if (this.isAddingItem) {
                return
            }

            this.closePicker()
            this.isAddingItem = true

            await this.$wire
                .mountAction(config.addItemAction, { path, position, block })
                .finally(() => (this.isAddingItem = false))
        },

        closePicker() {
            this.picker?.stopWatchingScroll?.()
            this.picker = null
        },

        // Below the button that opened it, or above it when there is no room, within the preview.
        pickerStyle() {
            if (!this.picker?.rect || !this.$refs.picker) {
                return {}
            }

            const frame = this.frame().getBoundingClientRect()
            const stage = this.$refs.stage.getBoundingClientRect()
            const { scale } = this.viewport()
            const height = this.$refs.picker.offsetHeight
            const width = this.$refs.picker.offsetWidth
            const { top, bottom, left, right } = this.picker.rect

            let y = frame.top - stage.top + bottom * scale + 8

            if (y + height > stage.height - 8) {
                y = frame.top - stage.top + top * scale - height - 8
            }

            const x = frame.left - stage.left + ((left + right) / 2) * scale - width / 2

            return {
                top: `${Math.min(Math.max(y, 8), Math.max(stage.height - height - 8, 8))}px`,
                left: `${Math.min(Math.max(x, 8), Math.max(stage.width - width - 8, 8))}px`,
            }
        },

        // Stores the form state for the preview and returns its URL.
        store() {
            this.storedWithEmptyFields = this.showsEmptyFields && !this.emptyFieldsFailed

            return this.$wire[config.storeMethod](this.token, this.storedWithEmptyFields)
        },

        // Loads a page that broke on the labels of empty fields again without them, in the same frame.
        async showWithoutEmptyFields(frame) {
            this.emptyFieldsFailed = true

            new FilamentNotification().title(config.emptyFieldsFailedMessage).warning().send()

            frame.setAttribute('src', await this.store())
        },

        frame() {
            return this.$refs[`frame${this.activeFrame}`]
        },

        loadingFrame() {
            return this.$refs[`frame${this.activeFrame === 'A' ? 'B' : 'A'}`]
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
                this.setStatus(null)

                return
            }

            const frame = this.frame()

            if (!frame.getAttribute('src')) {
                frame.setAttribute('src', url)

                return
            }

            // The page it replaces would still say it has rendered, and take the place of the shown one.
            if (this.isLoadingFrame) {
                this.pendingUrl = url

                return
            }

            let path = null

            try {
                path = frame.contentWindow.location.pathname
            } catch {}

            // A front-end that reloads itself keeps doing so, unless it followed a link to
            // another page, which that doesn't bring back.
            if (this.softReload && path === new URL(url).pathname) {
                this.postToFrame({ type: 'filament-preview:refresh' })
                this.finishRefresh()

                return
            }

            clearTimeout(this.swapTimeout)
            this.isLoadingFrame = true
            this.loadingFrame().setAttribute('src', url)
        },

        // A page without the preview's script never says it has rendered: show it shortly after
        // it has loaded.
        handleFrameLoad(frame) {
            const loaded = this.$refs[`frame${frame}`]
            let url = null

            try {
                url = loaded.contentWindow.location.href
            } catch {}

            // Not the blank page the frame was emptied with, which can load after the next page started to.
            if (this.isLoadingFrame && loaded === this.loadingFrame() && url !== 'about:blank') {
                clearTimeout(this.swapTimeout)
                this.swapTimeout = setTimeout(() => this.swapFrames(), 1000)
            } else if (!this.isLoadingFrame && loaded === this.frame() && url !== 'about:blank') {
                setTimeout(() => this.finishRefresh(), 1000)
            }
        },

        swapFrames() {
            clearTimeout(this.swapTimeout)

            if (!this.isLoadingFrame) {
                return
            }

            const shown = this.frame()
            const loaded = this.loadingFrame()
            let wasHighlighted = false

            try {
                // Instant, also on a page that scrolls smoothly.
                loaded.contentWindow.scrollTo({
                    left: shown.contentWindow.scrollX,
                    top: shown.contentWindow.scrollY,
                    behavior: 'instant',
                })
                wasHighlighted = Boolean(shown.contentDocument.querySelector('[data-preview-active]'))
            } catch {}

            this.isLoadingFrame = false
            this.activeFrame = this.activeFrame === 'A' ? 'B' : 'A'

            // Stops the page that is no longer shown, such as a video in it.
            shown.setAttribute('src', 'about:blank')

            // Scrolled to when the previous page didn't show it yet, such as a field of a block that was just added.
            if (this.highlightedPath) {
                this.postToFrame({
                    type: 'filament-preview:highlight',
                    path: this.highlightedPath,
                    scroll: !wasHighlighted,
                })
            }

            if (this.addedItemPath) {
                this.postToFrame({ type: 'filament-preview:show-item', path: this.addedItemPath })
            }

            if (this.pendingUrl) {
                const url = this.pendingUrl

                this.pendingUrl = null
                this.show(url)
            } else {
                this.finishRefresh()
            }
        },

        // Drops the page loading in the other frame.
        stopLoading() {
            clearTimeout(this.swapTimeout)
            this.pendingUrl = null
            this.setStatus(null)

            if (this.isLoadingFrame) {
                this.isLoadingFrame = false
                this.loadingFrame().setAttribute('src', 'about:blank')
            }
        },

        async toggle() {
            // There is no room for a split view on small screens. In an overlay, keep the
            // regular editor rather than leave it.
            if (window.matchMedia('(max-width: 1023px)').matches) {
                if (this.isEmbedded()) {
                    return
                }

                const previewWindow = window.open('', '_blank')
                const url = await this.store()
                previewWindow ? (previewWindow.location.href = url) : window.open(url, '_blank')

                return
            }

            this.isOpen = !this.isOpen
            this.closePicker()
            this.addedItemPath = null

            if (this.isOpen) {
                this.device = 'desktop'
                this.isLandscape = false
            }
            document.documentElement.style.setProperty('--filament-preview-editor-width', config.editorWidth)
            document.documentElement.classList.toggle('filament-preview-open', this.isOpen)

            if (!this.isOpen) {
                this.setStatus(null)

                return
            }

            this.setStatus('loading')
            this.show(await this.store())
        },

        // Opens the editor of another record shown in the preview, in the split view
        // when that record can be previewed too.
        async openEntry(id) {
            const entry = await this.$wire[config.entryMethod](this.token, id)

            if (!entry) {
                return
            }

            const url = new URL(entry.url, window.location.origin)

            if (url.origin !== window.location.origin) {
                return
            }

            if (entry.previewable) {
                url.searchParams.set('filament-preview', 'open')
            }

            this.entryUrl = url.href
        },

        // The overlay shows this one record only. Leaving it, such as after a delete,
        // closes the overlay.
        handleEntryFrameLoad() {
            if (!this.entryUrl) {
                return
            }

            let path = null

            try {
                path = this.$refs.entryFrame.contentWindow.location.pathname
            } catch {}

            if (path !== new URL(this.entryUrl).pathname) {
                this.closeEntry()

                return
            }

            // Focus stays in the preview below otherwise, out of reach of Escape.
            this.$refs.entryFrame.contentWindow.focus()
        },

        // Shown in the overlay of another preview, which is only one layer deep.
        isEmbedded() {
            return document.documentElement.classList.contains('filament-preview-embedded')
        },

        // The record may have been saved, so render the preview again.
        closeEntry() {
            this.entryUrl = null
            this.refresh()
        },

        // Saves like the Save button of the form, which Filament also binds to Mod+S.
        save() {
            this.$wire.$el.querySelector('form#form')?.requestSubmit()
        },

        async refresh() {
            this.startRefresh()
            this.show(await this.store())
        },

        // The state path of the form field an element belongs to.
        pathOf(element) {
            for (; element && element !== this.$wire.$el; element = element.parentElement) {
                const model = [...element.attributes].find((attribute) => attribute.name.startsWith('wire:model'))

                if (model) {
                    return model.value
                }

                const entangled = element.getAttribute('x-data')?.match(/\$(?:wire\.)?entangle\('([^']+)'/)

                if (entangled) {
                    return entangled[1]
                }
            }

            return null
        },

        highlightInPreview(path) {
            this.highlightedPath = path

            if (this.isOpen) {
                this.postToFrame({ type: 'filament-preview:highlight', path })
            }
        },

        // Outlines the form field that is being edited in the preview.
        setActiveField(path) {
            this.activeFieldPath = path
            this.applyActiveField()
        },

        applyActiveField() {
            const field = this.activeFieldPath ? this.findField(this.activeFieldPath) : null
            const wrapper = field ? this.wrapperOf(field) : null

            this.$wire.$el.querySelectorAll('.filament-preview-active-field').forEach((element) => {
                if (element !== wrapper) {
                    element.classList.remove('filament-preview-active-field')
                }
            })

            wrapper?.classList.add('filament-preview-active-field')
        },

        // An input sits inside its field wrapper. A script-driven field is found by its
        // component wrapper, which holds the field wrapper and the editor, or by an element
        // inside the field wrapper, such as an image field.
        wrapperOf(field) {
            if (field.matches('input, textarea, select, button')) {
                return field.closest('.fi-fo-field') ?? field
            }

            return field.querySelector('.fi-fo-field') ?? field.closest('.fi-fo-field') ?? field
        },

        // Inputs bind their state with wire:model; rich editors and other script-driven
        // fields carry it in their Alpine data instead. Older image fields only name it in
        // the click handler of their button.
        findField(path) {
            const elements = [...this.$wire.$el.querySelectorAll('input, textarea, select, [x-data], button')]
            const quoted = [`'${path}'`, `&quot;${path}&quot;`]

            return (
                elements.find((element) =>
                    [...element.attributes].some(
                        (attribute) => attribute.name.startsWith('wire:model') && attribute.value === path,
                    ),
                ) ??
                elements.find((element) =>
                    quoted.some(
                        (value) =>
                            element.getAttribute('x-data')?.includes(value) ||
                            element.getAttribute('x-on:click')?.includes(value),
                    ),
                )
            )
        },

        // Does what clicking the image in the form does: opens the attachment library with
        // that image selected, or with the pick button where the image itself has no action.
        async openImage(path, attachment) {
            await this.revealField(path)

            const field = this.findField(path)

            if (!field) {
                return
            }

            const handlers = [...this.wrapperOf(field).querySelectorAll('*')].filter((element) =>
                element.hasAttribute('x-on:click'),
            )
            const image = handlers.find(
                (element) =>
                    element.closest(`[data-attachment-id='${attachment}']`) &&
                    element.getAttribute('x-on:click').includes('openBrowser'),
            )
            const picker = handlers.find((element) =>
                /openBrowser\(|open-attachment-modal/.test(element.getAttribute('x-on:click')),
            )

            ;(image ?? picker)?.click()
        },

        // The repeater or builder item at a path, when it is on the page. Its wire:key holds its
        // state path within the form, with `data` after a builder item, which holds its fields:
        // `....form.content.{uuid}.data.item`, `....form.content.{uuid}.data.buttons.{uuid}.item`.
        findItem(path) {
            const key = `.form.${path.split('.').slice(1).join('.')}`
            const items = this.$wire.$el.querySelectorAll(
                '.fi-fo-repeater-item, .fi-fo-simple-repeater-item, .fi-fo-builder-item, .fi-fo-table-repeater tr',
            )

            return (
                [...items].find((item) =>
                    [`${key}.item`, `${key}.data.item`].some((suffix) =>
                        item.getAttribute('wire:key')?.endsWith(suffix),
                    ),
                ) ?? null
            )
        },

        // The deepest repeater or builder item around a path that is on the page.
        findClosestItem(path) {
            const segments = path.split('.')

            for (let length = segments.length - 1; length > 1; length--) {
                const item = this.findItem(segments.slice(0, length).join('.'))

                if (item) {
                    return item
                }
            }

            return null
        },

        // Opens an item of a builder or repeater in the form, such as a block clicked in the
        // preview, and points it out.
        async revealItem(path) {
            const item = await this.load(path, () => this.findItem(path))

            if (!item) {
                return
            }

            this.expandAround(item)

            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    item.scrollIntoView({ block: 'start', behavior: 'smooth' })
                    item.classList.add('filament-preview-active-field')
                    setTimeout(() => item.classList.remove('filament-preview-active-field'), 1500)
                }),
            )
        },

        // Shows an item added from the preview in the form, and in the preview once that has
        // rendered it. A front-end that reloads itself shows it in the page that is shown.
        itemAdded(path) {
            this.addedItemPath = path
            this.postToFrame({ type: 'filament-preview:show-item', path })

            // Shown right away, rather than after the pause a change in the form waits for. The
            // form state the preview is refreshed for doesn't ask for another refresh.
            clearTimeout(this.refreshTimeout)
            this.lastFormState = JSON.stringify(this.$wire.data)
            this.refresh()

            // Once Alpine has started the new item, which only then opens on the expand event.
            requestAnimationFrame(() => this.revealItem(path))
        },

        // Opens the collapsed containers around an element (repeater and builder items,
        // sections, tabs) with the expand event Filament uses to reveal invalid fields.
        expandAround(element) {
            for (; element; element = element.parentElement) {
                element.dispatchEvent(new CustomEvent('expand'))
            }
        },

        waitUntil(condition, timeout = 3000) {
            const startedAt = Date.now()

            return new Promise((resolve) => {
                const check = () =>
                    condition() || Date.now() - startedAt > timeout ? resolve() : setTimeout(check, 100)

                check()
            })
        },

        // Finds an element of the form at a path. A collapsed item only loads its fields once it is
        // open and on screen, so open the deepest item around the path that is on the page, bring
        // it into view and wait, one level at a time.
        async load(path, find) {
            let element = find()
            let openedItem = null

            while (!element) {
                const item = this.findClosestItem(path)

                if (!item || item === openedItem) {
                    return null
                }

                openedItem = item
                this.expandAround(item)
                await this.$nextTick()
                item.scrollIntoView({ block: 'nearest' })
                await this.waitUntil(() => find() || this.findClosestItem(path) !== item, 5000)
                element = find()
            }

            return element
        },

        // Scrolls the form to a field. Focus stays in the preview, unless the text there
        // couldn't be edited in place.
        async revealField(path, { focus = false } = {}) {
            const field = await this.load(path, () => this.findField(path))

            if (!field) {
                return
            }

            this.expandAround(field)

            const wrapper = this.wrapperOf(field)
            const control = field.matches('input, textarea, select')
                ? field
                : field.querySelector('[contenteditable=true], input, textarea, select')

            // Wait for Alpine to show the expanded containers, so the field has a position.
            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    wrapper.scrollIntoView({ block: 'center', behavior: 'smooth' })

                    if (focus) {
                        control?.focus({ preventScroll: true })
                    } else if (this.isEditingInline) {
                        this.setActiveField(path)
                    }
                }),
            )
        },
    }
}
