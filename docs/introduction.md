# Introduction

Live split-view preview with inline editing for Filament resources. Editors see the real front-end next to the form,
updated as they type, and can edit text by clicking it in the preview, all before saving.

## Features

- **Split view** — the form becomes a narrow column next to the front-end; the save buttons stay in reach at the bottom
- **Live updates** — every change to the form refreshes the preview, including repeaters, selects and rich text
- **Unsaved changes only** — nothing is written to the database; the preview works on the create page too
- **No validation needed** — half-finished drafts can be previewed
- **Your own front-end** — the preview is rendered by the controller of your public site, so it looks exactly like the
  published page
- **Inline editing** — click text, textarea and rich-text values in the preview to edit them in place; changes go
  straight into the form
- **Buttons and links** — click a button to edit its text, URL and other settings together
- **Images** — click an image in the preview to pick another one in the attachment library
- **Blocks and items** — add a block or repeater item before or after one in the preview, and click one to open it in
  the form
- **Linked records** — click another record shown in the preview, such as an article in an overview, to edit it in an
  overlay
- **Relations** — relationship repeaters and relationship selects are applied to the previewed model
- **Private** — a preview is only visible to the user who opened it, and is never indexed by search engines
- **Devices** — show the preview on a desktop, tablet or phone, in portrait or landscape
- **Small screens** — below 1024 pixels wide the preview opens in a new tab instead, without inline editing
