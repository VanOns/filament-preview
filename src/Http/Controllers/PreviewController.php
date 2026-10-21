<?php

namespace VanOns\FilamentPreview\Http\Controllers;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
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

        $preview->activate($stored['fields'], $record);

        /** @var RendersPreview $renderer */
        $renderer = app($record::previewRenderer());
        $response = $renderer->renderPreview($record);

        if ($response instanceof Responsable) {
            $response = $response->toResponse($request);
        }

        // Records are loaded while rendering, so they are known only now.
        PreviewStore::putEntries($token, $preview->entries());

        $response->headers->set('X-Robots-Tag', config('filament-preview.robots'));

        return $response;
    }
}
