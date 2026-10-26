// Decodes the invisible markers added by VanOns\FilamentPreview\Support\PreviewMarker: field markers
// on form values, entry markers on the titles of other records.
const START = String.fromCodePoint(0x2062)
const ENTRY_START = String.fromCodePoint(0x2064)
const END = String.fromCodePoint(0x2063)
const DIGITS = [0x200c, 0x200d, 0x2060, 0xfeff].map((codePoint) => String.fromCodePoint(codePoint))
// An alternation rather than a character class: U+200D is a joiner, which would merge
// with its neighbours inside a class.
const ENCODED = `((?:${DIGITS.join('|')}){16})`
const MARKER_PATTERN = new RegExp(`${START}${ENCODED}${END}`, 'g')
const ENTRY_MARKER_PATTERN = new RegExp(`${ENTRY_START}${ENCODED}${END}`, 'g')
// Also a marker cut off by a length limit, such as Str::limit().
const ANY_MARKER_PATTERN = new RegExp(`(?:${START}|${ENTRY_START})(?:${DIGITS.join('|')}){0,16}${END}?`, 'g')

const decode = (encoded) => {
    let id = ''

    for (let i = 0; i < encoded.length; i += 2) {
        id += (DIGITS.indexOf(encoded[i]) * 4 + DIGITS.indexOf(encoded[i + 1])).toString(16)
    }

    return id
}

/**
 * Whether a piece of text contains a field or entry marker.
 *
 * @param {string} text
 * @returns {boolean}
 */
export const hasPreviewMarker = (text) => text.includes(START) || text.includes(ENTRY_START)

/**
 * Removes all field and entry markers from a piece of text. Use this where a
 * previewed value is used as something other than visible text.
 *
 * @param {string} text
 * @returns {string}
 */
export const stripPreviewMarkers = (text) => text.replace(ANY_MARKER_PATTERN, '')

/**
 * The field ids encoded in a piece of text, in order of appearance.
 *
 * @param {string} text
 * @returns {string[]}
 */
export const readPreviewMarkers = (text) => [...text.matchAll(MARKER_PATTERN)].map(([, encoded]) => decode(encoded))

/**
 * The entry ids encoded in a piece of text, in order of appearance.
 *
 * @param {string} text
 * @returns {string[]}
 */
export const readEntryMarkers = (text) => [...text.matchAll(ENTRY_MARKER_PATTERN)].map(([, encoded]) => decode(encoded))
