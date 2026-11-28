<?php

use Crom\Forms\TestMail;
use Crom\Templates\TemplateCache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
});

it('shows the utilities page with system info', function () {
    $this->get(route('crom.utilities.index'))
        ->assertOk()
        ->assertSee(__('Utilities'))
        ->assertSee(__('Rebuild index'))
        ->assertSee(__('Clear caches'))
        ->assertSee(__('Test email'))
        ->assertSee(__('System info'))
        ->assertSee(PHP_VERSION)
        ->assertSee('Crom');
});

it('rebuilds the Crom index', function () {
    $this->post(route('crom.utilities.index.rebuild'))
        ->assertRedirect(route('crom.utilities.index'))
        ->assertSessionHas('crom.status');
});

it('clears the Crom template cache and Blade views', function () {
    writeView('cached.crom.html', '{{ title }}');
    view('cached', ['title' => 'Hi'])->render();
    $cacheDir = config('crom.templates.cache_path');
    expect(glob($cacheDir.'/*.ast'))->not->toBeEmpty();

    $this->post(route('crom.utilities.caches.clear'))
        ->assertRedirect(route('crom.utilities.index'))
        ->assertSessionHas('crom.status');

    expect(glob($cacheDir.'/*.ast') ?: [])->toBeEmpty()
        ->and(app(TemplateCache::class)->clear())->toBe(0);
});

it('sends a test email', function () {
    Mail::fake();

    $this->post(route('crom.utilities.mail'), ['email' => 'ops@example.com'])
        ->assertRedirect(route('crom.utilities.index'))
        ->assertSessionHas('crom.status');

    Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('ops@example.com'));
});

it('validates the test email address', function () {
    $this->from(route('crom.utilities.index'))
        ->post(route('crom.utilities.mail'), ['email' => 'not-an-email'])
        ->assertRedirect(route('crom.utilities.index'))
        ->assertSessionHasErrors('email');
});

it('exports content blueprints and fieldsets as a zip', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('zip extension missing');
    }

    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    $fieldsetDir = config('crom.paths.fieldsets');
    File::ensureDirectoryExists($fieldsetDir);
    file_put_contents($fieldsetDir.'/seo-bits.yaml', "fields:\n  - handle: note\n    field:\n      type: text\n");

    $response = $this->post(route('crom.utilities.export'));
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/zip')
        ->and($response->headers->get('content-disposition'))->toContain('crom-export-');

    $tmp = tempnam(sys_get_temp_dir(), 'crom-zip-');
    file_put_contents($tmp, $response->streamedContent());
    $zip = new ZipArchive;
    expect($zip->open($tmp))->toBeTrue()
        ->and($zip->locateName('content/collections/pages.yaml'))->toBeGreaterThanOrEqual(0)
        ->and($zip->locateName('fieldsets/seo-bits.yaml'))->toBeGreaterThanOrEqual(0);
    $zip->close();
    @unlink($tmp);
});

it('keeps utilities behind the login', function () {
    auth('crom')->logout();

    $this->get(route('crom.utilities.index'))->assertRedirect(route('crom.login'));
    $this->post(route('crom.utilities.index.rebuild'))->assertRedirect(route('crom.login'));
});
