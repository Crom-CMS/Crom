<x-crom::auth-layout :title="__('Choose a new password')">
    <form method="POST" action="{{ route('crom.password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="space-y-1.5">
            <label for="email" class="label">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username"
                   @class(['input', 'input-error' => $errors->has('email')])>
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="space-y-1.5">
            <label for="password" class="label">{{ __('New password') }}</label>
            <input id="password" name="password" type="password" required autocomplete="new-password"
                   @class(['input', 'input-error' => $errors->has('password')])>
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="space-y-1.5">
            <label for="password_confirmation" class="label">{{ __('Confirm password') }}</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
        </div>
        <button type="submit" class="btn btn-primary w-full">{{ __('Reset password') }}</button>
    </form>
</x-crom::auth-layout>
