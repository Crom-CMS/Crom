<?php

declare(strict_types=1);

use Crom\Blueprints\BlueprintRepository;
use Crom\Contracts\SubmissionRepository;
use Crom\Events\FormSubmitted;
use Crom\Facades\Crom;
use Crom\Forms\Form;
use Crom\Forms\Submission;
use Crom\Forms\SubmissionMail;
use Crom\Support\Yaml;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('crom-forms|127.0.0.1');
});

function makeContactForm(array $config = [], ?array $fields = null): Form
{
    $form = Form::make('contact', ['title' => 'Contact'] + $config)->save();

    if ($fields !== null) {
        app(BlueprintRepository::class)->write('forms/contact', ['title' => 'Contact', 'fields' => $fields]);
        Crom::flushRepositories();
    }

    return $form;
}

function contactSubmissions(): array
{
    return app(SubmissionRepository::class)->all('contact')->all();
}

it('stores forms as YAML and gives them a contact blueprint by default', function () {
    makeContactForm(['store' => false, 'email' => [['to' => 'a@example.com, nope', 'subject' => 'Hi', 'reply_to' => 'email']]]);

    $form = Crom::form('contact');

    expect(Yaml::parseFile(contentPath('forms/contact.yaml'))['title'])->toBe('Contact')
        ->and(Crom::forms()->keys()->all())->toBe(['contact'])
        ->and($form->fields()->keys()->all())->toBe(['name', 'email', 'message'])
        ->and($form->storesSubmissions())->toBeFalse()
        ->and($form->honeypot())->toBe('website')
        ->and($form->notifications())->toBe([['to' => ['a@example.com'], 'subject' => 'Hi', 'reply_to' => 'email']]);
});

it('renders a form with CSRF token, honeypot and fields', function () {
    makeContactForm(['submit_label' => 'Say hi']);

    $html = tpl('{{ form:contact class="my-form" }}');

    expect($html)
        ->toContain('<form id="form-contact" class="my-form" method="POST" action="'.route('crom.forms.submit', 'contact').'"')
        ->toContain('name="_token"')
        ->toContain('name="'.\Crom\Forms\FormProtector::STARTED_FIELD.'"')
        ->toContain('name="website"')
        ->toContain('type="email" id="form-contact-email" name="email"')
        ->toContain('<textarea id="form-contact-message" name="message"')
        ->toContain('required')
        ->toContain('Say hi');
});

it('exposes fields to a custom form body', function () {
    makeContactForm();

    $html = tpl('{{ form:contact }}{{ fields }}[{{ handle }}:{{ display }}:{{ if required }}req{{ /if }}]{{ /fields }}{{ /form:contact }}');

    expect($html)->toContain('[name:Name:req][email:Email:req][message:Message:req]')
        ->toContain('name="_token"')
        ->toEndWith('</form>');
});

it('renders through the Blade component and the helper', function () {
    makeContactForm();
    writeView('page.blade.php', '<x-crom::form handle="contact" class="blade-form" />|{{ crom_form(\'missing\') === null ? "none" : "" }}');

    $html = view('page')->render();

    expect($html)->toContain('class="blade-form"')->toContain('name="message"')->toContain('|none');
});

it('stores a valid submission and flashes success', function (string $driver) {
    useDriver($driver);
    makeContactForm();
    Event::fake([FormSubmitted::class]);

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => ' Ada ',
        'email' => 'ada@example.com',
        'message' => 'Hello there',
        'website' => '',
        'is_admin' => 'yes',
    ])->assertRedirect('/contact#form-contact')->assertSessionHas('crom.forms.contact.success', true);

    $submissions = contactSubmissions();

    expect($submissions)->toHaveCount(1)
        ->and($submissions[0]->data())->toBe(['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello there'])
        ->and(Crom::form('contact')->submissionCount())->toBe(1);

    Event::assertDispatched(FormSubmitted::class, fn (FormSubmitted $event) => $event->submission->get('name') === 'Ada');
})->with('drivers');

it('sends back errors and old input when validation fails', function () {
    makeContactForm();

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), ['name' => 'Ada', 'email' => 'not-an-email'])
        ->assertRedirect('/contact#form-contact')
        ->assertSessionHasErrors(['email', 'message'], null, 'form_contact');

    expect(contactSubmissions())->toBe([]);

    $html = tpl('{{ form:contact }}');

    expect($html)->toContain('value="Ada"')
        ->toContain('value="not-an-email"')
        ->toContain('id="form-contact-message-error"')
        ->toContain('aria-invalid="true"');
});

it('keeps other forms on the page free of these errors', function () {
    makeContactForm();
    Form::make('newsletter', ['title' => 'Newsletter'])->save();

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), ['name' => 'Ada']);

    expect(tpl('{{ form:newsletter }}'))->not->toContain('value="Ada"')->not->toContain('-error"');
});

it('drops submissions that fill the honeypot, pretending they worked', function () {
    makeContactForm(['honeypot' => 'fax']);

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), ['name' => 'Bot', 'fax' => 'spam'])
        ->assertRedirect('/contact#form-contact')
        ->assertSessionHas('crom.forms.contact.success');

    expect(contactSubmissions())->toBe([]);
});

it('emails notifications and can skip storage', function () {
    Mail::fake();
    makeContactForm(['store' => false, 'redirect' => '/thanks', 'email' => [['to' => 'team@example.com', 'reply_to' => 'email']]]);

    $this->post(route('crom.forms.submit', 'contact'), ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hi'])
        ->assertRedirect('/thanks');

    expect(contactSubmissions())->toBe([]);

    Mail::assertSent(SubmissionMail::class, function (SubmissionMail $mail) {
        $mail->render();

        return $mail->hasTo('team@example.com')
            && $mail->hasReplyTo('ada@example.com')
            && $mail->hasSubject('New submission: Contact');
    });
});

it('still succeeds when a notification cannot be sent', function () {
    makeContactForm(['email' => [['to' => 'team@example.com']]]);
    config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'nope']]);

    $this->post(route('crom.forms.submit', 'contact'), ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hi'])
        ->assertSessionHas('crom.forms.contact.success');

    expect(contactSubmissions())->toHaveCount(1);
});

it('answers JSON requests', function () {
    makeContactForm(['success_message' => 'Got it']);

    $this->postJson(route('crom.forms.submit', 'contact'), ['name' => 'Ada'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'message']);

    $this->postJson(route('crom.forms.submit', 'contact'), ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hi'])
        ->assertOk()
        ->assertJson(['success' => true, 'message' => 'Got it']);
});

it('only keeps fields visitors can fill in, and respects conditions', function () {
    makeContactForm([], [
        ['handle' => 'topic', 'field' => ['type' => 'select', 'options' => ['sales' => 'Sales', 'other' => 'Other'], 'validate' => ['required']]],
        ['handle' => 'details', 'field' => ['type' => 'text', 'validate' => ['required'], 'if' => ['topic' => 'equals other']]],
        ['handle' => 'interests', 'field' => ['type' => 'checkboxes', 'options' => ['a', 'b']]],
        ['handle' => 'agree', 'field' => ['type' => 'toggle']],
        ['handle' => 'author', 'field' => ['type' => 'entries']],
    ]);

    expect(Crom::form('contact')->fields()->keys()->all())->toBe(['topic', 'details', 'interests', 'agree']);

    $this->post(route('crom.forms.submit', 'contact'), ['topic' => 'nope'])
        ->assertSessionHasErrors(['topic'], null, 'form_contact');

    $this->post(route('crom.forms.submit', 'contact'), [
        'topic' => 'sales', 'details' => 'hidden', 'interests' => ['b', 'zzz'], 'agree' => '1', 'author' => ['x'],
    ])->assertSessionHasNoErrors();

    expect(contactSubmissions()[0]->data())->toBe(['topic' => 'sales', 'interests' => ['b'], 'agree' => true]);

    $html = tpl('{{ form:contact }}');

    expect($html)->toContain('<option value="sales"')->toContain('name="interests[]"')->toContain('type="checkbox" id="form-contact-agree"');
});

it('rate limits submissions per IP address', function () {
    config(['crom.forms.throttle' => 2]);
    makeContactForm();

    $this->post(route('crom.forms.submit', 'contact'), ['website' => 'x'])->assertRedirect();
    $this->post(route('crom.forms.submit', 'contact'), ['website' => 'x'])->assertRedirect();
    $this->post(route('crom.forms.submit', 'contact'), ['website' => 'x'])->assertStatus(429);
});

it('returns 404 for unknown forms', function () {
    $this->post(route('crom.forms.submit', 'nope'), [])->assertNotFound();
    expect(fn () => tpl('{{ form:nope }}'))->toThrow(Exception::class, 'Form "nope" not found');
});

it('lists, creates and configures forms in the control panel', function () {
    loginToCp();
    makeContactForm();

    $this->get(route('crom.forms.index'))->assertOk()->assertSee('Contact')->assertSee('contact');

    $this->post(route('crom.forms.store'), ['title' => 'Newsletter signup'])
        ->assertRedirect(route('crom.forms.show', 'newsletter_signup'));
    $this->post(route('crom.forms.store'), ['title' => 'Again', 'handle' => 'contact'])->assertSessionHasErrors('handle');

    $this->put(route('crom.forms.update', 'contact'), [
        'title' => 'Contact us',
        'store' => '0',
        'redirect' => '//evil.example.com',
    ])->assertSessionHasErrors('redirect');

    $this->put(route('crom.forms.update', 'contact'), [
        'title' => 'Contact us',
        'store' => '0',
        'email' => [['to' => 'nope']],
    ])->assertSessionHasErrors('email.0.to');

    $this->put(route('crom.forms.update', 'contact'), [
        'title' => 'Contact us',
        'store' => '0',
        'honeypot' => 'fax',
        'success_message' => 'Thanks!',
        'redirect' => '/thanks',
        'email' => [['to' => 'a@example.com , b@example.com', 'subject' => '', 'reply_to' => 'email']],
    ])->assertRedirect(route('crom.forms.show', 'contact'));

    expect(Yaml::parseFile(contentPath('forms/contact.yaml')))->toBe([
        'title' => 'Contact us',
        'store' => false,
        'honeypot' => 'fax',
        'success_message' => 'Thanks!',
        'redirect' => '/thanks',
        'email' => [['to' => 'a@example.com, b@example.com', 'reply_to' => 'email']],
    ]);

    $this->get(route('crom.forms.show', 'contact'))->assertOk()->assertSee('Contact us')->assertSee('a@example.com, b@example.com');
    $this->get(route('crom.blueprints.edit', ['forms', 'contact', 'contact']))->assertOk()->assertSee('message');
    $this->get(route('crom.blueprints.index'))->assertOk()->assertSee(route('crom.blueprints.edit', ['forms', 'contact', 'contact']));
});

it('browses, exports and deletes submissions', function (string $driver) {
    useDriver($driver);
    loginToCp();
    makeContactForm();

    $first = Submission::make('contact', ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => "Line one\nLine two"], now()->subMinute())->save();
    $second = Submission::make('contact', ['name' => '=HYPERLINK("x")', 'email' => 'bob@example.com', 'message' => 'Hi'])->save();

    $this->get(route('crom.forms.show', 'contact'))->assertOk()->assertSeeInOrder(['bob@example.com', 'ada@example.com']);
    $this->get(route('crom.forms.submissions.show', ['contact', $first->id()]))->assertOk()->assertSee("Line one\nLine two", false);
    $this->get(route('crom.forms.submissions.show', ['contact', 'nope']))->assertNotFound();

    $csv = $this->get(route('crom.forms.export', 'contact'))->assertOk()->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBFid,date,Name,Email,Message")
        ->toContain("\"'=HYPERLINK(\"\"x\"\")\"")
        ->toContain("\"Line one\nLine two\"");

    $this->delete(route('crom.forms.submissions.destroy', ['contact', $first->id()]))->assertRedirect(route('crom.forms.show', 'contact'));
    expect(contactSubmissions())->toHaveCount(1);

    $this->delete(route('crom.forms.destroy', 'contact'))->assertRedirect(route('crom.forms.index'));
    expect(Crom::form('contact'))->toBeNull()
        ->and(app(SubmissionRepository::class)->count('contact'))->toBe(0);
})->with('drivers');

it('keeps the form pages behind the login', function () {
    makeContactForm();

    $this->get(route('crom.forms.index'))->assertRedirect(route('crom.login'));
    $this->get(route('crom.forms.export', 'contact'))->assertRedirect(route('crom.login'));
});
