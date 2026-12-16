<?php

return [

    /**
     * The route the preview is served from. Both the URI and the route name are
     * prefixed, so they don't clash with the routes of your application.
     */
    'route' => [
        'prefix' => env('FILAMENT_PREVIEW_ROUTE_PREFIX', 'filament-preview'),
        'name' => 'filament-preview.show',
        'middleware' => ['web'],
    ],

    /**
     * The authentication guard a visitor must be logged in with to open a
     * preview. Leave empty to use the guard of the panel the preview was
     * opened from.
     */
    'guard' => env('FILAMENT_PREVIEW_GUARD'),

    /**
     * Unsaved form state is kept in the cache between the editor and the
     * preview. Leave the store empty to use the default cache store.
     */
    'cache' => [
        'store' => env('FILAMENT_PREVIEW_CACHE_STORE'),
        'ttl' => 60 * 60 * 12,

        /**
         * What the front-end writes to the default cache while rendering a
         * preview stays in memory, so unsaved content never reaches visitors.
         * Reading from the cache works as usual.
         */
        'isolate' => true,
    ],

    /**
     * The width of the editor column while the split view is open. Any CSS
     * length works.
     */
    'editor_width' => '36rem',

    /**
     * The devices the preview can be shown on, as width and height in CSS
     * pixels, so the front-end renders its layout for that size. A device
     * that doesn't fit is scaled down. Desktop is at least this wide and
     * fills the preview.
     */
    'devices' => [
        'desktop' => [1440, 900],
        'tablet' => [768, 1024],
        'mobile' => [390, 844],
    ],

    /**
     * Sent as the X-Robots-Tag header on every preview response, so search
     * engines never index unpublished content.
     */
    'robots' => 'noindex, nofollow',

    /**
     * Lets the preview be edited in place: click text or an image to edit it
     * without leaving the preview.
     */
    'inline_editing' => [
        'enabled' => env('FILAMENT_PREVIEW_INLINE_EDITING', true),

        /**
         * Adds the inline editor to the HTML of every preview, so the
         * front-end needs no changes. Turn it off when your front-end starts
         * the editor itself.
         */
        'inject_script' => env('FILAMENT_PREVIEW_INJECT_SCRIPT', true),

        /**
         * Text fields whose value is not shown as text on the front-end, such
         * as slugs, URLs and icon names. A marker in those would break the
         * value. Matched against the field name, wildcards are supported.
         */
        'excluded_fields' => [
            'slug',
            '*url',
            '*path',
            '*link',
            '*href',
            '*email',
            '*alt',
            'meta_*',
            '*_json',
            '*icon',
        ],
    ],

    /**
     * Other records shown in the preview, such as the articles in an overview,
     * open in their own editor when clicked, if they have a Filament resource
     * the user may edit.
     */
    'entries' => [
        'enabled' => env('FILAMENT_PREVIEW_ENTRIES', true),

        /*
         * A record is recognised by its title: the resource's record title
         * attribute, or else the first of these attributes found on it.
         */
        'title_attributes' => ['title', 'name'],

        /*
         * Models whose title the front-end uses as more than text, such as in
         * a route name or as a key, which a marker would break.
         */
        'excluded_models' => [],
    ],

];
