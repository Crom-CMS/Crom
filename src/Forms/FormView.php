<?php

declare(strict_types=1);

namespace Crom\Forms;

use Crom\Blueprints\Field;
use Crom\Fieldtypes\Concerns\HasOptions;
use Illuminate\Support\HtmlString;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * What a template needs to render a form: the opening tag (with CSRF and honeypot),
 * the fields with their old values and errors, and the success state.
 */
class FormView
{
    public const LAST_FORM_KEY = 'crom.forms.last';

    public function __construct(public readonly Form $form) {}

    public function errors(): MessageBag
    {
        $errors = session('errors');

        return $errors instanceof ViewErrorBag ? $errors->getBag($this->form->errorBag()) : new MessageBag;
    }

    public function success(): bool
    {
        return (bool) session($this->form->sessionKey(), false);
    }

    /**
     * @param  array<string, string>  $attributes  extra attributes of the <form> tag
     */
    public function open(array $attributes = []): HtmlString
    {
        $protector = app(FormProtector::class);
        $attributes = ['id' => 'form-'.$this->form->handle()] + $attributes + [
            'method' => 'POST',
            'action' => $this->form->actionUrl(),
        ];

        if ($this->form->acceptsFiles() && ! isset($attributes['enctype'])) {
            $attributes['enctype'] = 'multipart/form-data';
        }

        $html = '<form';

        foreach ($attributes as $name => $value) {
            if (preg_match('/^[a-z][a-z0-9_:-]*$/i', (string) $name)) {
                $html .= ' '.$name.'="'.e((string) $value).'"';
            }
        }

        $honeypot = e($this->form->honeypot());

        // When static caching is capturing, CSRF + started tokens become nocache regions
        // so forms keep working on cached pages (both app and file strategies).
        $extra = app(\Crom\StaticCaching\NocacheManager::class)->formSecurityFields($protector->startedToken())
            .'<div style="position:absolute;left:-10000px;" aria-hidden="true">'
            .'<label for="'.$honeypot.'-'.e($this->form->handle()).'">'.e(__('Leave this field empty')).'</label>'
            .'<input type="text" id="'.$honeypot.'-'.e($this->form->handle()).'" name="'.$honeypot.'" value="" tabindex="-1" autocomplete="off">'
            .'</div>';

        if ($protector->captchaEnabled()) {
            $extra .= $this->captchaHtml($protector);
        }

        return new HtmlString($html.'>'.$extra);
    }

    private function captchaHtml(FormProtector $protector): string
    {
        $driver = $protector->captchaDriver();
        $siteKey = e((string) $protector->captchaSiteKey());
        $field = e(FormProtector::CAPTCHA_FIELD);

        if ($driver === 'turnstile') {
            return '<div class="cf-turnstile" data-sitekey="'.$siteKey.'" data-callback="cromCaptchaDone"></div>'
                .'<input type="hidden" name="'.$field.'" value="" id="crom-captcha-'.$this->form->handle().'">'
                .'<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
                .'<script>window.cromCaptchaDone=function(t){var el=document.getElementById("crom-captcha-'.$this->form->handle().'");if(el)el.value=t;}</script>';
        }

        return '<div class="g-recaptcha" data-sitekey="'.$siteKey.'" data-callback="cromCaptchaDone"></div>'
            .'<input type="hidden" name="'.$field.'" value="" id="crom-captcha-'.$this->form->handle().'">'
            .'<script src="https://www.google.com/recaptcha/api.js" async defer></script>'
            .'<script>window.cromCaptchaDone=function(t){var el=document.getElementById("crom-captcha-'.$this->form->handle().'");if(el)el.value=t;}</script>';
    }

    public function close(): HtmlString
    {
        return new HtmlString('</form>');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fields(): array
    {
        $errors = $this->errors();
        $useOld = session(self::LAST_FORM_KEY) === $this->form->handle();

        return $this->form->fields()->values()->map(function (Field $field) use ($errors, $useOld) {
            $fieldtype = $field->fieldtype();
            $handle = $field->handle();
            $value = $useOld ? old($handle) : $field->preProcess(null);
            $multiple = $field->type() === 'checkboxes' || ($field->type() === 'select' && (bool) $field->get('multiple'));
            $selected = array_map('strval', array_filter((array) $value, 'is_scalar'));

            $filesMultiple = $field->type() === 'files' && method_exists($fieldtype, 'single') && ! $fieldtype->single();
            $accept = $field->type() === 'files' && method_exists($fieldtype, 'extensions')
                ? implode(',', array_map(fn ($ext) => '.'.$ext, $fieldtype->extensions()))
                : null;

            $data = [
                'handle' => $handle,
                'name' => self::inputName($handle).(($multiple || $filesMultiple) ? '[]' : ''),
                'id' => 'form-'.$this->form->handle().'-'.str_replace('.', '-', $handle),
                'display' => $field->display(),
                'instructions' => $field->instructions(),
                'type' => $field->type(),
                'input_type' => $field->type() === 'text' ? (string) $field->get('input_type', 'text') : null,
                'placeholder' => $field->get('placeholder'),
                'rows' => (int) $field->get('rows', 5),
                'required' => in_array('required', $field->rules(), true),
                'multiple' => $multiple || $filesMultiple,
                'accept' => $accept,
                'width' => $field->width(),
                'value' => is_array($value) ? $value : (is_scalar($value) ? (string) $value : ''),
                'checked' => in_array($value, [true, 1, '1', 'on'], true),
                'options' => in_array(HasOptions::class, class_uses_recursive($fieldtype), true)
                    ? array_map(fn (string $optionValue, string $label) => [
                        'value' => $optionValue,
                        'label' => $label,
                        'selected' => in_array($optionValue, $selected, true),
                    ], array_map('strval', array_keys($fieldtype->options())), array_values($fieldtype->options()))
                    : [],
                'error' => $errors->first($handle) ?: null,
            ];

            $data['input'] = new HtmlString(view('crom::forms.input', ['field' => $data])->render());
            $data['html'] = new HtmlString(view('crom::forms.field', ['field' => $data])->render());

            return $data;
        })->all();
    }

    /**
     * Template variables of a form.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $errors = $this->errors();

        return [
            'handle' => $this->form->handle(),
            'title' => $this->form->title(),
            'action' => $this->form->actionUrl(),
            'fields' => $this->fields(),
            'errors' => $errors->all(),
            'has_errors' => $errors->isNotEmpty(),
            'success' => $this->success(),
            'success_message' => $this->form->successMessage(),
            'submit_label' => $this->form->submitLabel(),
        ];
    }

    /**
     * The complete default form.
     */
    public function render(array $attributes = []): HtmlString
    {
        return new HtmlString(view('crom::forms.default', ['view' => $this, 'attributes' => $attributes] + $this->toArray())->render());
    }

    /**
     * "contact.email" → "contact[email]".
     */
    public static function inputName(string $handle): string
    {
        $parts = explode('.', $handle);

        return array_shift($parts).implode('', array_map(fn (string $part) => '['.$part.']', $parts));
    }
}
