{{-- Rendered on every panel page. In the overlay of another preview, only this record can be edited: the panel navigation is left out and other pages can't be opened. --}}
@php($cspNonce = \Illuminate\Support\Facades\Vite::cspNonce())

<script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
    if (window.frameElement?.classList.contains('filament-preview-entry-frame')) {
        document.documentElement.classList.add('filament-preview-embedded');

        const close = () => window.parent.postMessage({ type: 'filament-preview:close-entry' }, window.location.origin);

        // Cancel goes back in history, which would leave the page that opened the overlay.
        window.history.back = close;

        // Escape closes the overlay, unless it closes something in it first, such as a modal or dropdown.
        window.addEventListener('keydown', (event) => {
            if (
                event.key === 'Escape'
                && ! event.defaultPrevented
                && ! document.querySelector('.fi-modal-open')
                && ! document.activeElement?.closest('[aria-expanded="true"]')
            ) {
                close();
            }
        });

        // Escape in the preview of this record, passed on by its inline editor.
        window.addEventListener('message', (event) => {
            if (event.origin === window.location.origin && event.data?.type === 'filament-preview:escape') {
                close();
            }
        });

        window.addEventListener('click', (event) => {
            const link = event.target.closest?.('a[href]');

            if (! link || link.target === '_blank') {
                return;
            }

            const url = new URL(link.href, window.location.href);

            if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
    }
</script>
