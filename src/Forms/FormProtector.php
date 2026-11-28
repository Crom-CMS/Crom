<?php

declare(strict_types=1);

namespace Crom\Forms;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Time-based spam gate and optional Turnstile / reCAPTCHA verification.
 */
final class FormProtector
{
    public const STARTED_FIELD = '_crom_started';

    public const CAPTCHA_FIELD = '_crom_captcha';

    public function __construct(private readonly HttpFactory $http) {}

    public function minSeconds(): int
    {
        return max(0, (int) config('crom.forms.spam.min_seconds', 3));
    }

    public function maxSeconds(): int
    {
        return max($this->minSeconds() + 1, (int) config('crom.forms.spam.max_seconds', 3600));
    }

    public function startedToken(): string
    {
        return Crypt::encryptString((string) time());
    }

    public function startedTooFastOrExpired(Request $request): bool
    {
        // Timing gate disabled when min_seconds is 0 (typical in tests).
        if ($this->minSeconds() === 0) {
            return false;
        }

        $token = (string) $request->input(self::STARTED_FIELD, '');

        if ($token === '') {
            return true;
        }

        try {
            $started = (int) Crypt::decryptString($token);
        } catch (Throwable) {
            return true;
        }

        $elapsed = time() - $started;

        return $elapsed < $this->minSeconds() || $elapsed > $this->maxSeconds();
    }

    public function captchaDriver(): ?string
    {
        $driver = config('crom.forms.captcha.driver');

        return in_array($driver, ['turnstile', 'recaptcha'], true) ? $driver : null;
    }

    public function captchaSiteKey(): ?string
    {
        $key = config('crom.forms.captcha.site_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function captchaSecret(): ?string
    {
        $key = config('crom.forms.captcha.secret_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function captchaEnabled(): bool
    {
        return $this->captchaDriver() !== null && $this->captchaSiteKey() && $this->captchaSecret();
    }

    public function captchaFailed(Request $request): bool
    {
        if (! $this->captchaEnabled()) {
            return false;
        }

        $token = (string) $request->input(self::CAPTCHA_FIELD, '');
        if ($token === '') {
            $token = (string) $request->input(
                $this->captchaDriver() === 'turnstile' ? 'cf-turnstile-response' : 'g-recaptcha-response',
                '',
            );
        }

        if ($token === '') {
            return true;
        }

        $url = $this->captchaDriver() === 'turnstile'
            ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            : 'https://www.google.com/recaptcha/api/siteverify';

        try {
            $response = $this->http->asForm()->post($url, [
                'secret' => $this->captchaSecret(),
                'response' => $token,
                'remoteip' => $request->ip(),
            ]);

            return ! $response->successful() || ! ($response->json('success') === true);
        } catch (Throwable) {
            return true;
        }
    }
}
