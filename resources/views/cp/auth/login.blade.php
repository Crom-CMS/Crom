<x-crom::auth-layout :title="__('Log in')">
    <form method="POST" action="{{ route('crom.login.attempt') }}" class="space-y-5">
        @csrf
        <div class="space-y-1.5">
            <label for="email" class="label">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                   @class(['input', 'input-error' => $errors->has('email')]) @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email') <p id="email-error" class="error">{{ $message }}</p> @enderror
        </div>
        <div class="space-y-1.5">
            <div class="flex items-center justify-between">
                <label for="password" class="label">{{ __('Password') }}</label>
                <a href="{{ route('crom.password.request') }}" class="text-xs text-accent-700 hover:underline">{{ __('Forgot password?') }}</a>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
        </div>
        <label class="flex items-center gap-2 text-sm text-zinc-700">
            <input type="checkbox" name="remember" value="1" class="checkbox" @checked(old('remember'))>
            {{ __('Remember me') }}
        </label>
        <button type="submit" class="btn btn-primary w-full">{{ __('Log in') }}</button>
    </form>
</x-crom::auth-layout>
