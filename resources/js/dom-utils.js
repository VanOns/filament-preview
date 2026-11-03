import { DOCUMENT_BLOCKS, SEMANTIC_TAGS } from './constants.js'

/**
 * @typedef {import('./index.d.ts').PreviewField} PreviewField
 * @typedef {import('./index.d.ts').PreviewFields} PreviewFields
 */

/**
 * Swaps the tags the browser formats with for the ones the rich editor uses, keeping the
 * selection on the same text.
 *
 * @param {HTMLElement} element
 */
export const toSemanticTags = (element) => {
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
export const textOffset = (root, node, offset) => {
    const range = document.createRange()

    range.selectNodeContents(root)
    range.setEnd(node, offset)

    return range.toString().length
}

/** The point at a position in an element, counted in characters of its text. */
export const pointAt = (root, position) => {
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

/**
 * The file paths in the URLs an image loads, decoded: an image is matched to
 * its field by the path of its file, as its URL can't carry a marker.
 *
 * @param {HTMLImageElement} image
 * @returns {string[]}
 */
export const imageFilePaths = (image) =>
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
export const readFieldsFromDocument = () => {
    const element = document.getElementById('filament-preview-fields')

    return element ? JSON.parse(element.textContent) : {}
}

export const postToEditor = (message) => window.parent.postMessage(message, window.location.origin)

export const reloadPage = () => window.location.reload()

// Command on macOS, Control elsewhere, like Filament's own key bindings.
export const isMac = /mac|iphone|ipad/i.test(navigator.userAgentData?.platform ?? navigator.platform)

export const hasModifierKey = (event) => (isMac ? event.metaKey : event.ctrlKey) && !event.altKey && !event.shiftKey

/**
 * Whether the editor is itself shown in the overlay of another preview. Only
 * that one record can be edited there, so other records and pages can't be
 * opened from it.
 *
 * @returns {boolean}
 */
export const isInOverlay = () => {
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
export const readText = (node) =>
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
export const readHtml = (element, isBlock) => {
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
export const readValue = (element, field) => {
    if (field.type === 'rich') return readHtml(element, Boolean(field.document) && element.matches(DOCUMENT_BLOCKS))

    const text = readText(element).replace(/\n$/, '')

    return field.type === 'multiline' ? text : text.replace(/\s*\n\s*/g, ' ')
}

/** The smallest element that contains all the given ones. */
export const commonAncestor = (elements) => {
    let ancestor = elements[0] ?? null

    while (ancestor && !elements.every((element) => ancestor.contains(element))) ancestor = ancestor.parentElement

    return ancestor
}

export const rectContains = (rect, x, y) => x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom

/** The squared distance from a point to a rect, 0 when the rect contains it. */
export const distanceTo = (rect, x, y) => {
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
export const textNodeAt = (element, x, y) => {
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
export const markedTextAt = (x, y) => {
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
export const placeCaretAt = (textNode, x, y) => {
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
