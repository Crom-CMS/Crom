<?php

use Crom\Contracts\SubmissionRepository;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Cp\Livewire\EntryList;
use Crom\Cp\UserPreferences;
use Crom\Forms\Form;
use Crom\Forms\Submission;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    loginToCp();
});

it('searches across entries and collections from the palette', function () {
    makeEntry('blog', ['title' => 'Alpha post'], ['status' => 'published']);
    makeEntry('blog', ['title' => 'Other'], ['status' => 'draft']);

    $this->getJson(route('crom.search', ['q' => 'Alpha']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Alpha post', 'type' => 'entry']);

    $this->getJson(route('crom.search', ['q' => 'Blog']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Blog', 'type' => 'collection']);

    $this->getJson(route('crom.search', ['q' => 'dashboard']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Dashboard', 'type' => 'page']);
});

it('saves theme and dashboard widget preferences', function () {
    $user = Auth::guard('crom')->user();

    $this->postJson(route('crom.preferences'), [
        'theme' => 'dark',
        'widgets' => ['drafts', 'create'],
    ])->assertOk()->assertJsonPath('preferences.theme', 'dark');

    $prefs = app(UserPreferences::class)->get($user->id());
    expect($prefs['theme'])->toBe('dark')
        ->and($prefs['widgets'])->toBe(['drafts', 'create']);

    $html = $this->get(route('crom.dashboard'))->assertOk()->getContent();
    expect($html)->toContain('id="drafts-heading"')
        ->and($html)->toContain('id="create-heading"')
        ->and($html)->not->toContain('id="recent-heading"');
});

it('persists entry list columns and saved filters', function () {
    makeEntry('blog', ['title' => 'Published'], ['status' => 'published']);
    makeEntry('blog', ['title' => 'Drafty'], ['status' => 'draft']);

    $list = Livewire::test(EntryList::class, ['collection' => 'blog'])
        ->call('toggleColumn', 'url')
        ->set('status', 'draft')
        ->set('filterName', 'My drafts')
        ->call('saveFilter')
        ->assertHasNoErrors()
        ->call('applyFilter', 'My drafts')
        ->assertSet('status', 'draft')
        ->assertSee('Drafty');

    expect($list->viewData('entries')->pluck('title')->all())->toBe(['Drafty']);

    $prefs = app(UserPreferences::class)->get(Auth::guard('crom')->user()->id());
    expect($prefs['columns']['blog'])->toContain('url')
        ->and($prefs['filters']['blog'][0]['name'])->toBe('My drafts');
});

it('renders a live preview of unsaved entry values', function () {
    writeView('default.crom.html', '<h1>{{ title }}</h1>');
    writeView('layout.crom.html', '{{ template_content }}');

    $preview = Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'Preview me')
        ->set('values.slug', 'preview-me')
        ->instance()
        ->livePreview();

    expect($preview)->toContain('Preview me');
});

it('bulk-deletes form submissions', function () {
    Form::make('contact', ['title' => 'Contact'])->save();
    $a = Submission::make('contact', ['name' => 'Ada'])->save();
    $b = Submission::make('contact', ['name' => 'Bob'])->save();
    $c = Submission::make('contact', ['name' => 'Cid'])->save();

    $this->delete(route('crom.forms.submissions.bulk-destroy', 'contact'), [
        'ids' => [$a->id(), $b->id()],
    ])->assertRedirect(route('crom.forms.show', 'contact'));

    $remaining = app(SubmissionRepository::class)->all('contact');
    expect($remaining)->toHaveCount(1)
        ->and($remaining->first()->id())->toBe($c->id());
});

it('includes the search control and shortcuts help on the dashboard', function () {
    $this->get(route('crom.dashboard'))
        ->assertOk()
        ->assertSee(__('Search…'))
        ->assertSee(__('Keyboard shortcuts'))
        ->assertSee('cromShell', false);
});
