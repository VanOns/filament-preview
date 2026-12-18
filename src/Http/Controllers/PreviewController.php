<?php

namespace VanOns\FilamentPreview\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use VanOns\FilamentPreview\Contracts\Previewable;
use VanOns\FilamentPreview\Contracts\RendersPreview;
use VanOns\FilamentPreview\FilamentPreview;
use VanOns\FilamentPreview\Support\PreviewCacheStore;
use VanOns\FilamentPreview\Support\PreviewStore;

/**
 * Renders a model with the unsaved form state stored by the editor, using the
 * model's own front-end renderer.
 */
class PreviewController extends Controller
{
    public function __invoke(Request $request, FilamentPreview $preview, string $token): Response
    {
        if (config('filament-preview.cache.isolate')) {
            $this->isolateCache();
        }

        // Only found for the user who stored it, so also not for guests.
        $stored = PreviewStore::get($token) ?? abort(404);
        // A panel may have been removed or renamed since.
        $panel = isset($stored['panel']) ? (Filament::getPanels()[$stored['panel']] ?? abort(404)) : Filament::getDefaultPanel();

        // As in the editor, such as for the policies that decide which records can be opened, and
        // for the tenant scopes the panel adds to the queries of its resources, also those of the
        // front-end. The panel itself only adds them once it boots for its own requests.
        Filament::setCurrentPanel($panel);
        $panel->bootTenancy();

        // The user's access may have changed since the preview was stored, such as their access to the
        // panel or their membership of the tenant revoked while they kept the editor open.
        abort_unless($this->canAccessPanel($panel, $stored['guard']), 404);

        $tenant = $this->tenant($stored['guard'], $stored['tenant'] ?? null);
        Filament::setTenant($tenant, isQuiet: true);

        /** @var Model&Previewable $record */
        $record = $stored['key'] === null
            ? new $stored['model']()
            // The editor's own query, which may also find drafts or trashed records.
            : $stored['resource']::getRecordRouteBindingEloquentQuery()->whereKey($stored['key'])->firstOrFail();

        abort_unless($this->canPreview($stored['resource'], $record, isNew: $stored['key'] === null), 404);

        $record->fillForPreview($stored['state']);

        $preview->activate($stored['fields'], $record, $panel->getId(), $tenant);

        try {
            $response = $this->render($request, $record);
        } catch (Throwable $exception) {
            if (! $preview->hasMarkedEntries()) {
                throw $exception;
            }

            // A title marked as another record may be used as more than text, such as in a route name.
            Log::warning('The preview failed with the titles of other records marked, so it was rendered without. Add the model whose title is used as more than text to filament-preview.entries.excluded_models.', [
                'exception' => $exception,
            ]);

            $preview->withoutEntries();
            $this->discardCacheWrites();
            $response = $this->render($request, $record);
        }

        // Records are loaded while rendering, so they are known only now.
        PreviewStore::putEntries($token, $preview->entries());

        $response->headers->set('X-Robots-Tag', config('filament-preview.robots'));
        $response->headers->set('Cache-Control', 'no-store, private');

        if (config('filament-preview.inline_editing.inject_script')) {
            $this->injectScript($response, $preview);
        }

        return $response;
    }

    protected function render(Request $request, Model&Previewable $record): Response
    {
        /** @var RendersPreview $renderer */
        $renderer = app($record::previewRenderer());
        $response = $renderer->renderPreview($record);

        return $response instanceof Responsable ? $response->toResponse($request) : $response;
    }

    /**
     * Keeps what the preview writes to the app's default cache in memory, so
     * unsaved content never reaches visitors. The preview's own state stays in
     * the real store.
     */
    protected function isolateCache(): void
    {
        /** @var CacheManager $cache */
        $cache = app('cache');
        $default = $cache->getDefaultDriver();

        config(['filament-preview.cache.store' => config('filament-preview.cache.store') ?? $default]);

        $store = $cache->store($default)->getStore();

        // A long-running worker may still hold the store of an earlier preview.
        $cache->forgetDriver('filament-preview');
        $cache->extend('filament-preview', fn () => $cache->repository(new PreviewCacheStore($store)));
        config(['cache.stores.filament-preview' => ['driver' => 'filament-preview']]);
        $cache->setDefaultDriver('filament-preview');

        // Resolved again from the new default when the renderer asks for it.
        app()->forgetInstance('cache.store');
    }

    /**
     * Values cached by a failed render may hold markers.
     */
    protected function discardCacheWrites(): void
    {
        $store = Cache::store()->getStore();

        if ($store instanceof PreviewCacheStore) {
            $store->discardWrites();
        }
    }

    /**
     * Whether the user may still use the panel, as Filament checks when they open it.
     */
    protected function canAccessPanel(Panel $panel, string $guard): bool
    {
        $user = Auth::guard($guard)->user();

        return $user instanceof FilamentUser
            ? $user->canAccessPanel($panel)
            : config('app.env') === 'local';
    }

    /**
     * The tenant the preview was stored in, if the user may still access it. Aborts when it no
     * longer exists or is no longer theirs, rather than rendering without the tenant's scope.
     *
     * @param  array{class-string<Model>, int|string}|null  $tenant
     */
    protected function tenant(string $guard, ?array $tenant): ?Model
    {
        if ($tenant === null) {
            return null;
        }

        $user = Auth::guard($guard)->user();
        $record = $tenant[0]::query()->find($tenant[1]) ?? abort(404);

        abort_unless($user instanceof HasTenants && $user->canAccessTenant($record), 404);

        return $record;
    }

    /**
     * Whether the user may still open the resource and create or edit the record being previewed,
     * re-checked against the current panel and tenant rather than trusted from when the preview
     * was stored.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected function canPreview(string $resource, Model $record, bool $isNew): bool
    {
        return $resource::canAccess() && ($isNew ? $resource::canCreate() : $resource::canEdit($record));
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
