<?php

use Crom\Cp\Auth\ResetPasswordNotification;
use Crom\Facades\Crom;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('redirects guests to the login page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('crom.login'));
})->with(['crom.dashboard', 'crom.collections.index', 'crom.globals.index', 'crom.assets.index', 'crom.users.index']);

it('answers JSON endpoints for guests with 401', function () {
    $this->getJson(route('crom.assets.browse'))->assertUnauthorized();
});

it('shows the login form', function () {
    $this->get(route('crom.login'))->assertOk()->assertSee(__('Log in'));
});

it('logs a user in and out', function (string $driver) {
    useDriver($driver);
    $user = makeUser();

    $this->post(route('crom.login.attempt'), ['email' => 'admin@example.com', 'password' => 'secret-password'])
        ->assertRedirect(route('crom.dashboard'));
    $this->assertAuthenticatedAs($user, 'crom');

    $this->post(route('crom.logout'))->assertRedirect(route('crom.login'));
    $this->assertGuest('crom');
})->with('drivers');

it('rejects wrong credentials', function () {
    makeUser();

    $this->from(route('crom.login'))
        ->post(route('crom.login.attempt'), ['email' => 'admin@example.com', 'password' => 'nope'])
        ->assertRedirect(route('crom.login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest('crom');
});

it('rate limits login attempts', function () {
    makeUser();

    foreach (range(1, 5) as $ignored) {
        $this->post(route('crom.login.attempt'), ['email' => 'admin@example.com', 'password' => 'nope']);
    }

    $this->post(route('crom.login.attempt'), ['email' => 'admin@example.com', 'password' => 'secret-password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest('crom');
});

it('refuses users without the cp permission', function () {
    $user = makeUser(super: false);

    $this->actingAs($user, 'crom')->get(route('crom.dashboard'))->assertForbidden();
});

it('redirects logged in users away from the login page', function () {
    loginToCp();

    $this->get(route('crom.login'))->assertRedirect(route('crom.dashboard'));
});

it('emails a password reset link and resets the password', function () {
    Notification::fake();
    $user = makeUser();

    $this->post(route('crom.password.email'), ['email' => 'admin@example.com'])->assertSessionHas('crom.status');

    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token, $user) {
        $token = $notification->token;

        return str_contains($notification->toMail($user)->actionUrl, '/crom/reset-password/');
    });

    $this->post(route('crom.password.update'), [
        'token' => $token,
        'email' => 'admin@example.com',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertRedirect(route('crom.login'));

    expect(Hash::check('brand-new-password', Crom::users()->findByEmail('admin@example.com')->passwordHash()))->toBeTrue();
});

it('does not reveal whether an email exists', function () {
    Notification::fake();

    $this->post(route('crom.password.email'), ['email' => 'nobody@example.com'])->assertSessionHas('crom.status');
    Notification::assertNothingSent();
});

it('rejects an invalid reset token', function () {
    makeUser();

    $this->post(route('crom.password.update'), [
        'token' => 'bogus',
        'email' => 'admin@example.com',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertSessionHasErrors('email');
});

it('uses the crom password broker', function () {
    expect(Password::broker('crom'))->not->toBeNull();
});
