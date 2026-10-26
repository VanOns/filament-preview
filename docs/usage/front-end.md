# Front-end

The preview works without any front-end changes: your renderer is called with the unsaved model, and the package adds
the [inline editor](inline-editing.md) and the inline-editable fields to the HTML it returns. After each change the
page is loaded again behind the one that is shown, and takes its place at the same scroll position once it has
rendered, so the preview doesn't flash while it updates.

With a [CSP](https://laravel.com/docs/vite#content-security-policy-csp-nonce), the added script uses the nonce of
`Vite::useCspNonce()`.

## Starting the editor yourself

To reload the preview your own way, for example with Inertia's `router.reload()`, which only fetches new props, start
the editor from your front-end instead and turn off the added script:

```php
'inline_editing' => [
    'inject_script' => false,
],
```

The script ships with the package as a plain JavaScript module, so your bundler imports it straight from `vendor`. It is
the same for every front-end; only how it gets the fields and reloads the page differs.

### Inertia (React)

Share the preview state in your `HandleInertiaRequests` middleware. Use a closure: it is resolved when the page is
rendered, after the preview has been set up.

```php
use VanOns\FilamentPreview\Facades\FilamentPreview;

public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'preview' => fn () => FilamentPreview::isActive() ? ['fields' => FilamentPreview::fields()] : null,
    ];
}
```

Add a component that starts the inline editor, and render it in your layout while previewing:

```jsx
import { router, usePage } from '@inertiajs/react'
import { useEffect, useRef } from 'react'
import { createInlineEditor } from '../../../vendor/van-ons/filament-preview/resources/js/index.js'

export function PreviewInlineEditor() {
    const fields = useRef({})
    fields.current = usePage().props.preview?.fields ?? {}

    useEffect(() => {
        const editor = createInlineEditor({
            getFields: () => fields.current,
            reload: () => router.reload(),
        })

        return () => editor.destroy()
    }, [])

    return null
}
```

```jsx
export default function Layout({ children }) {
    const { preview } = usePage().props

    return (
        <>
            {preview && <PreviewInlineEditor />}
            {children}
        </>
    )
}
```

### Blade

Render the fields in your layout with the Blade component, which outputs nothing outside a preview:

```blade
<x-filament-preview::fields />
```

Then start the inline editor from your JavaScript entry point. Without options, it reads the fields from the component
and reloads the page after each change:

```js
import { createInlineEditor } from '../../vendor/van-ons/filament-preview/resources/js/index.js'

if (document.getElementById('filament-preview-fields')) {
    createInlineEditor()
}
```

## Styling

Editable text gets a dashed outline on hover and a solid one while it is edited. The inline editor adds these styles to
the page itself, only while previewing, so there is nothing to import. To match your site, set the accent colour in your
front-end CSS:

```css
:root {
    --filament-preview-accent: #d79b35;
}
```

The styles are in a cascade layer before your own CSS, so they never change how your site looks, and any rule of your
own for `[data-preview-field]` overrides them.

## Values used as something other than text

Inline-editable values carry an invisible marker in the preview. Text you display is cleaned up automatically, but if a
value is used for something else, such as a URL or a comparison, remove the marker first:

```js
import { stripPreviewMarkers } from '../../vendor/van-ons/filament-preview/resources/js/index.js'

const slug = stripPreviewMarkers(page.slug)
```

In PHP, use `VanOns\FilamentPreview\Support\PreviewMarker::strip($value)`. Fields that are rarely shown as text, such
as slugs and URLs, are [excluded from inline editing](inline-editing.md#which-fields-can-be-edited) by default.
