const STYLE_ID = 'filament-preview-styles'

// The rules for the page's own elements are in a layer that comes before the site's CSS, so any
// rule of the site wins, also one in a layer, such as Tailwind's utilities. Set
// --filament-preview-accent in the site's CSS to change the colour.
const CSS = `
@layer filament-preview {
    [data-preview-field] {
        cursor: text;
    }

    /* The label an empty field shows in its place, until it is edited. Every other outline wins. */
    :where([data-preview-empty]:not([data-preview-editing], [data-preview-editing] *)) {
        opacity: 0.5;
        outline: 1px dashed var(--filament-preview-accent, #f59e0b);
        outline-offset: 4px;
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

    /* An item of a builder or repeater, such as a block of the page, which opens in the form. */
    [data-preview-item][data-preview-hover] {
        cursor: pointer;
    }

    /* The text of the field that has focus in the form, and an item that was just added. */
    [data-preview-active],
    [data-preview-added] {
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

/* Outlines a record, image or item under the pointer. A layer on top of the page, as what is
   in a card can cover an outline of the card itself, and a slider can clip one around it. */
div[data-preview-hover-outline] {
    position: fixed;
    z-index: 2147483646;
    box-sizing: border-box;
    border: 3px dashed var(--filament-preview-accent, #f59e0b);
    pointer-events: none;
}

div[data-preview-item-name] {
    position: fixed;
    z-index: 2147483647;
    padding: 0.125rem 0.5rem;
    border-radius: 0.25rem;
    background: var(--filament-preview-accent, #f59e0b);
    color: #fff;
    font: 500 12px/1.5 ui-sans-serif, system-ui, sans-serif;
    pointer-events: none;
}

/* Adds an item before or after the one under the pointer, centred on its edge. */
div[data-preview-insert] {
    position: fixed;
    z-index: 2147483647;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    width: 24px;
    height: 24px;
    margin: -12px 0 0 -12px;
    padding: 0;
    border: 2px solid #fff;
    border-radius: 9999px;
    background: var(--filament-preview-accent, #f59e0b);
    color: #fff;
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.3);
    cursor: pointer;
    transition: transform 75ms;
}

div[data-preview-insert]:hover {
    transform: scale(1.15);
}

div[data-preview-insert] svg {
    display: block;
    width: 16px;
    height: 16px;
}

div[data-preview-insert-line] {
    position: fixed;
    z-index: 2147483646;
    background: var(--filament-preview-accent, #f59e0b);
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
