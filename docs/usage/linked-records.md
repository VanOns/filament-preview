# Linked records

Pages often show other records too, such as the articles in an overview or the locations in a list. Clicking one of
those in the preview opens its editor in an overlay, without leaving the page you're working on:

- when that record is previewable too, it opens in the split view, with its own preview;
- otherwise, it opens in the regular editor.

The overlay is one layer deep: in it, only that record can be edited. Records in its preview can't be opened in
turn, and links to other pages, in the editor or its preview, do nothing. The navigation of the panel is left out. Close it with the close button, Escape (in the editor or its preview) or by clicking
next to it; Cancel closes it too, and so does leaving the record in another way, such as deleting it. The preview is rendered again when the overlay
closes, so saved changes show up right away.

## Which records can be opened

No setup is needed. A record loaded while rendering the preview can be opened when:

- a panel has a resource for its model, with an edit page;
- the logged-in user may edit it, according to the resource;
- it was loaded with its key, so not with `get(['title', 'slug'])` alone;
- in a panel with tenancy, it belongs to the tenant the preview was opened from;
- it has a title: the record title attribute of the resource, or else the first of
  `entries.title_attributes` in the [configuration](../configuration.md#linked-records) that holds plain text. An
  attribute with a cast or a JSON value, such as a translatable title, doesn't count.

The previewed record itself is never one of them.

Clicking anywhere in the link, card (`<article>`) or list item that shows the title opens the record, also its image.
When a card shows several records, such as an article and its categories, the card opens the record whose title is a
heading, or else the first title that isn't a badge (an inline element, or one placed on top of the card); the others
open from their own title only. Titles inside buttons, labels and form controls, such as category filters,
keep working as they are.

## How it works

Like the [inline-editable fields](inline-editing.md#how-it-works), the title of each of these records gets an invisible
marker while the preview renders, and the front-end script removes it again, also from attributes such as the `alt`
of an image. The marker is added to the loaded record
only, never saved. Strip it with `stripPreviewMarkers()` or `PreviewMarker::strip()` where a title is used as
something other than text, or leave the model out with `entries.excluded_models` in the
[configuration](../configuration.md#linked-records), for example when its name is part of a route name.

When the preview fails to render with the titles marked, it is rendered again without them, so records can't be
opened from it then, and a warning with the error is logged. Leave out the model whose title caused the error to
fix it.

To turn this off, set `entries.enabled`, or `FILAMENT_PREVIEW_ENTRIES`, to `false`.
