<x-crom::auth-layout :title="__('Reset your password')">
    <form method="POST" action="{{ route('crom.password.email') }}" class="space-y-5">
        @csrf
        <p class="text-sm text-zinc-600">{{ __('Enter your email address and we will send you a link to choose a new password.') }}</p>
        <div class="space-y-1.5">
            <label for="email" class="label">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   @class(['input', 'input-error' => $errors->has('email')])>
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="btn btn-primary w-full">{{ __('Send reset link') }}</button>
        <p class="text-center text-sm"><a href="{{ route('crom.login') }}" class="text-accent-700 hover:underline">{{ __('Back to login') }}</a></p>
    </form>
</x-crom::auth-layout>
