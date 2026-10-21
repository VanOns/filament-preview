{{-- The inline-editable fields of the current preview, read by createInlineEditor() on Blade front-ends. --}}
@if (\VanOns\FilamentPreview\Facades\FilamentPreview::isActive())
    <script type="application/json" id="filament-preview-fields">@json((object) \VanOns\FilamentPreview\Facades\FilamentPreview::fields())</script>
@endif
