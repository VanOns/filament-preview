// The tags each rich editor button makes, also those of the browser's own editing commands.
const TOOLBAR_TAGS = {
    bold: ['strong', 'b'],
    italic: ['em', 'i'],
    underline: ['u'],
    strike: ['s', 'del', 'strike'],
    subscript: ['sub'],
    superscript: ['sup'],
    link: ['a'],
    h1: ['h1'],
    h2: ['h2'],
    h3: ['h3'],
    blockquote: ['blockquote'],
    codeBlock: ['pre', 'code'],
    bulletList: ['ul', 'li'],
    orderedList: ['ol', 'li'],
    horizontalRule: ['hr'],
}

const ALIGN_BUTTONS = ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify']

// Every rich text has paragraphs and line breaks, whatever its toolbar.
const BASE_TAGS = ['p', 'br']

// Kept when the text had them before it was edited, so changing a word doesn't strip what the
// toolbar can't make, such as an image, a smaller heading or a block of Filament's rich editor.
const KEEPABLE_TAGS = [
    ...new Set(Object.values(TOOLBAR_TAGS).flat()),
    'h4',
    'h5',
    'h6',
    'img',
    'mark',
    'small',
    'span',
    'div',
    'details',
    'summary',
    'table',
    'colgroup',
    'col',
    'thead',
    'tbody',
    'tfoot',
    'tr',
    'th',
    'td',
    'figure',
    'figcaption',
]

// What text inside a single block, such as a heading, may contain.
const INLINE_TAGS = [
    'br',
    'strong',
    'b',
    'em',
    'i',
    'u',
    's',
    'del',
    'strike',
    'sub',
    'sup',
    'a',
    'code',
    'mark',
    'small',
]

// Removed with everything in them, rather than keeping their text.
const REMOVED_TAGS = [
    'script',
    'style',
    'template',
    'iframe',
    'object',
    'embed',
    'noscript',
    'svg',
    'math',
    'form',
    'input',
    'button',
    'select',
    'textarea',
    'link',
    'meta',
    'title',
]

// The attributes rich text keeps. Everything else, such as the ids and lazy loading the front-end
// renders with, is left out.
const ATTRIBUTES = {
    a: ['href', 'target', 'rel'],
    img: ['src', 'alt', 'width', 'height'],
    ol: ['start'],
    th: ['colspan', 'rowspan', 'colwidth'],
    td: ['colspan', 'rowspan', 'colwidth'],
}

// The attributes Filament's rich editor stores its own nodes with, such as mentions, merge tags,
// text colours, grids and custom blocks.
const EDITOR_ATTRIBUTES = [
    'data-type',
    'data-id',
    'data-label',
    'data-char',
    'data-config',
    'data-color',
    'data-cols',
    'data-col-span',
    'data-from-breakpoint',
]

// The classes Filament's rich editor recognises its nodes by.
const EDITOR_CLASSES = /^(lead|color|grid-layout|grid-layout-col|language-[\w-]+)$/

// The style properties Filament's rich editor stores, by the elements that may have them.
const EDITOR_STYLES = {
    '--color': 'span, mark',
    '--dark-color': 'span, mark',
    '--cols': 'div',
    '--col-span': 'div',
    width: 'img, col',
    height: 'img',
    'min-width': 'col',
}

const ALIGNABLE = 'p, h1, h2, h3, h4, h5, h6, blockquote, li'

const TEXT_ALIGN = /^(left|center|right|justify|start|end)$/i

// A value that can't load or run anything: no quotes or escapes, and only functions for colours and sizes,
// so no `url()` or `image-set()`.
const SAFE_STYLE_VALUE = /^[\w\s#%.,()/-]*$/
const SAFE_STYLE_FUNCTIONS =
    /^(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|var|calc|min|max|clamp|repeat|minmax)$/i

const isSafeStyleValue = (value) =>
    SAFE_STYLE_VALUE.test(value) &&
    [...value.matchAll(/([\w-]+)\s*\(/g)].every(([, name]) => SAFE_STYLE_FUNCTIONS.test(name)) &&
    !/(^|[^\w-])\(/.test(value)

// Kept in `rel`; others, such as a front-end's own, are left out.
const LINK_RELS = ['noopener', 'noreferrer', 'nofollow', 'ugc', 'sponsored', 'external']

const SAFE_PROTOCOLS = ['http:', 'https:', 'mailto:', 'tel:']

/**
 * Whether a link or image URL can't run script: only web, mail and phone URLs, or URLs relative
 * to the page. Parsed like the browser does when the link is followed, which ignores tabs,
 * line breaks and leading control characters, so `java\tscript:` is a script URL too. A relative
 * URL is resolved against a web URL rather than the page, which may itself be a file or blob.
 *
 * @param {string} value
 * @returns {boolean}
 */
export const isSafeUrl = (value) => {
    try {
        return SAFE_PROTOCOLS.includes(new URL(value, 'https://relative.invalid/').protocol)
    } catch {
        return false
    }
}

/**
 * @typedef {{ tags: Set<string>, alignment: boolean }} SanitizeOptions
 */

/**
 * What rich text with a toolbar may contain, plus what it held before it was edited.
 *
 * @param {string[]} toolbar The buttons of the field's toolbar.
 * @param {{ tags?: string[], alignment?: boolean }} kept See {@see describeRichText()}.
 * @param {{ inline?: boolean }} options Inline: for text inside a single block, such as a heading.
 * @returns {SanitizeOptions}
 */
export const sanitizeOptions = (toolbar = [], kept = {}, { inline = false } = {}) => {
    const tags = new Set([
        ...BASE_TAGS,
        ...toolbar.flatMap((button) => TOOLBAR_TAGS[button] ?? []),
        ...(kept.tags ?? []).filter((tag) => KEEPABLE_TAGS.includes(tag)),
    ])

    return {
        tags: inline ? new Set([...tags].filter((tag) => INLINE_TAGS.includes(tag))) : tags,
        alignment: !inline && (Boolean(kept.alignment) || toolbar.some((button) => ALIGN_BUTTONS.includes(button))),
    }
}

const declarationsOf = (style) =>
    style
        .split(';')
        .map((declaration) => declaration.split(':'))
        .filter((parts) => parts.length === 2)
        .map(([property, value]) => [property.trim().toLowerCase(), value.trim()])

/**
 * The tags and alignment of rich text before it is edited, which an edit keeps.
 *
 * @param {HTMLElement} element
 * @returns {{ tags: string[], alignment: boolean }}
 */
export const describeRichText = (element) => ({
    tags: [...new Set([...element.querySelectorAll('*')].map((node) => node.localName))],
    alignment: [...element.querySelectorAll('[style]')].some((node) =>
        declarationsOf(node.getAttribute('style')).some(
            ([property, value]) => property === 'text-align' && TEXT_ALIGN.test(value),
        ),
    ),
})

const sanitizeStyle = (element, style, options) =>
    declarationsOf(style)
        .filter(([property, value]) => {
            if (property === 'text-align')
                return options.alignment && element.matches(ALIGNABLE) && TEXT_ALIGN.test(value)

            return EDITOR_STYLES[property] && element.matches(EDITOR_STYLES[property]) && isSafeStyleValue(value)
        })
        .map(([property, value]) => `${property}: ${value}`)
        .join('; ')

const sanitizeAttributes = (element, options) => {
    for (const { name, value } of [...element.attributes]) {
        let kept = null

        if (name === 'class') {
            kept = value
                .split(/\s+/)
                .filter((token) => EDITOR_CLASSES.test(token))
                .join(' ')
        } else if (name === 'style') {
            kept = sanitizeStyle(element, value, options)
        } else if (name === 'href' || name === 'src') {
            kept = (ATTRIBUTES[element.localName] ?? []).includes(name) && isSafeUrl(value) ? value : null
        } else if (name === 'target') {
            kept = element.localName === 'a' && value === '_blank' ? value : null
        } else if (name === 'rel') {
            kept = value
                .split(/\s+/)
                .filter((rel) => LINK_RELS.includes(rel.toLowerCase()))
                .join(' ')
        } else if (EDITOR_ATTRIBUTES.includes(name) || (ATTRIBUTES[element.localName] ?? []).includes(name)) {
            kept = value
        }

        if (kept) {
            element.setAttribute(name, kept)
        } else {
            element.removeAttribute(name)
        }
    }

    // A link that opens in a new tab mustn't get access to the page that opened it.
    if (element.localName === 'a' && element.getAttribute('target') === '_blank') {
        const rels = (element.getAttribute('rel') ?? '').split(/\s+/).filter(Boolean)

        if (!rels.includes('noopener')) element.setAttribute('rel', [...rels, 'noopener'].join(' '))
    }
}

/**
 * Leaves only the tags and attributes rich text may contain in the children of a node. Other
 * tags are replaced by their content, and those that hold no text, such as scripts, are removed.
 * A span or div is kept only as a node of Filament's rich editor, such as a mention or a grid.
 *
 * @template {Node} T
 * @param {T} root
 * @param {SanitizeOptions} options
 * @returns {T}
 */
export const sanitize = (root, options) => {
    for (const node of [...root.childNodes]) {
        if (node.nodeType === Node.COMMENT_NODE || node.nodeType === Node.PROCESSING_INSTRUCTION_NODE) {
            node.remove()
            continue
        }

        if (node.nodeType !== Node.ELEMENT_NODE) continue

        if (REMOVED_TAGS.includes(node.localName)) {
            node.remove()
            continue
        }

        sanitize(node, options)

        if (options.tags.has(node.localName)) sanitizeAttributes(node, options)

        const isEditorNode = node.hasAttribute('data-type') || node.hasAttribute('class')

        if (!options.tags.has(node.localName) || (['span', 'div'].includes(node.localName) && !isEditorNode)) {
            // Blocks that run together inline, such as pasted paragraphs in a heading, keep a space between them.
            const isBlock = !INLINE_TAGS.includes(node.localName) && node.localName !== 'span'

            node.replaceWith(...node.childNodes, ...(isBlock && node.nextSibling ? [' '] : []))
        }
    }

    return root
}

/**
 * Pasted or dropped HTML with only what the field's toolbar can make. Parsed in a template, so
 * nothing in it runs or loads.
 *
 * @param {string} html
 * @param {string[]} toolbar
 * @param {{ inline?: boolean }} options Inline: pasted into a single block, such as a heading.
 * @returns {string}
 */
export const sanitizePastedHtml = (html, toolbar, options = {}) => {
    const template = document.createElement('template')

    template.innerHTML = html
    sanitize(template.content, sanitizeOptions(toolbar, {}, options))

    return template.innerHTML
}
