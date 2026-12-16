import { DOCUMENT_BLOCKS, SEMANTIC_TAGS } from './constants.js'
import { sanitize, sanitizeOptions } from './sanitize.js'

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
 * The HTML of edited rich text, with only the tags and attributes the field may contain: not
 * those the preview or the front-end added, such as classes and ids, nor what was pasted.
 *
 * @param {HTMLElement} element
 * @param {boolean} isBlock Whether the element is itself the one block of the document.
 * @param {import('./sanitize.js').SanitizeOptions} options
 * @returns {string}
 */
export const readHtml = (element, isBlock, options) => {
    const clone = sanitize(element.cloneNode(true), options)
    const tag = element.tagName.toLowerCase()

    return isBlock ? `<${tag}>${clone.innerHTML}</${tag}>` : clone.innerHTML
}

/**
 * @param {HTMLElement} element
 * @param {PreviewField} field
 * @param {{ tags?: string[], alignment?: boolean }} kept What rich text held before it was edited, see {@see describeRichText()}.
 * @returns {string}
 */
export const readValue = (element, field, kept = {}) => {
    if (field.type === 'rich') {
        return readHtml(
            element,
            Boolean(field.document) && element.matches(DOCUMENT_BLOCKS),
            sanitizeOptions(field.toolbar ?? [], kept),
        )
    }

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
 * The text node inside an element closest to a point within its box, and its
 * distance to the point. Closest rather than under it, so a click between two
 * lines still counts.
 *
 * @returns {{ textNode: Text, distance: number } | null}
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

    return closest && { textNode: closest, distance: closestDistance }
}

// Fully transparent as computed: `transparent`, `rgba(..., 0)`, or a colour function with `/ 0` such as
// `oklab(0 0 0 / 0)`, which Tailwind's `bg-black/0` computes to.
const TRANSPARENT = /^transparent$|^rgba\(.*,\s*0(\.0+)?\)$|\/\s*0(\.0+)?%?\s*\)$/

const paints = (style) => style.backgroundImage !== 'none' || !TRANSPARENT.test(style.backgroundColor.trim())

// Elements that show content of their own rather than text, such as an image laid over a heading.
const REPLACED = 'img, video, canvas, iframe, object, embed, svg'

const px = (value) => Number.parseFloat(value) || 0

const isInvisible = (style) => Number.parseFloat(style.opacity) === 0 || style.visibility !== 'visible'

/** Whether an element or one of its ancestors is fully transparent, such as a closed dropdown. */
const isFaded = (element, styleOf) => {
    for (let node = element; node instanceof Element; node = node.parentElement) {
        if (Number.parseFloat(styleOf(node).opacity) === 0) return true
    }

    return false
}

const isTransformed = (style) =>
    style.transform !== 'none' || style.translate !== 'none' || style.scale !== 'none' || style.rotate !== 'none'

/**
 * Whether a positioned ::before or ::after covers a point, from its computed offsets, size and
 * margins against its containing block, since the browser has no rect for it. When its place
 * isn't certain, such as with a transform on it or between it and its containing block, it
 * doesn't count: a missed cover only lets hidden text be clicked, while a false one makes
 * visible text uneditable.
 */
const pseudoCoversPoint = (element, style, x, y, styleOf) => {
    if (isTransformed(style)) return false

    let container = null

    for (let node = element; node instanceof Element; node = node.parentElement) {
        const nodeStyle = styleOf(node)

        if (isTransformed(nodeStyle) || nodeStyle.filter !== 'none' || nodeStyle.perspective !== 'none') return false

        if (style.position === 'absolute' && nodeStyle.position !== 'static') {
            container = node
            break
        }
    }

    const origin = container
        ? {
              left: container.getBoundingClientRect().left + container.clientLeft - container.scrollLeft,
              top: container.getBoundingClientRect().top + container.clientTop - container.scrollTop,
          }
        : style.position === 'fixed'
          ? { left: 0, top: 0 }
          : { left: -window.scrollX, top: -window.scrollY }
    const isBorderBox = style.boxSizing === 'border-box'
    const width =
        px(style.width) +
        (isBorderBox
            ? 0
            : px(style.paddingLeft) + px(style.paddingRight) + px(style.borderLeftWidth) + px(style.borderRightWidth))
    const height =
        px(style.height) +
        (isBorderBox
            ? 0
            : px(style.paddingTop) + px(style.paddingBottom) + px(style.borderTopWidth) + px(style.borderBottomWidth))
    const left = origin.left + px(style.left) + px(style.marginLeft)
    const top = origin.top + px(style.top) + px(style.marginTop)

    return rectContains({ left, top, right: left + width, bottom: top + height }, x, y)
}

/**
 * Whether an element hides what is below it at a point. The browser also reports the element for
 * a point on its ::before or ::after, such as the ::after of a stretched link that covers a whole
 * card, so its own background and content only count within its own box, and those of a
 * positioned ::before or ::after only within theirs. Nothing invisible counts, such as a hover
 * overlay with opacity 0.
 */
const coversPoint = (element, x, y, styleOf) => {
    if (isFaded(element, styleOf)) return false

    const isInBox = [...element.getClientRects()].some((rect) => rectContains(rect, x, y))
    const style = styleOf(element)

    if (isInBox && !isInvisible(style) && (element.matches(REPLACED) || element instanceof SVGElement || paints(style)))
        return true

    return ['::before', '::after'].some((pseudo) => {
        const pseudoStyle = styleOf(element, pseudo)

        if (
            pseudoStyle.content === 'none' ||
            pseudoStyle.display === 'none' ||
            isInvisible(pseudoStyle) ||
            !paints(pseudoStyle)
        )
            return false

        return pseudoStyle.position === 'absolute' || pseudoStyle.position === 'fixed'
            ? pseudoCoversPoint(element, pseudoStyle, x, y, styleOf)
            : isInBox
    })
}

/**
 * The marked text at a point. The topmost marked text wins, unless the point
 * isn't on its text but is on that of one below it, such as a heading below
 * the padding of a paragraph that overlaps it, or the text of a card below its
 * stretched link (whose ::after covers the whole card). Text hidden behind an
 * element with a background, such as a sticky header, never wins.
 *
 * @returns {{ element: HTMLElement, textNode: Text } | null}
 */
export const markedTextAt = (x, y) => {
    const elements = document.elementsFromPoint(x, y)
    const seen = new Set()
    const covers = new Map()
    const styles = new Map()
    // Computed styles are read once per call, as the same elements are checked for every marked text below them.
    const styleOf = (node, pseudo = '') => {
        if (!styles.has(node)) styles.set(node, new Map())

        const cache = styles.get(node)

        if (!cache.has(pseudo)) cache.set(pseudo, window.getComputedStyle(node, pseudo || null))

        return cache.get(pseudo)
    }
    let topmost = null

    for (const [index, element] of elements.entries()) {
        const marked = element.closest('[data-preview-field]')

        if (!marked || seen.has(marked)) continue

        seen.add(marked)

        // Anything painted above this text that isn't part of it, nor contains it, hides it if it has a background.
        const isCovered = elements.slice(0, index).some((above) => {
            if (marked.contains(above) || above.contains(marked)) return false

            if (!covers.has(above)) covers.set(above, coversPoint(above, x, y, styleOf))

            return covers.get(above)
        })

        if (isCovered) break

        const hit = textNodeAt(marked, x, y)

        if (hit?.distance === 0) return { element: marked, textNode: hit.textNode }

        topmost ??= hit && { element: marked, textNode: hit.textNode }
    }

    return topmost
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
