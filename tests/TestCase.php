<?php

namespace Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Tests\Fixtures\AdminPanelProvider;
use Tests\Fixtures\EditorPanelProvider;
use Tests\Fixtures\Models\Editor;
use Tests\Fixtures\Models\User;
use Tests\Fixtures\TeamPanelProvider;
use VanOns\FilamentPreview\FilamentPreviewServiceProvider;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    protected function getPackageProviders($app): array
    {
        return [
            // Filament v4.9.0–v4.9.3 and v5.4.0–v5.4.3 dropped this dependency.
            ...(class_exists(BladeCaptureDirectiveServiceProvider::class) ? [BladeCaptureDirectiveServiceProvider::class] : []),
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            // After Filament, like package discovery: before v4.13.3 / v5.10.0 Filament otherwise replaces Livewire's shared data store.
            LivewireServiceProvider::class,
            FilamentPreviewServiceProvider::class,
            AdminPanelProvider::class,
            TeamPanelProvider::class,
            EditorPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        $app['config']->set('cache.default', 'array');
        // Like a real store, which can't hold everything a form state can.
        $app['config']->set('cache.stores.array.serialize', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.providers.editors', ['driver' => 'eloquent', 'model' => Editor::class]);
        $app['config']->set('auth.guards.editor', ['driver' => 'session', 'provider' => 'editors']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/Fixtures/database/migrations');
    }

    protected function signIn(): User
    {
        $user = User::query()->create([
            'name' => 'Editor',
            'email' => 'editor@example.com',
            'password' => 'secret',
        ]);

        $this->actingAs($user);

        return $user;
    }
}
