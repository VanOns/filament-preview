// Text in these can carry markers (e.g. JSON-LD built from content) but can't be clicked.
export const NON_VISUAL_ELEMENTS = ['SCRIPT', 'STYLE', 'TITLE']

// A record title in one of these is a control of the page itself, such as a category filter,
// so it keeps working instead of opening the record.
export const CONTROLS = 'button, label, select, option, input, textarea'

// What clicking a record title opens the record from: the link or card it is in.
export const ENTRY_CONTAINERS = 'a, article, li'

// The rich editor buttons the preview applies, as the editing commands of the browser. The rich
// editor in the form turns the HTML they make into its own format.
export const FORMAT_COMMANDS = {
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
export const SEMANTIC_TAGS = { B: 'strong', I: 'em', STRIKE: 's' }

// Commands that do something once rather than switch a format on or off.
export const FORMAT_ACTIONS = ['insertHorizontalRule', 'removeFormat']

// Elements rich text formats its text with, which belong to the text being edited.
export const TEXT_FORMATTING = 'a, b, strong, i, em, u, s, del, sub, sup, code, mark, small'

// Blocks of a rich-text document. A document of one block is edited in that block itself.
export const DOCUMENT_BLOCKS = 'h1, h2, h3, h4, h5, h6, blockquote, pre, ul, ol'

// URLs that would run script when the link is followed.
export const SCRIPT_URL = /^\s*(javascript|data|vbscript):/i

// The icon of the buttons that add an item, Heroicons' mini plus.
export const PLUS_ICON =
    '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z"/></svg>'

// Attributes that can hold a marked value but can't be clicked.
export const TEXT_ATTRIBUTES = ['alt', 'title', 'aria-label', 'placeholder']
