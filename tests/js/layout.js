// happy-dom doesn't lay pages out, so these helpers give elements, texts and ::before/::after the boxes
// and computed styles a browser would, and decide which elements are under the point.

const DEFAULT_STYLE = {
    backgroundColor: 'rgba(0, 0, 0, 0)',
    backgroundImage: 'none',
    opacity: '1',
    visibility: 'visible',
    display: 'block',
    position: 'static',
    transform: 'none',
    translate: 'none',
    scale: 'none',
    rotate: 'none',
    filter: 'none',
    perspective: 'none',
    boxSizing: 'content-box',
    content: 'normal',
    width: 'auto',
    height: 'auto',
    left: 'auto',
    top: 'auto',
}

const PSEUDO_STYLE = { ...DEFAULT_STYLE, content: 'none' }

let state

const toRect = ({ left, top, width, height }) => ({
    left,
    top,
    width,
    height,
    right: left + width,
    bottom: top + height,
    x: left,
    y: top,
})

const firstText = (element) => {
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT)

    while (walker.nextNode()) {
        if (walker.currentNode.textContent.trim() !== '') return walker.currentNode
    }

    throw new Error(`No text in ${element.outerHTML}`)
}

/** Starts a page without boxes or styles, and counts the computed styles read from then on. */
export const resetLayout = () => {
    state = {
        boxes: new Map(),
        texts: new Map(),
        styles: new Map(),
        offsetParents: new Map(),
        stack: [],
        styleReads: 0,
    }
}

/** The border box of an element. */
export const box = (element, rect) => state.boxes.set(element, toRect(rect))

/** The box of the first text in an element. */
export const textBox = (element, rect) => state.texts.set(firstText(element), toRect(rect))

/** Computed style values of an element, or of its ::before or ::after. */
export const style = (element, values, pseudo = '') => {
    if (!state.styles.has(element)) state.styles.set(element, {})

    Object.assign((state.styles.get(element)[pseudo] ??= {}), values)
}

/** The offsetParent the browser would report, which only older code reads. */
export const offsetParent = (element, parent) => state.offsetParents.set(element, parent)

/** The elements under the point, topmost first, as elementsFromPoint() reports them. */
export const stack = (...elements) => {
    state.stack = elements
}

export const styleReads = () => state.styleReads

export const installLayout = () => {
    resetLayout()

    document.elementsFromPoint = () => state.stack
    Element.prototype.getBoundingClientRect = function () {
        return state.boxes.get(this) ?? toRect({ left: 0, top: 0, width: 0, height: 0 })
    }
    Element.prototype.getClientRects = function () {
        return state.boxes.has(this) ? [state.boxes.get(this)] : []
    }
    Range.prototype.getClientRects = function () {
        return state.texts.has(this.startContainer) ? [state.texts.get(this.startContainer)] : []
    }
    Range.prototype.getBoundingClientRect = function () {
        return state.texts.get(this.startContainer) ?? toRect({ left: 0, top: 0, width: 0, height: 0 })
    }
    Object.defineProperty(HTMLElement.prototype, 'offsetParent', {
        configurable: true,
        get() {
            return state.offsetParents.get(this) ?? null
        },
    })
    window.getComputedStyle = (element, pseudo) => {
        state.styleReads++

        const key = pseudo ?? ''

        return { ...(key ? PSEUDO_STYLE : DEFAULT_STYLE), ...(state.styles.get(element)?.[key] ?? {}) }
    }
}
