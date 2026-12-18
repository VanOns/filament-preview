<?php

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Fixtures\Models\Editor;
use Tests\Fixtures\Models\PlainUser;
use Tests\Fixtures\Models\Post;
use Tests\Fixtures\Models\Tag;
use Tests\Fixtures\Models\Team;
use Tests\Fixtures\Models\User;
use Tests\Fixtures\Resources\PostResource;
use Tests\Fixtures\Resources\PostResource\Pages\EditPost;
use VanOns\FilamentPreview\Support\PreviewPage;
use VanOns\FilamentPreview\Support\PreviewStore;

const ACCESS_TOKEN = '0123456789abcdef0123456789abcdef';

beforeEach(function () {
    config()->set('filament-preview.inline_editing.enabled', false);

    $this->user = $this->signIn();
    $this->team = Team::query()->create(['name' => 'Own team']);
    $this->otherTeam = Team::query()->create(['name' => 'Other team']);
    $this->user->teams()->attach($this->team);

    $this->post = Post::query()->create(['title' => 'Team post', 'team_id' => $this->team->getKey()]);
});

/**
 * Stores a preview from the edit page of the team panel, as the editor does.
 */
function teamPreviewUrl(Post $post, array $changes = []): string
{
    Filament::setCurrentPanel('team');
    Filament::setTenant($post->team);

    $component = Livewire::test(EditPost::class, ['record' => $post->getKey()]);

    foreach ($changes as $path => $value) {
        $component->set($path, $value);
    }

    $url = $component->call(PreviewPage::STORE_METHOD, ACCESS_TOKEN)->effects['returns'][0];

    // The preview is opened in a request of its own, in which no panel has registered its tenant scopes yet.
    Model::clearBootedModels();

    return $url;
}

it('shows the preview of a record of a team the user belongs to', function () {
    $this->get(teamPreviewUrl($this->post))
        ->assertOk()
        ->assertJson(['title' => 'Team post']);
});

it('hides the preview once the user is no longer a member of the team', function () {
    $url = teamPreviewUrl($this->post);

    $this->user->teams()->detach($this->team);

    $this->get($url)->assertNotFound();
});

it('hides the preview once the team no longer exists', function () {
    $url = teamPreviewUrl($this->post);

    $this->team->delete();

    $this->get($url)->assertNotFound();
});

it('hides the preview once the user may no longer use the panel', function () {
    $url = teamPreviewUrl($this->post);

    $this->user->update(['can_access_panels' => false]);

    $this->get($url)->assertNotFound();
});

it('only shows related records of the team the preview was opened in', function () {
    $ownTag = Tag::query()->create(['name' => 'Own tag', 'team_id' => $this->team->getKey()]);
    $otherTag = Tag::query()->create(['name' => 'Other tag', 'team_id' => $this->otherTeam->getKey()]);

    $url = teamPreviewUrl($this->post, ['data.tags' => [(string) $ownTag->getKey(), (string) $otherTag->getKey()]]);

    $this->get($url)->assertJsonPath('tags', ['Own tag']);
});

it('ignores values set from the browser for disabled, hidden and unknown fields', function () {
    $url = teamPreviewUrl($this->post, [
        'data.status' => 'published',
        'data.team_id' => $this->otherTeam->getKey(),
        'data.title' => 'Changed title',
        'data.views' => 999,
    ]);

    $this->get($url)->assertJson([
        'title' => 'Changed title',
        'status' => null,
        'team_id' => $this->team->getKey(),
        'views' => null,
    ]);
});

it('finds the preview of a panel that logs in with another guard', function () {
    $editor = Editor::query()->create(['name' => 'Guarded', 'password' => 'secret']);
    auth()->logout();
    $this->actingAs($editor, 'editor');
    // Logged in with the guard of the panel only, not with the default one.
    Auth::shouldUse('web');

    Filament::setCurrentPanel('editor');

    $url = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->call(PreviewPage::STORE_METHOD, ACCESS_TOKEN)
        ->effects['returns'][0];

    $this->get($url)->assertOk()->assertJson(['title' => 'Team post']);
});

it('does not show the preview of another user with the same token', function () {
    $url = teamPreviewUrl($this->post);

    $other = User::query()->create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
    $other->teams()->attach($this->team);
    $this->actingAs($other);

    $this->get($url)->assertNotFound();
});

it('shows the preview of a panel without tenancy, without a tenant', function () {
    $url = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->call(PreviewPage::STORE_METHOD, ACCESS_TOKEN)
        ->effects['returns'][0];

    $this->get($url)->assertOk()->assertJson(['title' => 'Team post', 'team_id' => $this->team->getKey()]);
});

it('hides the preview once the panel it was opened from no longer exists', function () {
    PreviewStore::put(ACCESS_TOKEN, [
        'model' => Post::class,
        'resource' => PostResource::class,
        'key' => $this->post->getKey(),
        'state' => [],
        'fields' => [],
        'panel' => 'removed',
    ]);

    $this->get(route('filament-preview.show', ['token' => ACCESS_TOKEN]))->assertNotFound();
});

it('only shows the preview to a user without the FilamentUser contract in a local environment', function () {
    $this->actingAs(PlainUser::query()->findOrFail($this->user->getKey()));

    $url = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->call(PreviewPage::STORE_METHOD, ACCESS_TOKEN)
        ->effects['returns'][0];

    $this->get($url)->assertNotFound();

    config()->set('app.env', 'local');

    $this->get($url)->assertOk();
});

it('does not show the preview of a user of another guard with the same id', function () {
    $editor = Editor::query()->create(['name' => 'Guarded', 'password' => 'secret']);
    expect($editor->getKey())->toBe($this->user->getKey());

    $this->actingAs($editor, 'editor');
    Filament::setCurrentPanel('editor');

    $url = Livewire::test(EditPost::class, ['record' => $this->post->getKey()])
        ->call(PreviewPage::STORE_METHOD, ACCESS_TOKEN)
        ->effects['returns'][0];

    Auth::guard('editor')->logout();
    Auth::shouldUse('web');

    $this->get($url)->assertNotFound();
});
