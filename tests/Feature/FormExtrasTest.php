<?php

use Crom\Blueprints\BlueprintRepository;
use Crom\Facades\Crom;
use Crom\Forms\Form;
use Crom\Forms\FormProtector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function makeUploadForm(): Form
{
    $form = Form::make('apply', ['title' => 'Apply'])->save();
    app(BlueprintRepository::class)->write('forms/apply', [
        'title' => 'Apply',
        'fields' => [
            ['handle' => 'name', 'field' => ['type' => 'text', 'display' => 'Name', 'validate' => ['required']]],
            ['handle' => 'cv', 'field' => ['type' => 'files', 'display' => 'CV', 'max_files' => 1, 'extensions' => ['pdf', 'txt'], 'validate' => ['required']]],
        ],
    ]);
    Crom::flushRepositories();

    return Crom::form('apply');
}

it('embeds a signed timing token and multipart enctype for file forms', function () {
    makeUploadForm();

    $html = tpl('{{ form:apply }}');

    expect($html)
        ->toContain('enctype="multipart/form-data"')
        ->toContain('name="'.FormProtector::STARTED_FIELD.'"')
        ->toContain('type="file"')
        ->toContain('name="cv"')
        ->toContain('accept=".pdf,.txt"');
});

it('stores uploaded files on the assets disk', function () {
    Storage::fake('public');
    makeUploadForm();

    $file = UploadedFile::fake()->create('resume.pdf', 20, 'application/pdf');

    $this->from('/apply')->post(route('crom.forms.submit', 'apply'), [
        'name' => 'Ada',
        'cv' => $file,
        'website' => '',
    ])->assertRedirect('/apply#form-apply');

    $submission = app(\Crom\Contracts\SubmissionRepository::class)->all('apply')->first();
    expect($submission->get('name'))->toBe('Ada')
        ->and($submission->get('cv'))->toBeString()
        ->and(Storage::disk('public')->exists('assets/'.$submission->get('cv')))->toBeTrue();
});

it('silently drops submissions that arrive too quickly', function () {
    config(['crom.forms.spam.min_seconds' => 5]);
    makeContactForm();

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Bot',
        'email' => 'bot@example.com',
        'message' => 'spam',
        'website' => '',
        FormProtector::STARTED_FIELD => app(FormProtector::class)->startedToken(),
    ])->assertRedirect('/contact#form-contact');

    expect(contactSubmissions())->toBe([]);
});

it('accepts submissions after the minimum delay', function () {
    config(['crom.forms.spam.min_seconds' => 1, 'crom.forms.spam.max_seconds' => 3600]);
    makeContactForm();

    $token = \Illuminate\Support\Facades\Crypt::encryptString((string) (time() - 2));

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello',
        'website' => '',
        FormProtector::STARTED_FIELD => $token,
    ])->assertRedirect('/contact#form-contact');

    expect(contactSubmissions())->toHaveCount(1);
});

it('rejects submissions when captcha verification fails', function () {
    config([
        'crom.forms.captcha.driver' => 'turnstile',
        'crom.forms.captcha.site_key' => 'site',
        'crom.forms.captcha.secret_key' => 'secret',
    ]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);
    makeContactForm();

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello',
        'website' => '',
        FormProtector::CAPTCHA_FIELD => 'bad-token',
    ])->assertRedirect('/contact#form-contact')
        ->assertSessionHasErrors([FormProtector::CAPTCHA_FIELD], null, 'form_contact');

    expect(contactSubmissions())->toBe([]);
});

it('accepts submissions when captcha verification succeeds', function () {
    config([
        'crom.forms.captcha.driver' => 'recaptcha',
        'crom.forms.captcha.site_key' => 'site',
        'crom.forms.captcha.secret_key' => 'secret',
    ]);
    Http::fake(['www.google.com/*' => Http::response(['success' => true])]);
    makeContactForm();

    $html = tpl('{{ form:contact }}');
    expect($html)->toContain('g-recaptcha')->toContain('site');

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello',
        'website' => '',
        FormProtector::CAPTCHA_FIELD => 'ok-token',
    ])->assertRedirect('/contact#form-contact');

    expect(contactSubmissions())->toHaveCount(1);
});
