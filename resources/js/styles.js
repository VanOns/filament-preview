const STYLE_ID = 'filament-preview-styles'

// :where() keeps the specificity at zero, so any rule in the site's own CSS wins.
// Set --filament-preview-accent in the site's CSS to change the colour.
const CSS = `
:where([data-preview-field]) {
    cursor: text;
    border-radius: 0.125rem;
    outline-offset: 4px;
}

:where([data-preview-field][data-preview-hover]) {
    outline: 2px dashed var(--filament-preview-accent, #f59e0b);
}

/* data-preview-hover marks what a click would act on, which :hover can't tell for stretched links. */

/* Another record, which opens in its own editor. Inside its edges, as cards are often in a slider that clips them. */
:where([data-preview-entry]:not([data-preview-field])) {
    cursor: pointer;
    outline-offset: -3px;
}

:where([data-preview-entry]:not([data-preview-field])[data-preview-hover]) {
    outline: 3px dashed var(--filament-preview-accent, #f59e0b);
}

/* An image that opens the picker of its field. Images are often clipped, so the outline is inside. */
:where(img[data-preview-image]) {
    cursor: pointer;
    outline-offset: -3px;
}

:where(img[data-preview-image][data-preview-hover]) {
    outline: 3px dashed var(--filament-preview-accent, #f59e0b);
}

/* A block of the page, such as an item of a content builder, which opens in the form. */
:where([data-preview-block][data-preview-hover]) {
    outline: 2px dashed var(--filament-preview-accent, #f59e0b);
    outline-offset: -2px;
    cursor: pointer;
}

div[data-preview-block-name] {
    position: fixed;
    z-index: 2147483647;
    padding: 0.125rem 0.5rem;
    border-radius: 0.25rem;
    background: var(--filament-preview-accent, #f59e0b);
    color: #fff;
    font: 500 12px/1.5 ui-sans-serif, system-ui, sans-serif;
    pointer-events: none;
}

/* The text of the field that has focus in the form. */
:where([data-preview-active]) {
    outline: 2px solid var(--filament-preview-accent, #f59e0b);
}

/* Gradient text makes the caret transparent too, so give it its own colour. */
:where([data-preview-editing]) {
    outline: 2px solid var(--filament-preview-accent, #f59e0b);
    caret-color: var(--filament-preview-accent, #f59e0b);
}
`

/**
 * Adds the base styles for inline editing to the page, once.
 *
 * @returns {() => void} Removes the styles again.
 */
export const injectStyles = () => {
    if (document.getElementById(STYLE_ID)) {
        return () => {}
    }

    const style = document.createElement('style')
    style.id = STYLE_ID
    style.textContent = CSS
    document.head.append(style)

    return () => style.remove()
}
