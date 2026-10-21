# Inline editing

With the [front-end script](front-end.md) in place, editors can click text in the preview and edit it right there. The
change goes straight into the form in the sidebar, and is saved with the rest of the record.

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
- When an element shows more than just one field, for example an address made of a street, postcode and city, clicking
  it scrolls the form to that field, opens what's around it and focuses it instead.

## Which fields can be edited

Text inputs, textareas and rich editors can be edited inline, as long as they have a value: empty text isn't on the
page, so there is nothing to click. A field is left out when:

- it is disabled;
- it is a URL, email, phone, password or numeric input;
- its name matches one of the `inline_editing.excluded_fields` in the [configuration](../configuration.md), which by
  default covers slugs, URLs, alt texts, meta fields, JSON and icon names.

To decide per page, override `isInlineEditable()` on the page:

```php
use Filament\Forms\Components\Field;
use VanOns\FilamentPreview\Support\PreviewState;

protected function isInlineEditable(Field $field): bool
{
    return PreviewState::isTextField($field) && $field->getName() !== 'price';
}
```

## How it works

When the preview is rendered, the value of every inline-editable field gets an invisible marker that identifies the
field. The script removes the markers from the page and remembers which text belongs to which field. Clicking that
text makes it editable, and every keystroke is sent to the form. The form state itself never contains markers, so they
can't end up in a save.
