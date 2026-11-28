<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * "Forgot password" e-mails and password resets for CP users.
 */
class PasswordController
{
    public function showForgot(): View
    {
        return view('crom::cp.auth.forgot');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::broker('crom')->sendResetLink($request->only('email'));

        // Same answer whether or not the address exists, to avoid leaking accounts.
        return back()->with('crom.status', __('If that address belongs to an account, a reset link is on its way.'));
    }

    public function showReset(Request $request, string $token): View
    {
        return view('crom::cp.auth.reset', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker('crom')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->setPassword($password)->setRememberToken(null);
                $user->save();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()->route('crom.login')->with('crom.status', __('Your password has been reset. You can log in now.'));
    }
}
