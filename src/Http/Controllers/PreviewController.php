<?php

namespace VanOns\FilamentPreview\Http\Controllers;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use VanOns\FilamentPreview\Contracts\RendersPreview;
use VanOns\FilamentPreview\FilamentPreview;
use VanOns\FilamentPreview\Support\PreviewStore;

/**
 * Renders a model with the unsaved form state stored by the editor, using the
 * model's own front-end renderer.
 */
class PreviewController extends Controller
{
    public function __invoke(Request $request, FilamentPreview $preview, string $token): Response
    {
        abort_unless(Auth::guard(config('filament-preview.guard'))->check(), 404);

        $stored = PreviewStore::get($token) ?? abort(404);

        $record = $stored['key'] === null
            ? new $stored['model']()
            : $stored['model']::query()->findOrFail($stored['key']);

        $record->fillForPreview($stored['state']);

        $preview->activate($stored['fields'], $record, $stored['panel'] ?? null, $this->tenant($stored['tenant'] ?? null));

        /** @var RendersPreview $renderer */
        $renderer = app($record::previewRenderer());
        $response = $renderer->renderPreview($record);

        if ($response instanceof Responsable) {
            $response = $response->toResponse($request);
        }

        // Records are loaded while rendering, so they are known only now.
        PreviewStore::putEntries($token, $preview->entries());

        $response->headers->set('X-Robots-Tag', config('filament-preview.robots'));

        if (config('filament-preview.inline_editing.inject_script')) {
            $this->injectScript($response, $preview);
        }

        return $response;
    }

    /**
     * @param  array{class-string<Model>, int|string}|null  $tenant
     */
    protected function tenant(?array $tenant): ?Model
    {
        return $tenant ? $tenant[0]::query()->find($tenant[1]) : null;
    }

    /**
     * Adds the inline editor and its fields to an HTML page, so the front-end
     * needs no changes. A front-end that starts the editor itself replaces it.
     */
    protected function injectScript(Response $response, FilamentPreview $preview): void
    {
        $content = $response->getContent();
        // Views get their content type only once the response is sent.
        $type = $response->headers->get('Content-Type');

        if (
            ! is_string($content)
            || ($type !== null && ! str_contains($type, 'text/html'))
            || $response->headers->has('X-Inertia')
        ) {
            return;
        }

        $script = file_get_contents(__DIR__ . '/../../../resources/dist/filament-preview.js');
        $nonce = Vite::cspNonce() ? ' nonce="' . e(Vite::cspNonce()) . '"' : '';
        $fields = json_encode((object) $preview->fields(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $html = '<script type="application/json" id="filament-preview-fields">' . $fields . '</script>'
            . '<script' . $nonce . '>' . str_replace('</script', '<\/script', (string) $script) . '</script>';

        $position = strripos($content, '</body>');

        $response->setContent($position === false
            ? $content . $html
            : substr_replace($content, $html, $position, 0));
    }
}
