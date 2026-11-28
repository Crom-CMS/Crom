<?php

declare(strict_types=1);

use Crom\Content\Entry;
use Crom\Content\User;
use Crom\Contracts\RevisionRepository;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Facades\Crom;
use Crom\Revisions\Diff;
use Crom\Revisions\Revision;
use Crom\Revisions\RevisionManager;
use Crom\Revisions\ReviewRequestedMail;
use Crom\Scheduling\PublishScheduled;
use Crom\Scheduling\SchedulerHeartbeat;
use Crom\Sites\Sites;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    config(['crom.revisions.enabled' => true, 'crom.revisions.keep' => 50]);
});

it('creates revisions on save, prunes, restores and diffs on both drivers', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'revisions' => true]);
    loginToCp();

    $entry = makeEntry('pages', ['title' => 'Hello'], ['status' => Entry::DRAFT, 'slug' => 'hello']);

    $manager = app(RevisionManager::class);
    $manager->record($entry, Revision::ACTION_SAVE);

    $entry->set('title', 'Hello world')->save();
    $manager->record($entry, Revision::ACTION_SAVE);

    $history = $manager->history($entry);
    expect($history)->toHaveCount(2);

    config(['crom.revisions.keep' => 1]);
    $entry->set('title', 'Hello again')->save();
    $manager->record($entry, Revision::ACTION_SAVE);
    expect($manager->history($entry))->toHaveCount(1);

    $kept = $manager->history($entry)->first();
    expect($kept->snapshot()['data']['title'])->toBe('Hello again');

    $older = Revision::make($entry->id(), 'pages', $entry->site(), Revision::ACTION_SAVE, [
        'slug' => 'hello',
        'status' => Entry::DRAFT,
        'date' => null,
        'parent' => null,
        'order' => null,
        'blueprint' => $entry->blueprintHandle(),
        'data' => ['title' => 'Restored title'],
    ]);
    app(RevisionRepository::class)->save($older);

    $manager->restore($entry, $older);
    $reloaded = Crom::entry($entry->id());
    expect($reloaded->get('title'))->toBe('Restored title')
        ->and($manager->history($entry)->first()->action())->toBe(Revision::ACTION_RESTORE);

    $diff = Diff::compare(
        ['slug' => 'a', 'status' => 'draft', 'data' => ['title' => 'One', 'seo' => ['title' => 'X']]],
        ['slug' => 'a', 'status' => 'draft', 'data' => ['title' => 'Two', 'seo' => ['title' => 'Y']]],
    );
    expect($diff)->toHaveCount(2)
        ->and(collect($diff)->pluck('field')->all())->toContain('title', 'seo.title');
})->with('drivers');

it('keeps the live page unchanged until working copy is published', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['route' => '/{slug}']);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '{{ title }}');

    $entry = makeEntry('pages', ['title' => 'Live title'], ['status' => Entry::PUBLISHED, 'slug' => 'about']);
    $this->get('/about')->assertOk()->assertSee('Live title', false);

    loginToCp();
    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('values.title', 'Working title')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('hasWorkingCopy', true);

    $this->get('/about')->assertOk()->assertSee('Live title', false)->assertDontSee('Working title', false);
    expect(Crom::entry($entry->id())->get('title'))->toBe('Live title');

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->call('publishChanges')
        ->assertHasNoErrors()
        ->assertSet('hasWorkingCopy', false);

    expect(Crom::entry($entry->id())->get('title'))->toBe('Working title');
    $this->get('/about')->assertOk()->assertSee('Working title', false);
})->with('drivers');

it('discards a working copy', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['route' => '/{slug}']);
    $entry = makeEntry('pages', ['title' => 'Original'], ['status' => Entry::PUBLISHED, 'slug' => 'page']);
    loginToCp();

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('values.title', 'Temp')
        ->call('save')
        ->call('discardChanges')
        ->assertSet('hasWorkingCopy', false);

    expect(app(RevisionManager::class)->hasWorkingCopy($entry))->toBeFalse()
        ->and(Crom::entry($entry->id())->get('title'))->toBe('Original');
})->with('drivers');

it('publishes and unpublishes via the scheduled command and the lazy path', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['route' => '/{slug}']);
    writeView('default.crom.html', '{{ title }}');

    $toPublish = makeEntry('pages', [
        'title' => 'Soon',
        'publish_at' => now()->subMinute()->format('Y-m-d H:i'),
    ], ['status' => Entry::DRAFT, 'slug' => 'soon']);

    $toUnpublish = makeEntry('pages', [
        'title' => 'Expire',
        'unpublish_at' => now()->subMinute()->format('Y-m-d H:i'),
    ], ['status' => Entry::PUBLISHED, 'slug' => 'expire']);

    Artisan::call('crom:publish-scheduled');

    expect(Crom::entry($toPublish->id())->published())->toBeTrue()
        ->and(Crom::entry($toPublish->id())->get('publish_at'))->toBeNull()
        ->and(Crom::entry($toUnpublish->id())->published())->toBeFalse()
        ->and(SchedulerHeartbeat::isActive())->toBeTrue();

    $lazy = makeEntry('pages', [
        'title' => 'Lazy',
        'publish_at' => now()->subMinute()->format('Y-m-d H:i'),
    ], ['status' => Entry::DRAFT, 'slug' => 'lazy']);

    Cache::lock(PublishScheduled::LOCK_KEY)->forceRelease();
    app(PublishScheduled::class)->runLazy();

    expect(Crom::entry($lazy->id())->published())->toBeTrue();
})->with('drivers');

it('publishes a working copy when its publish_at is due', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['route' => '/{slug}']);
    $entry = makeEntry('pages', ['title' => 'Live'], ['status' => Entry::PUBLISHED, 'slug' => 'sched']);

    app(RevisionManager::class)->saveWorkingCopy($entry, [
        'slug' => 'sched',
        'status' => Entry::PUBLISHED,
        'date' => null,
        'parent' => null,
        'order' => null,
        'blueprint' => $entry->blueprintHandle(),
        'data' => ['title' => 'Scheduled working', 'publish_at' => now()->subMinute()->format('Y-m-d H:i')],
    ]);

    // publish_at lives on the live entry for the scheduler to see.
    $entry->set('publish_at', now()->subMinute()->format('Y-m-d H:i'))->save();

    Artisan::call('crom:publish-scheduled');

    expect(Crom::entry($entry->id())->get('title'))->toBe('Scheduled working')
        ->and(app(RevisionManager::class)->hasWorkingCopy($entry))->toBeFalse();
})->with('drivers');

it('enforces review workflow permissions and emails reviewers', function (string $driver) {
    useDriver($driver);
    Mail::fake();
    makeCollection('pages', ['route' => '/{slug}', 'workflow' => 'review']);

    $editor = User::make()->setName('Ed')->setEmail('ed@example.com')->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp', 'collections.pages.view', 'collections.pages.create', 'collections.pages.edit'])
        ->save();
    $reviewer = User::make()->setName('Rev')->setEmail('rev@example.com')->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp', 'collections.pages.view', 'collections.pages.edit', 'collections.pages.publish'])
        ->save();

    $entry = makeEntry('pages', ['title' => 'Needs review'], ['status' => Entry::DRAFT, 'slug' => 'review-me']);

    $this->actingAs($editor, 'crom');
    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->call('submitForReview')
        ->assertHasNoErrors();

    expect(Crom::entry($entry->id())->status())->toBe(Entry::IN_REVIEW);
    Mail::assertSent(ReviewRequestedMail::class, fn (ReviewRequestedMail $mail) => $mail->hasTo('rev@example.com'));

    $this->actingAs($reviewer, 'crom');
    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('reviewComment', 'Please fix the intro')
        ->call('requestChanges')
        ->assertHasNoErrors();

    expect(Crom::entry($entry->id())->status())->toBe(Entry::DRAFT);

    $history = app(RevisionManager::class)->history($entry);
    expect($history->contains(fn (Revision $r) => $r->action() === Revision::ACTION_REQUEST_CHANGES && $r->message() === 'Please fix the intro'))->toBeTrue();
})->with('drivers');

it('is site-aware for revisions and working copies', function (string $driver) {
    useDriver($driver);
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ]);
    app(Sites::class)->flush();

    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $en = makeEntry('pages', ['title' => 'EN'], ['status' => Entry::PUBLISHED, 'slug' => 'about', 'site' => 'en']);
    $fr = makeEntry('pages', ['title' => 'FR'], ['status' => Entry::PUBLISHED, 'slug' => 'about', 'site' => 'fr', 'origin' => $en->id()]);

    $manager = app(RevisionManager::class);
    $manager->saveWorkingCopy($en, [
        'slug' => 'about', 'status' => Entry::PUBLISHED, 'date' => null, 'parent' => null, 'order' => null,
        'blueprint' => null, 'data' => ['title' => 'EN edited'],
    ]);
    $manager->saveWorkingCopy($fr, [
        'slug' => 'about', 'status' => Entry::PUBLISHED, 'date' => null, 'parent' => null, 'order' => null,
        'blueprint' => null, 'data' => ['title' => 'FR edited'],
    ]);

    expect($manager->workingCopy($en)?->snapshot()['data']['title'])->toBe('EN edited')
        ->and($manager->workingCopy($fr)?->snapshot()['data']['title'])->toBe('FR edited')
        ->and($manager->workingCopy($en)?->site())->toBe('en')
        ->and($manager->workingCopy($fr)?->site())->toBe('fr');
})->with('drivers');

it('shows scheduled display status and respects revisions: false', function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'revisions' => false]);
    $entry = makeEntry('blog', [
        'title' => 'Post',
        'publish_at' => now()->addDay()->format('Y-m-d H:i'),
    ], ['status' => Entry::DRAFT, 'slug' => 'post']);

    expect($entry->displayStatus())->toBe(Entry::SCHEDULED)
        ->and(app(RevisionManager::class)->enabledFor($entry))->toBeFalse();

    loginToCp();
    Livewire::test(\Crom\Cp\Livewire\EntryList::class, ['collection' => 'blog'])
        ->assertSee(__('Scheduled'));
});

it('restores and diffs revisions from the entry editor', function () {
    config(['crom.revisions.enabled' => true]);
    makeCollection('pages', ['route' => '/{slug}']);
    loginToCp();

    $entry = makeEntry('pages', ['title' => 'V1'], ['status' => Entry::DRAFT, 'slug' => 'page']);
    $manager = app(RevisionManager::class);
    $first = $manager->record($entry, Revision::ACTION_SAVE);
    $entry->set('title', 'V2')->save();
    $second = $manager->record($entry, Revision::ACTION_SAVE);

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('diffFrom', $first->id())
        ->set('diffTo', $second->id())
        ->assertSee('title:', false)
        ->call('restoreRevision', $first->id())
        ->assertHasNoErrors();

    expect(Crom::entry($entry->id())->get('title'))->toBe('V1');
});

it('loads the working copy into the editor and live preview', function () {
    makeCollection('pages', ['route' => '/{slug}']);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '{{ title }}');
    $entry = makeEntry('pages', ['title' => 'Live'], ['status' => Entry::PUBLISHED, 'slug' => 'page']);
    loginToCp();

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('values.title', 'Working preview')
        ->call('save')
        ->assertSet('hasWorkingCopy', true)
        ->assertSee(__('Unpublished changes'));

    // Remount loads working copy values; live preview renders them (not the live title).
    $component = Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()]);
    expect($component->get('values')['title'])->toBe('Working preview');
    $html = $component->instance()->livePreview();
    expect($html)->toContain('Working preview')
        ->and($html)->not->toContain('>Live<');
});

it('shows the request-changes comment to the author', function () {
    Mail::fake();
    makeCollection('pages', ['route' => '/{slug}', 'workflow' => 'review']);
    $editor = User::make()->setName('Ed')->setEmail('author@example.com')->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp', 'collections.pages.view', 'collections.pages.create', 'collections.pages.edit'])
        ->save();
    $reviewer = User::make()->setName('Rev')->setEmail('rev2@example.com')->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp', 'collections.pages.view', 'collections.pages.edit', 'collections.pages.publish'])
        ->save();

    $entry = makeEntry('pages', ['title' => 'Story'], ['status' => Entry::IN_REVIEW, 'slug' => 'story']);
    $this->actingAs($reviewer, 'crom');
    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->set('reviewComment', 'Add a stronger lede')
        ->call('requestChanges');

    $this->actingAs($editor, 'crom');
    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $entry->id()])
        ->assertSee(__('Changes requested'))
        ->assertSee('Add a stronger lede');
});

it('shows the scheduler heartbeat on the utilities page', function () {
    loginToCp();

    $this->get(route('crom.utilities.index'))
        ->assertOk()
        ->assertSee(__('Scheduler (cron)'))
        ->assertSee(__('Not detected — scheduled publishes still run lazily on site visits'));

    SchedulerHeartbeat::touch();

    $this->get(route('crom.utilities.index'))
        ->assertOk()
        ->assertSee(__('Active'));
});
