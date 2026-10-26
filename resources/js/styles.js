const STYLE_ID = 'filament-preview-styles'

// The rules for the page's own elements are in a layer that comes before the site's CSS, so any
// rule of the site wins, also one in a layer, such as Tailwind's utilities. Set
// --filament-preview-accent in the site's CSS to change the colour.
const CSS = `
@layer filament-preview {
    [data-preview-field] {
        cursor: text;
    }

    /* data-preview-hover marks what a click would act on, which :hover can't tell for stretched links. */
    [data-preview-field][data-preview-hover] {
        outline: 2px dashed var(--filament-preview-accent, #f59e0b);
        outline-offset: 4px;
    }

    /* Another record, which opens in its own editor, and an image that opens the picker of its field. */
    [data-preview-entry]:not([data-preview-field]),
    img[data-preview-image] {
        cursor: pointer;
    }

    /* A block of the page, such as an item of a content builder, which opens in the form. */
    [data-preview-block][data-preview-hover] {
        cursor: pointer;
    }

    /* The text of the field that has focus in the form. */
    [data-preview-active] {
        outline: 2px solid var(--filament-preview-accent, #f59e0b);
        outline-offset: 4px;
    }

    /* Gradient text makes the caret transparent too, so give it its own colour. */
    [data-preview-editing] {
        outline: 2px solid var(--filament-preview-accent, #f59e0b);
        outline-offset: 4px;
        caret-color: var(--filament-preview-accent, #f59e0b);
    }
}

/* The preview's own elements, outside the layer so the site's resets don't reach them. */

/* Outlines a record, image or block under the pointer. A layer on top of the page, as what is
   in a card can cover an outline of the card itself, and a slider can clip one around it. */
div[data-preview-hover-outline] {
    position: fixed;
    z-index: 2147483646;
    box-sizing: border-box;
    border: 3px dashed var(--filament-preview-accent, #f59e0b);
    pointer-events: none;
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
    // First, so its layer comes before the site's.
    document.head.prepend(style)

    return () => style.remove()
}
