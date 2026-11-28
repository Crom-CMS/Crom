<?php

declare(strict_types=1);

namespace Crom\Forms;

use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\Field;
use Crom\Contracts\FormRepository;
use Crom\Contracts\SubmissionRepository;
use Illuminate\Support\Collection;

/**
 * A front-end form, stored as content/forms/{handle}.yaml. Its fields come from
 * the blueprint resources/blueprints/forms/{handle}.yaml.
 *
 * Config: title, store (keep submissions, default true), honeypot (field name),
 * email (notifications: to, subject, reply_to), success_message, redirect, submit_label.
 * Site-wide spam timing and captcha live in config/crom.php → forms.
 */
class Form
{
    /** Fieldtypes a visitor can fill in. Other fields of the blueprint are ignored. */
    public const FIELDTYPES = [
        'text', 'textarea', 'markdown', 'rich_text', 'select', 'radio', 'checkboxes', 'button_group',
        'toggle', 'integer', 'range', 'date', 'time', 'color', 'list', 'link', 'code', 'files',
    ];

    public const DEFAULT_HONEYPOT = 'website';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $handle,
        private array $config = [],
    ) {}

    public static function make(string $handle, array $config = []): self
    {
        return new self($handle, $config);
    }

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return (string) ($this->config['title'] ?? ucfirst(str_replace(['_', '-'], ' ', $this->handle)));
    }

    public function storesSubmissions(): bool
    {
        return ($this->config['store'] ?? true) !== false;
    }

    public function honeypot(): string
    {
        $name = $this->config['honeypot'] ?? null;

        return is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/', $name) ? $name : self::DEFAULT_HONEYPOT;
    }

    /**
     * @return array<int, array{to: array<int, string>, subject: string, reply_to: ?string}>
     */
    public function notifications(): array
    {
        $notifications = [];

        foreach ((array) ($this->config['email'] ?? []) as $email) {
            if (! is_array($email)) {
                continue;
            }

            $to = array_values(array_filter(
                array_map('trim', is_array($email['to'] ?? null) ? $email['to'] : explode(',', (string) ($email['to'] ?? ''))),
                fn (string $address) => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
            ));

            if ($to !== []) {
                $notifications[] = [
                    'to' => $to,
                    'subject' => (string) (($email['subject'] ?? '') ?: __('New submission: :form', ['form' => $this->title()])),
                    'reply_to' => is_string($email['reply_to'] ?? null) && $email['reply_to'] !== '' ? $email['reply_to'] : null,
                ];
            }
        }

        return $notifications;
    }

    public function successMessage(): string
    {
        return (string) (($this->config['success_message'] ?? '') ?: __('Thank you! Your message has been sent.'));
    }

    public function submitLabel(): string
    {
        return (string) (($this->config['submit_label'] ?? '') ?: __('Send'));
    }

    /**
     * Where to send the visitor after a successful submission (a path or URL), or null to go back.
     */
    public function redirect(): ?string
    {
        $redirect = $this->config['redirect'] ?? null;

        return is_string($redirect) && preg_match('~^(/(?!/)|https?://)~i', $redirect) ? $redirect : null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function set(string $key, mixed $value): static
    {
        $this->config[$key] = $value;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    public function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forForm($this);
    }

    /**
     * The fields visitors fill in, in blueprint order.
     *
     * @return Collection<string, Field>
     */
    public function fields(): Collection
    {
        return $this->blueprint()->fields()->filter(fn (Field $field) => in_array($field->type(), self::FIELDTYPES, true));
    }

    /**
     * Name of the validation error bag, so several forms on one page keep their own errors.
     */
    public function errorBag(): string
    {
        return 'form_'.$this->handle;
    }

    public function sessionKey(): string
    {
        return 'crom.forms.'.$this->handle.'.success';
    }

    public function actionUrl(): string
    {
        return route('crom.forms.submit', $this->handle);
    }

    public function acceptsFiles(): bool
    {
        return $this->fields()->contains(fn (Field $field) => $field->type() === 'files');
    }

    public function submissionCount(): int
    {
        return app(SubmissionRepository::class)->count($this->handle);
    }

    public function save(): static
    {
        app(FormRepository::class)->save($this);

        return $this;
    }

    public function delete(): void
    {
        app(SubmissionRepository::class)->deleteForm($this->handle);
        app(FormRepository::class)->delete($this);
    }
}
