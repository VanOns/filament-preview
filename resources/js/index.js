import { hasPreviewMarker, readEntryMarkers, readPreviewMarkers, stripPreviewMarkers } from './markers.js'
import { injectStyles } from './styles.js'

export { hasPreviewMarker, readEntryMarkers, readPreviewMarkers, stripPreviewMarkers }

/**
 * @typedef {import('./index.d.ts').PreviewField} PreviewField
 * @typedef {import('./index.d.ts').PreviewFields} PreviewFields
 */

// Text in these can carry markers (e.g. JSON-LD built from content) but can't be clicked.
const NON_VISUAL_ELEMENTS = ['SCRIPT', 'STYLE', 'TITLE']

// A record title in one of these is a control of the page itself, such as a category filter,
// so it keeps working instead of opening the record.
const CONTROLS = 'button, label, select, option, input, textarea'

// What clicking a record title opens the record from: the link or card it is in.
const ENTRY_CONTAINERS = 'a, article, li'

// The rich editor buttons the preview applies, as the editing commands of the browser. The rich
// editor in the form turns the HTML they make into its own format.
const FORMAT_COMMANDS = {
    bold: ['bold'],
    italic: ['italic'],
    underline: ['underline'],
    strike: ['strikeThrough'],
    subscript: ['subscript'],
    superscript: ['superscript'],
    h1: ['formatBlock', 'h1'],
    h2: ['formatBlock', 'h2'],
    h3: ['formatBlock', 'h3'],
    paragraph: ['formatBlock', 'p'],
    alignStart: ['justifyLeft'],
    alignCenter: ['justifyCenter'],
    alignEnd: ['justifyRight'],
    alignJustify: ['justifyFull'],
    blockquote: ['formatBlock', 'blockquote'],
    codeBlock: ['formatBlock', 'pre'],
    bulletList: ['insertUnorderedList'],
    orderedList: ['insertOrderedList'],
    horizontalRule: ['insertHorizontalRule'],
    clearFormatting: ['removeFormat'],
}

// The browser formats with these; the rich editor and the server use the others, which the
// front-end's CSS may style differently, such as bold in a heading.
const SEMANTIC_TAGS = { B: 'strong', I: 'em', STRIKE: 's' }

/**
 * Swaps the tags the browser formats with for the ones the rich editor uses, keeping the
 * selection on the same text.
 *
 * @param {HTMLElement} element
 */
const toSemanticTags = (element) => {
    const selection = window.getSelection()
    const range = selection?.rangeCount ? selection.getRangeAt(0) : null
    const bounds = range && [range.startContainer, range.startOffset, range.endContainer, range.endOffset]

    element.querySelectorAll(Object.keys(SEMANTIC_TAGS).join(', ')).forEach((node) => {
        const replacement = document.createElement(SEMANTIC_TAGS[node.tagName])

        replacement.append(...node.childNodes)
        node.replaceWith(replacement)

        // A selection around the element itself moves to its replacement, which has the same children.
        if (bounds?.[0] === node) bounds[0] = replacement
        if (bounds?.[2] === node) bounds[2] = replacement
    })

    if (bounds && bounds[0].isConnected && bounds[2].isConnected) {
        const restored = document.createRange()

        restored.setStart(bounds[0], bounds[1])
        restored.setEnd(bounds[2], bounds[3])
        selection.removeAllRanges()
        selection.addRange(restored)
    }
}

/** The position of a point in an element, counted in characters of its text. */
const textOffset = (root, node, offset) => {
    const range = document.createRange()

    range.selectNodeContents(root)
    range.setEnd(node, offset)

    return range.toString().length
}

/** The point at a position in an element, counted in characters of its text. */
const pointAt = (root, position) => {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT)
    let remaining = position
    let last = null

    while (walker.nextNode()) {
        if (remaining <= walker.currentNode.length) return [walker.currentNode, remaining]

        remaining -= walker.currentNode.length
        last = walker.currentNode
    }

    return last ? [last, last.length] : [root, root.childNodes.length]
}

// Commands that do something once rather than switch a format on or off.
const FORMAT_ACTIONS = ['insertHorizontalRule', 'removeFormat']

// Elements rich text formats its text with, which belong to the text being edited.
const TEXT_FORMATTING = 'a, b, strong, i, em, u, s, del, sub, sup, code, mark, small'

// Blocks of a rich-text document. A document of one block is edited in that block itself.
const DOCUMENT_BLOCKS = 'h1, h2, h3, h4, h5, h6, blockquote, pre, ul, ol'

// URLs that would run script when the link is followed.
const SCRIPT_URL = /^\s*(javascript|data|vbscript):/i

// The icon of the buttons that add an item, Heroicons' mini plus.
const PLUS_ICON =
    '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z"/></svg>'

// Attributes that can hold a marked value but can't be clicked.
const TEXT_ATTRIBUTES = ['alt', 'title', 'aria-label', 'placeholder']

/**
 * The file paths in the URLs an image loads, decoded: an image is matched to
 * its field by the path of its file, as its URL can't carry a marker.
 *
 * @param {HTMLImageElement} image
 * @returns {string[]}
 */
const imageFilePaths = (image) =>
    [
        image.currentSrc,
        image.getAttribute('src'),
        ...(image.getAttribute('srcset') ?? '').split(',').map((candidate) => candidate.trim().split(/\s+/)[0]),
    ]
        .filter(Boolean)
        .map((url) => {
            try {
                return decodeURIComponent(new URL(url, window.location.href).pathname)
            } catch {
                return ''
            }
        })

/**
 * Reads the fields rendered by the <x-filament-preview::fields /> Blade component.
 *
 * @returns {PreviewFields}
 */
const readFieldsFromDocument = () => {
    const element = document.getElementById('filament-preview-fields')

    return element ? JSON.parse(element.textContent) : {}
}

const postToEditor = (message) => window.parent.postMessage(message, window.location.origin)

const reloadPage = () => window.location.reload()

// Command on macOS, Control elsewhere, like Filament's own key bindings.
const isMac = /mac|iphone|ipad/i.test(navigator.userAgentData?.platform ?? navigator.platform)

const hasModifierKey = (event) => (isMac ? event.metaKey : event.ctrlKey) && !event.altKey && !event.shiftKey

/**
 * Whether the editor is itself shown in the overlay of another preview. Only
 * that one record can be edited there, so other records and pages can't be
 * opened from it.
 *
 * @returns {boolean}
 */
const isInOverlay = () => {
    try {
        return window.parent.document.documentElement.classList.contains('filament-preview-embedded')
    } catch {
        return false
    }
}

/**
 * Reads edited text without CSS text-transform (unlike innerText), keeping the
 * line breaks contenteditable inserts as <br> or block elements.
 *
 * @param {Node} node
 * @returns {string}
 */
const readText = (node) =>
    [...node.childNodes]
        .map((child) => {
            if (child instanceof Text) return child.data
            if (child.nodeName === 'BR') return '\n'

            return (child.nodeName === 'DIV' ? '\n' : '') + readText(child)
        })
        .join('')

/**
 * The HTML of edited rich text, without the attributes the preview added.
 *
 * @param {HTMLElement} element
 * @param {boolean} isBlock Whether the element is itself the one block of the document.
 * @returns {string}
 */
const readHtml = (element, isBlock) => {
    const clone = element.cloneNode(true)

    clone.querySelectorAll('*').forEach((child) => {
        for (const { name } of [...child.attributes]) {
            if (name.startsWith('data-preview-') || name === 'contenteditable') child.removeAttribute(name)
        }
    })

    const tag = element.tagName.toLowerCase()

    return isBlock ? `<${tag}>${clone.innerHTML}</${tag}>` : clone.innerHTML
}

/**
 * @param {HTMLElement} element
 * @param {PreviewField} field
 * @returns {string}
 */
const readValue = (element, field) => {
    if (field.type === 'rich') return readHtml(element, Boolean(field.document) && element.matches(DOCUMENT_BLOCKS))

    const text = readText(element).replace(/\n$/, '')

    return field.type === 'multiline' ? text : text.replace(/\s*\n\s*/g, ' ')
}

/** The smallest element that contains all the given ones. */
const commonAncestor = (elements) => {
    let ancestor = elements[0] ?? null

    while (ancestor && !elements.every((element) => ancestor.contains(element))) ancestor = ancestor.parentElement

    return ancestor
}

const rectContains = (rect, x, y) => x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom

/** The squared distance from a point to a rect, 0 when the rect contains it. */
const distanceTo = (rect, x, y) => {
    const dx = Math.max(rect.left - x, 0, x - rect.right)
    const dy = Math.max(rect.top - y, 0, y - rect.bottom)

    return dx * dx + dy * dy
}

/**
 * The text node inside an element closest to a point within its box. Closest
 * rather than under it, so a click between two lines still counts.
 *
 * @returns {Text | null}
 */
const textNodeAt = (element, x, y) => {
    if (!rectContains(element.getBoundingClientRect(), x, y)) return null

    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT)
    const range = document.createRange()
    let closest = null
    let closestDistance = Infinity

    while (walker.nextNode()) {
        range.selectNodeContents(walker.currentNode)

        for (const rect of range.getClientRects()) {
            const distance = distanceTo(rect, x, y)

            if (distance < closestDistance) {
                closest = walker.currentNode
                closestDistance = distance
            }
        }
    }

    return closest
}

/**
 * The marked text under a point. Looks through every element there, not only
 * the topmost one: a stretched link (a card link whose ::after covers the whole
 * card) would otherwise catch the clicks on all other text in the card.
 *
 * @returns {{ element: HTMLElement, textNode: Text } | null}
 */
const markedTextAt = (x, y) => {
    for (const element of document.elementsFromPoint(x, y)) {
        const marked = element.closest('[data-preview-field]')
        const textNode = marked && textNodeAt(marked, x, y)

        if (textNode) return { element: marked, textNode }
    }

    return null
}

/**
 * Puts the caret in a text node at the character closest to a point, measured
 * per character since the browser's own lookup only sees the topmost element.
 */
const placeCaretAt = (textNode, x, y) => {
    const range = document.createRange()
    let offset = textNode.length
    let closestDistance = Infinity

    for (let index = 0; index < textNode.length; index++) {
        range.setStart(textNode, index)
        range.setEnd(textNode, index + 1)
        const rect = range.getBoundingClientRect()
        const distance = distanceTo(rect, x, y)

        if (rect.width > 0 && distance < closestDistance) {
            offset = x > rect.left + rect.width / 2 ? index + 1 : index
            closestDistance = distance
        }
    }

    range.setStart(textNode, offset)
    range.collapse(true)
    window.getSelection()?.removeAllRanges()
    window.getSelection()?.addRange(range)
}

/**
 * Starts inline editing in the Filament split-view preview: text rendered from
 * a text or rich-text form field can be clicked and edited in place, and every
 * change is sent to the form in the editor, which saves it with the rest of
 * the record. Call it only while rendering a preview.
 *
 * @param {object} [options]
 * @param {() => PreviewFields} [options.getFields] Returns the current inline-editable fields.
 *     Defaults to reading the <x-filament-preview::fields /> Blade component.
 * @param {() => void} [options.reload] Re-renders the preview after the form changed.
 *     By default the editor loads the page again next to this one and swaps them once it has
 *     rendered; Inertia apps can pass router.reload instead.
 * @returns {{ destroy: () => void }}
 */
export function createInlineEditor({ getFields = readFieldsFromDocument, reload = reloadPage } = {}) {
    // One editor per page: the one the package adds to the preview makes way for the front-end's own.
    window.filamentPreviewInlineEditor?.destroy()

    // One element can show several fields (e.g. street, postcode and city), so the field is
    // tracked per text node. Shared with an editor that takes over, as the markers are gone then.
    const fieldIdsByTextNode = (window.filamentPreviewFieldIds ??= new WeakMap())

    // Opened on its own, such as in a tab on a small screen, there is no editor to send edits to.
    const isInEditor = window.parent !== window

    const canOpenOtherPages = !isInOverlay()

    /** @type {{ element: HTMLElement, textNode: Text | null, original: string, field: PreviewField, hasChanged: boolean, handleBlur: () => void, history?: object, isHeld?: boolean } | null} */
    let activeEdit = null

    /** @type {string | null} State path of the field that has focus in the form. */
    let highlightedPath = null

    // Whether to scroll to that field once the page shows it, such as a field of a block that was just added.
    let isScrollPending = false

    /** @type {string | null} State path of an item added in the editor, scrolled to once the page shows it. */
    let pendingItemPath = null

    // Outlines the texts of the field that has focus in the form only, and returns them.
    const applyHighlight = () => {
        const fields = getFields() ?? {}
        const ids = Object.keys(fields).filter((id) => fields[id].path === highlightedPath)
        const elements = ids.flatMap((id) => [
            ...document.querySelectorAll(
                fields[id].type === 'image'
                    ? `img[data-preview-image="${CSS.escape(id)}"]`
                    : `[data-preview-fields~="${id}"]`,
            ),
        ])

        document.querySelectorAll('[data-preview-active]').forEach((element) => {
            if (!elements.includes(element)) element.removeAttribute('data-preview-active')
        })

        elements.forEach((element) => element.setAttribute('data-preview-active', ''))

        return elements
    }

    const highlight = (path, shouldScroll = true) => {
        highlightedPath = path

        // The first copy that is shown, such as not the one for small screens, scrolled into view
        // unless all of it is in view already.
        const first = applyHighlight().find((element) => element.getClientRects().length > 0)
        const rect = shouldScroll ? first?.getBoundingClientRect() : null

        isScrollPending = shouldScroll && !first

        if (rect && (rect.top < 0 || rect.bottom > window.innerHeight)) {
            first.scrollIntoView({ block: 'center', behavior: 'smooth' })
        }
    }

    const markEditableText = () => {
        if (hasPreviewMarker(document.title)) {
            document.title = stripPreviewMarkers(document.title)
        }

        // Such as og:title, built from the title.
        document.head.querySelectorAll('meta[content]').forEach((meta) => {
            if (hasPreviewMarker(meta.content)) meta.content = stripPreviewMarkers(meta.content)
        })

        // Such as the alt of an image, built from the title of a record.
        document.body.querySelectorAll(TEXT_ATTRIBUTES.map((name) => `[${name}]`).join(', ')).forEach((element) => {
            TEXT_ATTRIBUTES.forEach((name) => {
                const value = element.getAttribute(name)

                if (value && hasPreviewMarker(value)) element.setAttribute(name, stripPreviewMarkers(value))
            })
        })

        const fields = getFields() ?? {}
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
        const markedNodes = []
        const entries = []

        while (walker.nextNode()) {
            if (hasPreviewMarker(walker.currentNode.data)) {
                markedNodes.push(walker.currentNode)
            }
        }

        markedNodes.forEach((textNode) => {
            const ids = readPreviewMarkers(textNode.data)
            const [entryId] = readEntryMarkers(textNode.data)
            const element = textNode.parentElement

            textNode.data = stripPreviewMarkers(textNode.data)

            if (!element || NON_VISUAL_ELEMENTS.includes(element.tagName)) return

            if (entryId && canOpenOtherPages && !element.closest(CONTROLS)) entries.push({ element, id: entryId })

            if (ids.length === 0) return

            fieldIdsByTextNode.set(textNode, ids[0])
            element.dataset.previewField = ids[0]
            element.toggleAttribute('data-preview-mixed', ids.length > 1)

            // Every field the element shows, so it can be outlined for any of them.
            element.dataset.previewFields = [
                ...new Set([...(element.dataset.previewFields?.split(' ') ?? []), ...ids]),
            ].join(' ')

            // The label of an empty field, shown in its place.
            element.toggleAttribute(
                'data-preview-empty',
                element.dataset.previewFields.split(' ').every((id) => fields[id]?.empty),
            )
        })

        // A card showing several records opens the one titled in its heading, or else the first
        // title that isn't a badge (inline, or placed on top). Other titles open their own record.
        const rank = ({ element }) => {
            if (element.closest('h1, h2, h3, h4, h5, h6')) return 0

            const { display, position } = getComputedStyle(element)

            return display.startsWith('inline') || position === 'absolute' || position === 'fixed' ? 2 : 1
        }

        entries
            .map((entry) => ({ ...entry, rank: rank(entry) }))
            .sort((a, b) => a.rank - b.rank)
            .forEach(({ element, id }) => {
                element.dataset.previewEntry = id

                const container = element.parentElement?.closest(ENTRY_CONTAINERS)

                if (container && !container.dataset.previewEntry) {
                    container.dataset.previewEntry = id
                }
            })

        // The texts of an item being edited don't move to another item.
        if (!activeEdit) markItems()

        // After the items, which tell the fields that show the same image apart.
        markImages()

        // Text the front-end rendered again has lost its outline.
        if (highlightedPath) isScrollPending ? highlight(highlightedPath) : applyHighlight()

        showPendingItem()
    }

    // Scrolls to an item added in the editor and points it out, once the page shows it.
    const showPendingItem = () => {
        const item = pendingItemPath && document.querySelector(`[data-preview-item="${CSS.escape(pendingItemPath)}"]`)

        if (!item) return

        pendingItemPath = null
        item.scrollIntoView({
            block: item.getBoundingClientRect().height < window.innerHeight ? 'center' : 'start',
            behavior: 'smooth',
        })
        item.setAttribute('data-preview-added', '')
        setTimeout(() => item.removeAttribute('data-preview-added'), 1500)
        postToEditor({ type: 'filament-preview:item-shown', path: item.dataset.previewItem })
    }

    /** @type {Map<string, import('./index.d.ts').PreviewItem>} The items marked on the page, by state path. */
    let itemsByPath = new Map()

    // Per item of a builder or repeater, such as a block of a page or a question in it: the largest
    // element around its texts that holds no other text, within the element of the item around it.
    // Images don't count, as several items can show the same file.
    const markItems = () => {
        const fields = getFields() ?? {}
        const marked = []
        const items = new Map()

        document.querySelectorAll('[data-preview-fields]').forEach((element) => {
            const paths = new Set()
            let isKnown = false

            element.dataset.previewFields.split(' ').forEach((id) => {
                if (!fields[id]) return

                isKnown = true

                const chain = fields[id].items ?? []

                chain.forEach((item, depth) => {
                    paths.add(item.path)

                    if (!items.has(item.path)) {
                        items.set(item.path, { ...item, depth, parent: chain[depth - 1]?.path ?? null, elements: [] })
                    }

                    items.get(item.path).elements.push(element)
                })
            })

            if (isKnown) marked.push({ element, paths })
        })

        const holdsOther = (element, path) =>
            marked.some((other) => !other.paths.has(path) && element.contains(other.element))

        const regions = new Map()
        const regionOfPath = new Map()

        // Outermost first, so an item in an item gets an element inside that of the outer one.
        ;[...items.values()]
            .sort((a, b) => a.depth - b.depth)
            .forEach((item) => {
                const bound = regionOfPath.get(item.parent) ?? document.body
                let region = commonAncestor(item.elements)

                // Its texts are spread over the element of the item around it.
                if (!region || region === bound || !bound.contains(region)) return

                while (
                    region?.parentElement &&
                    region.parentElement !== bound &&
                    !holdsOther(region.parentElement, item.path)
                ) {
                    region = region.parentElement
                }

                if (!regions.has(region) && !holdsOther(region, item.path)) {
                    regions.set(region, item)
                    regionOfPath.set(item.path, region)
                }
            })

        document.querySelectorAll('[data-preview-item]').forEach((element) => {
            if (!regions.has(element)) {
                element.removeAttribute('data-preview-item')
                element.removeAttribute('data-preview-item-label')
            }
        })

        regions.forEach(({ path, label }, region) => {
            if (region.dataset.previewItem !== path) region.dataset.previewItem = path
            if (region.dataset.previewItemLabel !== label) region.dataset.previewItemLabel = label
        })

        itemsByPath = items
    }

    // The name of the item under the pointer, at its top left corner.
    const itemLabel = document.createElement('div')
    itemLabel.dataset.previewItemName = ''

    // Buttons on the edges of the item under the pointer, which add an item before or after it.
    const inserters = ['before', 'after'].map((position) => {
        const inserter = document.createElement('div')

        inserter.dataset.previewInsert = position
        inserter.setAttribute('role', 'button')
        inserter.innerHTML = PLUS_ICON

        return inserter
    })

    // Where the item would be added, while the pointer is on one of those buttons.
    const insertLine = document.createElement('div')
    insertLine.dataset.previewInsertLine = ''

    /** @type {HTMLElement | null} The element of the item the buttons add next to. */
    let insertTarget = null

    const hoverOutline = document.createElement('div')
    hoverOutline.dataset.previewHoverOutline = ''

    // The part of an element that is shown, within the elements around it that clip it, such as a slider.
    const shownRect = (element) => {
        let { top, right, bottom, left } = element.getBoundingClientRect()

        for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            const { overflowX, overflowY } = getComputedStyle(parent)

            if (overflowX === 'visible' && overflowY === 'visible') continue

            const clip = parent.getBoundingClientRect()

            if (overflowX !== 'visible') [left, right] = [Math.max(left, clip.left), Math.min(right, clip.right)]
            if (overflowY !== 'visible') [top, bottom] = [Math.max(top, clip.top), Math.min(bottom, clip.bottom)]
        }

        return { top, left, width: Math.max(right - left, 0), height: Math.max(bottom - top, 0) }
    }

    // The rounding of an element's corners, or else of the elements in its corners, such as the
    // image at the top and the text at the bottom of a card in a link.
    const radiusOf = (element) => {
        const style = getComputedStyle(element)

        if (parseFloat(style.borderRadius)) return style.borderRadius

        const box = element.getBoundingClientRect()
        const children = [...element.children].map((child) => [child.getBoundingClientRect(), getComputedStyle(child)])
        const near = (a, b) => Math.abs(a - b) < 2
        const corner = (vertical, horizontal, property) => {
            const [, childStyle] =
                children.find(
                    ([rect]) => near(rect[vertical], box[vertical]) && near(rect[horizontal], box[horizontal]),
                ) ?? []

            return childStyle?.[property] ?? '0px'
        }

        return [
            corner('top', 'left', 'borderTopLeftRadius'),
            corner('top', 'right', 'borderTopRightRadius'),
            corner('bottom', 'right', 'borderBottomRightRadius'),
            corner('bottom', 'left', 'borderBottomLeftRadius'),
        ].join(' ')
    }

    // A frame around a record, image or item under the pointer; text has an outline of its own.
    const showHoverOutline = () => {
        if (!hoveredElement || hoveredElement.matches('[data-preview-field]')) {
            hoverOutline.remove()

            return
        }

        const { top, left, width, height } = shownRect(hoveredElement)

        hoverOutline.style.top = `${top}px`
        hoverOutline.style.left = `${left}px`
        hoverOutline.style.width = `${width}px`
        hoverOutline.style.height = `${height}px`
        hoverOutline.style.borderRadius = radiusOf(hoveredElement)

        // Only when it isn't yet: adding it changes the page, which marks it all over again.
        if (!hoverOutline.isConnected) document.body.append(hoverOutline)
    }

    const showHoverMarks = () => {
        showHoverOutline()
        showInserters()

        const item = hoveredElement?.closest('[data-preview-item]')

        if (!item || hoveredElement !== item || !item.dataset.previewItemLabel) {
            itemLabel.remove()

            return
        }

        const { top, left } = item.getBoundingClientRect()

        if (itemLabel.textContent !== item.dataset.previewItemLabel) {
            itemLabel.textContent = item.dataset.previewItemLabel
        }

        // Just above the item, so it covers none of it, unless the item starts at the top.
        itemLabel.style.top = `${Math.max(top, 0)}px`
        itemLabel.style.left = `${Math.max(left, 0)}px`
        itemLabel.style.transform = top > 24 ? 'translateY(-100%)' : ''

        if (!itemLabel.isConnected) document.body.append(itemLabel)
    }

    const containerOf = (path) => path.slice(0, path.lastIndexOf('.'))

    // Whether another item of the same builder or repeater is next to it rather than above or
    // below it, such as cards in a row or the slides of a slider.
    const isInRow = (element) => {
        const container = containerOf(element.dataset.previewItem)
        const rect = element.getBoundingClientRect()

        return [...document.querySelectorAll('[data-preview-item]')].some((other) => {
            if (other === element || containerOf(other.dataset.previewItem) !== container) return false

            const otherRect = other.getBoundingClientRect()

            return (
                otherRect.top < rect.bottom &&
                otherRect.bottom > rect.top &&
                (otherRect.left >= rect.right - 1 || otherRect.right <= rect.left + 1)
            )
        })
    }

    // The innermost item around an element that items can be added next to.
    const setInsertTarget = (element) => {
        let item = activeEdit ? null : element?.closest?.('[data-preview-item]')

        while (item && !itemsByPath.get(item.dataset.previewItem)?.addable) {
            item = item.parentElement?.closest('[data-preview-item]')
        }

        insertTarget = item ?? null
        showInserters()
    }

    // On its top and bottom edge, or its left and right edge when it is in a row, within the page.
    const showInserters = () => {
        if (!insertTarget?.isConnected) {
            inserters.forEach((inserter) => inserter.remove())
            insertLine.remove()

            return
        }

        const { top, left, width, height } = shownRect(insertTarget)
        const isRow = isInRow(insertTarget)
        const label = itemsByPath.get(insertTarget.dataset.previewItem)?.addLabel ?? ''

        inserters.forEach((inserter) => {
            const isAfter = inserter.dataset.previewInsert === 'after'
            const x = isRow ? left + (isAfter ? width : 0) : left + width / 2
            const y = isRow ? top + height / 2 : top + (isAfter ? height : 0)

            inserter.style.left = `${Math.min(Math.max(x, 16), window.innerWidth - 16)}px`
            inserter.style.top = `${Math.min(Math.max(y, 16), window.innerHeight - 16)}px`
            inserter.toggleAttribute('data-preview-insert-row', isRow)

            if (inserter.title !== label) {
                inserter.title = label
                inserter.setAttribute('aria-label', label)
            }

            if (!inserter.isConnected) document.body.append(inserter)
        })
    }

    const showInsertLine = (inserter) => {
        if (!inserter || !insertTarget) {
            insertLine.remove()

            return
        }

        const { top, left, width, height } = shownRect(insertTarget)
        const isAfter = inserter.dataset.previewInsert === 'after'

        Object.assign(
            insertLine.style,
            inserter.hasAttribute('data-preview-insert-row')
                ? {
                      top: `${top}px`,
                      left: `${left + (isAfter ? width : 0) - 1}px`,
                      width: '2px',
                      height: `${height}px`,
                  }
                : {
                      top: `${top + (isAfter ? height : 0) - 1}px`,
                      left: `${left}px`,
                      width: `${width}px`,
                      height: '2px',
                  },
        )

        if (!insertLine.isConnected) document.body.append(insertLine)
    }

    // How well an image fits an image field: inside the element of the innermost item of the field
    // that is on the page, the deeper the better; anywhere when none of its items is; not when that
    // item is elsewhere on the page.
    const imageFit = (image, field) => {
        const items = field.items ?? []

        for (let depth = items.length - 1; depth >= 0; depth--) {
            const item = document.querySelector(`[data-preview-item="${CSS.escape(items[depth].path)}"]`)

            if (item) return item.contains(image) ? depth + 1 : -1
        }

        return 0
    }

    const markImages = () => {
        const fields = getFields() ?? {}
        const ids = Object.keys(fields).filter((id) => fields[id].type === 'image')
        // How many images each set of fields that fit equally well has had, so the next image, such
        // as the same photo again in a gallery, gets the next field.
        const counts = new Map()

        document.querySelectorAll('img').forEach((image) => {
            const urls = imageFilePaths(image)
            // An image in the card of another record is that record's, even when it shows the same file.
            const candidates = image.closest('[data-preview-entry]')
                ? []
                : ids.filter((id) => urls.some((url) => url.endsWith(`/${fields[id].file}`)))
            let id = candidates[0] ?? null

            if (candidates.length > 1) {
                const fits = candidates.map((candidate) => imageFit(image, fields[candidate]))
                const best = candidates.filter((_, index) => fits[index] === Math.max(...fits))
                const index = counts.get(best.join(' ')) ?? 0

                counts.set(best.join(' '), index + 1)
                id = best[index % best.length]
            }

            if (id && image.dataset.previewImage !== id) {
                image.dataset.previewImage = id
            } else if (!id && image.hasAttribute('data-preview-image')) {
                image.removeAttribute('data-preview-image')
            }
        })
    }

    // The smallest element around all texts of a rich-text document, other than formatting such
    // as bold. Null when it holds other text too, which editing would put in the field.
    const documentElementOf = (fieldId) => {
        let container = commonAncestor([...document.querySelectorAll(`[data-preview-fields~="${fieldId}"]`)])

        while (container?.parentElement && container.matches(TEXT_FORMATTING)) {
            container = container.parentElement
        }

        if (!container) return null

        const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT)

        while (walker.nextNode()) {
            if (walker.currentNode.data.trim() && fieldIdsByTextNode.get(walker.currentNode) !== fieldId) return null
        }

        return container
    }

    // Whether an element shows no other fields than this one, which editing it would put in the field.
    const showsOnly = (element, fieldId) =>
        [element, ...element.querySelectorAll('[data-preview-fields]')].every(
            (marked) => (marked.dataset.previewFields ?? fieldId) === fieldId,
        )

    // The changeable image or the innermost record under a point, whichever is on top, also
    // below a link that covers it.
    const targetAt = (x, y, withEntries) => {
        for (const element of document.elementsFromPoint(x, y)) {
            if (element.matches('img[data-preview-image]')) return { image: element }

            const entry = withEntries && element.closest('[data-preview-entry]')

            if (entry) return { entry }
        }

        return null
    }

    /** @type {HTMLElement | null} */
    let hoveredElement = null
    let hoverFrame = 0

    const setHovered = (element) => {
        if (element === hoveredElement) return

        hoveredElement?.removeAttribute('data-preview-hover')
        hoveredElement = element
        element?.setAttribute('data-preview-hover', '')
        showHoverMarks()
    }

    // Outlines what a click would edit or open. CSS :hover can't tell: a link that covers its
    // card (a stretched link) counts as hovered anywhere in the card.
    const handlePointerMove = (event) => {
        cancelAnimationFrame(hoverFrame)
        hoverFrame = requestAnimationFrame(() => {
            const inserter = event.target.closest?.('[data-preview-insert]')

            // The item it adds next to stays outlined.
            if (inserter) {
                setHovered(insertTarget)
                showInsertLine(inserter)

                return
            }

            insertLine.remove()

            const field =
                markedTextAt(event.clientX, event.clientY)?.element ?? event.target.closest?.('[data-preview-field]')
            const target = field ? null : targetAt(event.clientX, event.clientY, !activeEdit)

            // An item, when nothing in it is under the pointer that a click would edit or open.
            const item = activeEdit ? null : event.target.closest?.('[data-preview-item]')

            setHovered(field ?? target?.image ?? target?.entry ?? item ?? null)
            setInsertTarget(event.target)
        })
    }

    const handlePointerLeave = () => {
        cancelAnimationFrame(hoverFrame)
        setHovered(null)
        setInsertTarget(null)
    }

    const finishEditing = (shouldKeep) => {
        if (!activeEdit) return

        const { element, textNode, original, hasChanged, handleBlur } = activeEdit
        const value = shouldKeep ? readValue(element, activeEdit.field) : original
        activeEdit = null

        element.removeEventListener('input', handleInput)
        element.removeEventListener('keydown', handleKeydown)
        element.removeEventListener('blur', handleBlur)
        element.removeEventListener('beforeinput', handleBeforeInput)
        element.removeAttribute('data-preview-editing')
        element.removeAttribute('contenteditable')

        if (textNode) {
            // Put back the exact text node the front-end rendered, so a
            // framework like React can keep updating it after a reload.
            element.replaceChildren(textNode)
            textNode.data = value
        } else if (!shouldKeep) {
            element.innerHTML = original
        }

        if (shouldKeep && hasChanged) {
            ;[element, ...element.querySelectorAll('[data-preview-empty]')].forEach((node) =>
                node.removeAttribute('data-preview-empty'),
            )
        }

        // A cancelled edit gets its value back from the editor, which has it as it was stored.
        postToEditor({ type: 'filament-preview:edit-end', isCancelled: hasChanged && !shouldKeep })
    }

    const postValue = () =>
        postToEditor({
            type: 'filament-preview:input',
            path: activeEdit.field.path,
            value: readValue(activeEdit.element, activeEdit.field),
        })

    const handleInput = (event) => {
        if (!activeEdit) return

        if (activeEdit.field.type === 'rich') {
            // Undo stops at the first change rather than bringing the label of an empty field back.
            if (activeEdit.field.empty && !activeEdit.hasChanged) {
                activeEdit.history.entries = []
                activeEdit.history.index = -1
            }

            // Bold and the like, from the toolbar or a shortcut such as Cmd/Ctrl + B.
            if (event.inputType?.startsWith('format')) toSemanticTags(activeEdit.element)

            recordHistory(['insertText', 'deleteContentBackward', 'deleteContentForward'].includes(event.inputType))
        }

        activeEdit.hasChanged = true
        postValue()
    }

    const handleKeydown = (event) => {
        // Enter also confirms a character typed with an input method, such as for Japanese.
        if (!activeEdit || event.isComposing) return

        if (event.key === 'Escape') {
            event.preventDefault()
            const { element } = activeEdit
            finishEditing(false)
            element.blur()
        } else if (event.key === 'Enter' && (activeEdit.field.type === 'text' || event.metaKey || event.ctrlKey)) {
            event.preventDefault()
            activeEdit.element.blur()
        } else if (activeEdit.field.type === 'rich' && (event.metaKey || event.ctrlKey) && /^[zy]$/i.test(event.key)) {
            event.preventDefault()
            event.key.toLowerCase() === 'y' || event.shiftKey ? redo() : undo()
        }
    }

    // Rich text keeps its own history: the tags the browser formats with are swapped for others,
    // which the browser's own undo doesn't know about.
    const snapshot = () => {
        const { element } = activeEdit
        const range = window.getSelection()?.rangeCount ? window.getSelection().getRangeAt(0) : null
        const isInside = range && element.contains(range.startContainer) && element.contains(range.endContainer)

        return {
            html: element.innerHTML,
            selection: isInside
                ? [
                      textOffset(element, range.startContainer, range.startOffset),
                      textOffset(element, range.endContainer, range.endOffset),
                  ]
                : null,
        }
    }

    // Typing in quick succession is one step; anything else is a step of its own.
    const recordHistory = (isTyping) => {
        const history = activeEdit.history
        const isSameStep = isTyping && history.isTyping && Date.now() - history.recordedAt < 1000

        history.entries = history.entries.slice(0, history.index + (isSameStep ? 0 : 1))
        history.entries.push(snapshot())
        history.index = history.entries.length - 1
        history.isTyping = isTyping
        history.recordedAt = Date.now()
    }

    const restoreHistory = (index) => {
        const { history, element } = activeEdit
        const entry = history.entries[index]

        history.index = index
        history.isTyping = false
        element.innerHTML = entry.html

        if (entry.selection) {
            const range = document.createRange()

            range.setStart(...pointAt(element, entry.selection[0]))
            range.setEnd(...pointAt(element, entry.selection[1]))
            window.getSelection()?.removeAllRanges()
            window.getSelection()?.addRange(range)
        }

        activeEdit.hasChanged = true
        postValue()
        postFormatState()
    }

    const undo = () => activeEdit?.history.index > 0 && restoreHistory(activeEdit.history.index - 1)

    const redo = () =>
        activeEdit?.history.index < activeEdit?.history.entries.length - 1 &&
        restoreHistory(activeEdit.history.index + 1)

    // Undo and redo from the browser's own menus.
    const handleBeforeInput = (event) => {
        if (!['historyUndo', 'historyRedo'].includes(event.inputType)) return

        event.preventDefault()
        event.inputType === 'historyUndo' ? undo() : redo()
    }

    // Set while the selection changes by selectPlaceholder itself.
    let isSelectingPlaceholder = false

    // The label an empty field shows stays selected until something is typed, which replaces all of it.
    const selectPlaceholder = () => {
        if (!activeEdit?.field.empty || activeEdit.hasChanged || activeEdit.isHeld) return

        const { element } = activeEdit
        const selection = window.getSelection()
        const selected = selection?.rangeCount ? selection.getRangeAt(0).toString() : ''

        if (!selection || selected.trim() === element.textContent.trim()) return

        isSelectingPlaceholder = true
        selection.selectAllChildren(element)
    }

    const keepPlaceholderSelected = () => {
        if (isSelectingPlaceholder) {
            isSelectingPlaceholder = false

            return
        }

        selectPlaceholder()
    }

    const startEditing = (element, field, hit, event) => {
        const isRich = field.type === 'rich'
        const textNode = isRich ? null : element.firstChild
        const original = textNode ? textNode.data : element.innerHTML
        // Ends this edit only: by the time the element loses focus, another one may have started.
        const handleBlur = () => {
            // Held while the editor types a link URL outside the preview.
            if (activeEdit?.element === element && !activeEdit.isHeld) finishEditing(true)
        }

        activeEdit = { element, textNode, original, field, hasChanged: false, handleBlur }
        setInsertTarget(null)

        if (isRich) {
            element.contentEditable = 'true'
            // Enter should start a <p> like the rich editor does, not a <div>.
            document.execCommand('defaultParagraphSeparator', false, 'p')
        } else {
            try {
                element.contentEditable = 'plaintext-only'
            } catch {
                element.contentEditable = 'true'
            }
        }

        element.focus()

        if (field.empty) {
            selectPlaceholder()
        } else if (hit) {
            placeCaretAt(hit.textNode, event.clientX, event.clientY)
        }
        element.addEventListener('input', handleInput)
        element.addEventListener('keydown', handleKeydown)
        element.addEventListener('blur', handleBlur)
        // Outlined while it is edited, also rich text that is outlined per element otherwise.
        element.setAttribute('data-preview-editing', '')

        if (isRich) {
            activeEdit.history = { entries: [], index: -1, isTyping: false, recordedAt: 0 }
            recordHistory(false)
            element.addEventListener('beforeinput', handleBeforeInput)
        }

        postToEditor({
            type: 'filament-preview:edit-start',
            path: field.path,
            toolbar: isRich ? (field.toolbar ?? []) : null,
        })
        postToEditor({ type: 'filament-preview:reveal-field', path: field.path })
        postFormatState()
    }

    // The selection of a rich text while the editor types a link URL outside the preview.
    let heldRange = null

    const selectedLink = () => {
        const node = window.getSelection()?.anchorNode
        const element = node instanceof Element ? node : node?.parentElement

        return activeEdit?.element.contains(element) ? element.closest('a[href]') : null
    }

    const blockTag = () => String(document.queryCommandValue('formatBlock')).toLowerCase()

    // Tells the toolbar in the editor the active buttons, the link at the caret and where the text is.
    const postFormatState = () => {
        if (activeEdit?.field.type !== 'rich') return

        const active = Object.entries(FORMAT_COMMANDS)
            .filter(([, [command, value]]) =>
                value ? blockTag() === value : !FORMAT_ACTIONS.includes(command) && document.queryCommandState(command),
            )
            .map(([name]) => name)
        const link = selectedLink()
        const { top, bottom, left, right } = activeEdit.element.getBoundingClientRect()

        postToEditor({
            type: 'filament-preview:format-state',
            active: link ? [...active, 'link'] : active,
            link: link?.getAttribute('href') ?? null,
            rect: { top, bottom, left, right },
        })
    }

    let formatStateFrame = 0

    const scheduleFormatState = () => {
        cancelAnimationFrame(formatStateFrame)
        formatStateFrame = requestAnimationFrame(postFormatState)
    }

    const restoreHeldSelection = () => {
        if (!activeEdit) return

        activeEdit.isHeld = false
        activeEdit.element.focus()

        if (heldRange) {
            window.getSelection()?.removeAllRanges()
            window.getSelection()?.addRange(heldRange)
            heldRange = null
        }
    }

    const holdEdit = () => {
        if (!activeEdit) return

        const selection = window.getSelection()

        activeEdit.isHeld = true
        heldRange = selection?.rangeCount ? selection.getRangeAt(0).cloneRange() : null
    }

    const applyFormat = (name, url) => {
        if (activeEdit?.field.type !== 'rich') return

        restoreHeldSelection()

        if (name === 'undo' || name === 'redo') {
            name === 'undo' ? undo() : redo()

            return
        }

        if (name === 'link') {
            const link = selectedLink()

            // A link is changed as a whole, also when only the caret is in it.
            if (link && window.getSelection()?.isCollapsed) {
                const range = document.createRange()
                range.selectNodeContents(link)
                window.getSelection().removeAllRanges()
                window.getSelection().addRange(range)
            }

            if (SCRIPT_URL.test(url ?? '')) return

            document.execCommand(url ? 'createLink' : 'unlink', false, url || undefined)
        } else if (FORMAT_COMMANDS[name]) {
            const [command, value] = FORMAT_COMMANDS[name]

            // A heading, quote or code block that is set already turns back into a paragraph.
            document.execCommand(command, false, value && `<${blockTag() === value ? 'p' : value}>`)
        }

        postFormatState()
    }

    const handleClick = (event) => {
        // Back in the preview while a link URL was being typed in the editor: drop that.
        if (activeEdit?.isHeld) {
            activeEdit.isHeld = false
            heldRange = null
            postToEditor({ type: 'filament-preview:link-cancel' })
        }

        const inserter = event.target.closest?.('[data-preview-insert]')

        if (inserter) {
            event.preventDefault()
            event.stopPropagation()

            if (insertTarget) {
                const { top, bottom, left, right } = inserter.getBoundingClientRect()

                postToEditor({
                    type: 'filament-preview:add-item',
                    path: insertTarget.dataset.previewItem,
                    position: inserter.dataset.previewInsert,
                    rect: { top, bottom, left, right },
                })
            }

            return
        }

        const hit = markedTextAt(event.clientX, event.clientY)
        const element = hit?.element ?? event.target.closest('[data-preview-field]')

        if (!element) {
            const target = targetAt(event.clientX, event.clientY, !activeEdit)
            const imageField = target?.image && getFields()?.[target.image.dataset.previewImage ?? '']

            if (imageField) {
                // Opens the picker of the field in the editor, as clicking the image there does.
                event.preventDefault()
                event.stopPropagation()
                finishEditing(true)
                postToEditor({
                    type: 'filament-preview:open-image',
                    path: imageField.path,
                    attachment: imageField.attachment,
                })

                return
            }

            const entryId = target?.entry?.dataset.previewEntry
            const item = event.target.closest('[data-preview-item]')

            if (entryId) {
                // Open the record in its own editor instead of following its link.
                event.preventDefault()
                event.stopPropagation()
                postToEditor({ type: 'filament-preview:open-entry', id: entryId })
            } else if (item && !event.target.closest(`a[href], ${CONTROLS}`)) {
                // Open the item in the form, such as a block in its builder.
                event.preventDefault()
                event.stopPropagation()
                postToEditor({ type: 'filament-preview:reveal-item', path: item.dataset.previewItem })
            } else if (!canOpenOtherPages && event.target.closest('a[href]')) {
                event.preventDefault()
                event.stopPropagation()
            }

            return
        }

        // Editing text inside a link or button must not trigger it.
        event.preventDefault()
        event.stopPropagation()

        if (activeEdit?.element.contains(element)) {
            // A covering link keeps the browser from moving the caret; a selection stays.
            if (hit && window.getSelection()?.isCollapsed) {
                placeCaretAt(hit.textNode, event.clientX, event.clientY)
            }

            return
        }

        const fieldId = (hit && fieldIdsByTextNode.get(hit.textNode)) || element.dataset.previewField
        const field = getFields()?.[fieldId ?? '']

        if (!field) return

        // A covering link keeps focus on the text being edited when the click lands
        // elsewhere in its card, so it never blurs: finish it here.
        finishEditing(true)

        // The text of a button or link: edit its text, URL and settings together.
        if (field.link && element.closest('a[href], button')) {
            postToEditor({ type: 'filament-preview:edit-link', path: field.path })

            return
        }

        if (field.type === 'rich') {
            const container = field.document ? documentElementOf(fieldId) : showsOnly(element, fieldId) && element

            if (container) {
                startEditing(container, field, hit, event)
            } else {
                postToEditor({ type: 'filament-preview:focus-field', path: field.path })
            }

            return
        }

        const holdsOnlyThisField =
            !element.hasAttribute('data-preview-mixed') &&
            element.childNodes.length === 1 &&
            element.firstChild instanceof Text

        if (holdsOnlyThisField) {
            startEditing(element, field, hit, event)
        } else {
            postToEditor({ type: 'filament-preview:focus-field', path: field.path })
        }
    }

    // Escape closes the overlay of a linked record, unless the page or inline editing used it.
    const handleEscape = (event) => {
        if (event.key === 'Escape' && !activeEdit && !event.defaultPrevented) {
            postToEditor({ type: 'filament-preview:escape' })
        }
    }

    // Mod+S saves the record. Caught before the page sees it, as widgets such as maps stop keys.
    const handleSave = (event) => {
        if (event.key?.toLowerCase() !== 's' || !hasModifierKey(event)) return

        // Instead of the browser's own Save Page.
        event.preventDefault()

        // Ends inline editing first, which sends the last change.
        activeEdit?.element.blur()
        postToEditor({ type: 'filament-preview:save' })
    }

    const handleMessage = (event) => {
        if (event.origin !== window.location.origin || event.source !== window.parent) return

        if (event.data?.type === 'filament-preview:refresh') {
            reload()
        } else if (event.data?.type === 'filament-preview:show-item') {
            pendingItemPath = event.data.path
            showPendingItem()
        } else if (event.data?.type === 'filament-preview:highlight') {
            highlight(event.data.path, event.data.scroll !== false)
        } else if (event.data?.type === 'filament-preview:format') {
            applyFormat(event.data.name, event.data.url)
        } else if (event.data?.type === 'filament-preview:hold') {
            holdEdit()
        } else if (event.data?.type === 'filament-preview:release') {
            restoreHeldSelection()
        }
    }

    let scrollFrame = 0

    // Also a scrolling element in the page, which moves what is outlined and the text being edited.
    const handleScroll = () => {
        cancelAnimationFrame(scrollFrame)
        scrollFrame = requestAnimationFrame(() => {
            showHoverMarks()
            postFormatState()
        })
    }

    const removeStyles = isInEditor ? injectStyles() : () => {}

    // Content can render after load (lazy components), so watch the DOM.
    markEditableText()
    const observer = new MutationObserver(markEditableText)
    // An image that gets another file only changes its src or srcset.
    observer.observe(document.documentElement, {
        childList: true,
        characterData: true,
        subtree: true,
        attributeFilter: ['src', 'srcset'],
    })

    if (isInEditor) {
        document.addEventListener('click', handleClick, true)
        document.addEventListener('pointermove', handlePointerMove)
        document.documentElement.addEventListener('pointerleave', handlePointerLeave)
        document.addEventListener('keydown', handleEscape)
        document.addEventListener('keydown', handleSave, true)
        document.addEventListener('selectionchange', scheduleFormatState)
        document.addEventListener('selectionchange', keepPlaceholderSelected)
        document.addEventListener('scroll', handleScroll, { capture: true, passive: true })
        window.addEventListener('message', handleMessage)
    }

    const editor = {
        destroy() {
            if (window.filamentPreviewInlineEditor === editor) window.filamentPreviewInlineEditor = null

            finishEditing(true)
            removeStyles()
            observer.disconnect()
            document.removeEventListener('click', handleClick, true)
            document.removeEventListener('pointermove', handlePointerMove)
            document.documentElement.removeEventListener('pointerleave', handlePointerLeave)
            handlePointerLeave()
            document.removeEventListener('keydown', handleEscape)
            document.removeEventListener('keydown', handleSave, true)
            document.removeEventListener('selectionchange', scheduleFormatState)
            document.removeEventListener('selectionchange', keepPlaceholderSelected)
            document.removeEventListener('scroll', handleScroll, { capture: true })
            window.removeEventListener('message', handleMessage)
            cancelAnimationFrame(scrollFrame)
            itemLabel.remove()
            hoverOutline.remove()
            inserters.forEach((inserter) => inserter.remove())
            insertLine.remove()
        },
    }

    window.filamentPreviewInlineEditor = editor

    // Tells the editor once the page has rendered (it has text and stopped changing), so a refresh
    // can take the place of the previous page.
    const startedAt = Date.now()
    let changedAt = startedAt
    const renderWatcher = new MutationObserver(() => (changedAt = Date.now()))

    renderWatcher.observe(document.documentElement, { childList: true, characterData: true, subtree: true })

    // A front-end that throws while it renders, such as on the label of an empty field, can leave the page blank.
    let hasThrown = false
    const handleError = () => (hasThrown = true)

    window.addEventListener('error', handleError)

    const announceReady = () => {
        const isRendered =
            document.readyState === 'complete' && document.body?.innerText.trim() !== '' && Date.now() - changedAt > 150

        if (!isRendered && Date.now() - startedAt < 3000) {
            setTimeout(announceReady, 50)

            return
        }

        renderWatcher.disconnect()
        window.removeEventListener('error', handleError)

        // An editor the front-end started itself takes over, and says so itself.
        if (window.filamentPreviewInlineEditor === editor) {
            postToEditor({
                type: 'filament-preview:ready',
                softReload: reload !== reloadPage,
                failed: hasThrown && document.body?.innerText.trim() === '',
            })
        }
    }

    announceReady()

    return editor
}
