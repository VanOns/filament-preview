# Inline editing

Editors can click text in the preview and edit it right there. The change goes straight into the form in the
sidebar, and is saved with the rest of the record. No front-end changes are needed, see [Front-end](front-end.md).

## Editing

- Hovering editable text shows a dashed outline; clicking it places the cursor where you clicked.
- The form scrolls to the field you're editing, and opens the collapsed repeater items, builder blocks, sections and
  tabs around it. The field is outlined until you finish. The cursor stays in the preview.
- The other way around works too: while a field has focus in the form, the text it shows in the preview is outlined,
  and the preview scrolls to it when it's out of view.
- **Enter** finishes the edit. In multi-line and rich-text fields, Enter adds a line break or paragraph and
  **Cmd/Ctrl + Enter** finishes the edit.
- **Escape** cancels the edit and restores the original text.
- Clicking elsewhere finishes the edit.
- **Cmd + S** (macOS) or **Ctrl + S** saves the record, like the Save button of the form, also in the middle of an edit.
  It works anywhere in the preview.
- In rich-text fields, the browser's formatting shortcuts work, such as Cmd/Ctrl + B for bold. The rich editor in the
  form cleans up the HTML before it is saved.
- Clicking text inside a link or button edits the text instead of following the link.
- Text below something visible, such as a sticky header, an image or an icon laid over it, can't be clicked. An invisible
  layer, such as a stretched link or a hover overlay with `opacity: 0`, doesn't get in the way. A decorative image or
  SVG covers the text in its whole box: give it `pointer-events: none` to click the text below it. So does a layer with
  a partly transparent background, such as `bg-black/40`; the field can still be edited in the form.
- When an element shows more than just one field, for example an address made of a street, postcode and city, clicking
  it scrolls the form to that field, opens what's around it and focuses it instead.

## Which fields can be edited

Text inputs, textareas and rich editors can be edited inline, as long as they have a value: empty text isn't on the
page, so there is nothing to click, unless the preview [shows empty fields](#empty-fields). A field is left out when:

- it is disabled;
- it is a URL, email, phone, password or numeric input;
- its name matches one of the `inline_editing.excluded_fields` in the [configuration](../configuration.md), which by
  default covers slugs, URLs, paths, links, email addresses, alt texts, meta fields, JSON and icon names.

To decide per page, use the `InteractsWithPreview` trait on the page and override `isInlineEditable()`:

```php
use Filament\Forms\Components\Field;
use VanOns\FilamentPreview\Traits\InteractsWithPreview;
use VanOns\FilamentPreview\Support\PreviewState;

class EditProduct extends EditRecord
{
    use InteractsWithPreview;

    public function isInlineEditable(Field $field): bool
    {
        return PreviewState::isTextField($field) && $field->getName() !== 'price';
    }
}
```

## Empty fields

The **Show empty fields** toggle in the toolbar of the preview fills every empty inline-editable field with its label,
so the preview shows where its text goes. The labels are faded and outlined. Clicking one selects it, and typing
replaces it; leaving it without typing keeps the field empty. The toggle is remembered across pages.

This works in repeater and builder items too, so an item whose fields are all empty still shows. A
[button or link](#buttons-and-links) without a URL gets `#` as its URL, as a front-end usually leaves out a button
without one; clicking its label opens the modal with its fields.

The labels only exist in the preview: the form keeps the fields empty. As the front-end gets a value for every such
field, the page can look different from what visitors see, for example where it shows something else when a field is
empty. Images, pages picked for a link and other fields that aren't edited inline stay empty, and a repeater or builder
without items has nothing to show. When the front-end breaks on the labels, for example on a new button that has no
icon yet, the page is shown without them and a notification says so. Clicking **Show empty fields** tries again.

## Rich text

Rich editors can be edited inline whether they store HTML or JSON (`json()`). Clicking the text makes all of it
editable at once, with its formatting, links and lists; the rich editor in the form turns the result back into its own
format. Enter starts a new paragraph or list item.

While rich text is edited, a toolbar above it has the buttons of its rich editor's toolbar that work in the preview:
bold, italic, underline, strikethrough, subscript, superscript, links, headings, paragraphs, alignment, quotes, code
blocks, lists, horizontal rules, clear formatting, undo and redo. **Link** asks for the URL in the toolbar; leave it
empty or use the remove button to remove a link. Other buttons, such as tables, attachments, custom blocks, merge tags
and colours, are used in the form itself.

Formatting uses the same tags as the rich editor, such as `<strong>` for bold, so your front-end's styles apply right
away. What your front-end works out in JavaScript from the content, such as a line drawn under the bold words of a
heading, updates once the edit is finished and the preview is rendered again. Undo and redo, from the toolbar or the
keyboard, step through the changes made in the preview.

The text is edited where your front-end renders it. When the element around it also shows other text, such as a
heading next to a JSON rich text rendered in the same element, editing it there would put that text in the field too:
clicking it then scrolls the form to the field and focuses it instead.

## Buttons and links

Clicking the text of a button or link opens a modal with everything that belongs to it, such as its text, URL, page,
style and whether it opens in a new tab. The modal uses the fields of the form itself, with their validation and
options. **Apply** puts the values in the form and updates the preview; saving the record saves them.

A text field counts as the label of a button when a field next to it holds a URL, link or page (a name ending in `url`,
`link`, `href`, `page`, `page_id` or `link_type`), and only when its text is inside a link or button in the preview. The
fields that belong together are found by name:

| Label           | Fields in the modal                                                   |
|-----------------|-----------------------------------------------------------------------|
| `primary_label` | Every field starting with `primary_`, such as `primary_url`          |
| `button.label`  | Every field in `button.`, such as `button.page_id` and `button.variant` |
| `label`         | Every field of its repeater item or block, except those of other buttons and of dotted groups |

Other text inside a link, such as a card description, is still edited in place.

## Blocks and items

The items of builders and repeaters, such as the content blocks of a page and the questions in a FAQ block, are
outlined with their name when you point at them in the preview, away from their texts and images. Clicking one opens it
in the form: its item scrolls into view, opens and is outlined for a moment. An item is recognised by its texts, so an
item without any text can't be clicked.

### Adding items

Pointing at an item also shows a **+** on its top and bottom edge, or on its left and right edge when the items are next
to each other, such as cards in a row. Clicking it adds an item before or after that one; in a builder with more than
one block you pick the block first. A modal asks for the fields of the new item, with their validation, so the preview
has something to show: **Add** puts the item in the form, opens it there and scrolls the preview to it. Inside an item
that holds items of its own, the **+** adds to the innermost one: point at the rest of the block to add a block.

An item is added like the add button of its builder or repeater adds one, with the same limits, such as `addable()`,
`maxItems()` and the `maxItems()` of a block, and the blocks the builder offers at that moment. A block without fields is
added right away. A builder or repeater without items has nothing to point at, so its first item is added in the form.

## Images

Images picked with the `AttachmentField` of
[van-ons/filament-attachment-library](https://github.com/VanOns/filament-attachment-library) can be changed from the
preview too. Hovering such an image outlines it; clicking it opens the field in the form and does what clicking the
image there does: the attachment library opens with that image selected. On versions of the library where the image
itself has no click action, the pick button of the field is used instead. The preview updates as soon as another image
is picked.

An image is recognised by the path of its file in its URL, in `src` or `srcset`, as a URL can't carry a marker. That has
two consequences:

- the front-end must show the file itself or a resized version whose URL ends in the file path, as Glide URLs do;
- when several fields show the same file, an image opens the field of the block or repeater item it is in. Items
  are recognised by their texts: where that doesn't tell them apart, such as the same photo twice in a gallery, the
  first image opens the first field, the second the second, and so on;
- when the page shows the same file elsewhere, for example as the author's photo, that copy opens a field too,
  except in the card of another [linked record](linked-records.md), which opens that record instead.

Images in CSS backgrounds aren't recognised. Image fields follow `inline_editing.enabled` and `isInlineEditable()` like
text fields do.

An image field stored in a relation, such as `AttachmentField::make('image')->relationship()`, isn't part of the
model's attributes. Fill that relation in `fillForPreview()`, see [Relations](models.md#relations), and load it with
`loadMissing()` in your renderer, so the preview doesn't load the saved images over it.

## How it works

When the preview is rendered, the value of every inline-editable field gets an invisible marker that identifies the
field; rich text stored as JSON gets one in each of its texts. The script removes the markers from the page and remembers which text belongs to which field. Clicking that
text makes it editable, and every keystroke is sent to the form. The form state itself never contains markers, so they
can't end up in a save.
