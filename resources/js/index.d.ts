/** A form field that can be edited inline in the preview. */
export interface PreviewField {
    /** Livewire state path of the field in the Filament form, for example `data.title`. */
    path: string
    type: 'text' | 'multiline' | 'rich' | 'image'
    /** For images: the path of the file it shows, which the preview finds the image by. */
    file?: string
    /** For images: the attachment the image shows. */
    attachment?: number | string | null
    /** Whether the text is the label of a button or link, edited together with its URL. */
    link?: boolean
    /** For rich text: whether it is a document, such as a rich editor storing JSON, with a marker in each text. */
    document?: boolean
    /** Whether the field is empty and shows its label instead, while the preview shows empty fields. */
    empty?: boolean
    /** For rich text: the buttons of its rich editor's toolbar the preview can apply. */
    toolbar?: string[]
    /** The builder and repeater items the field belongs to, such as a block of a page, outermost first. */
    items?: PreviewItem[]
}

/** An item of a builder or repeater in the form. */
export interface PreviewItem {
    /** Livewire state path of the item, for example `data.content.{uuid}`. */
    path: string
    /** Its label, as the builder or repeater shows it. Empty when it has none. */
    label: string
    /** Whether items can be added next to it. */
    addable: boolean
    /** The label of the add button of its builder or repeater. */
    addLabel: string
}

/** The inline-editable fields of the current preview: text fields by marker id, images by file path and field. */
export type PreviewFields = Record<string, PreviewField>

export interface InlineEditorOptions {
    /**
     * Returns the current inline-editable fields. Defaults to reading the
     * <x-filament-preview::fields /> Blade component.
     */
    getFields?: () => PreviewFields

    /**
     * Re-renders the preview after the form changed, such as Inertia's router.reload(). By
     * default, the page is loaded again next to this one, which takes its place once rendered.
     */
    reload?: () => void
}

export interface InlineEditor {
    /** Ends the current edit, stops inline editing and removes its styles. */
    destroy: () => void
}

/** Starts inline editing in the Filament split-view preview. Call it only while rendering a preview. */
export function createInlineEditor(options?: InlineEditorOptions): InlineEditor

/** Whether a piece of text contains a field or entry marker. */
export function hasPreviewMarker(text: string): boolean

/** Removes all field and entry markers from a piece of text. */
export function stripPreviewMarkers(text: string): string

/** The field ids encoded in a piece of text, in order of appearance. */
export function readPreviewMarkers(text: string): string[]

/** The entry ids encoded in a piece of text, in order of appearance. */
export function readEntryMarkers(text: string): string[]
