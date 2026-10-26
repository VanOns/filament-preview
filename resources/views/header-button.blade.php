{{-- Opens the split-view preview; added to the header actions of previewable pages by the plugin. --}}
<x-filament::button
    color="gray"
    icon="heroicon-o-eye"
    x-on:click="$dispatch('toggle-filament-preview')"
>
    {{ __('filament-preview::preview.actions.preview') }}
</x-filament::button>
