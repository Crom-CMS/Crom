<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Blueprints\Field;
use Crom\Contracts\FormRepository;
use Crom\Events\FormSubmitted;
use Crom\Fieldtypes\Files;
use Crom\Forms\Form;
use Crom\Forms\FormProtector;
use Crom\Forms\FormUploader;
use Crom\Forms\FormView;
use Crom\Forms\Submission;
use Crom\Forms\SubmissionMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Receives front-end form submissions: honeypot, timing, captcha, validation,
 * file uploads, storage, FormSubmitted event and notification emails.
 *
 * No IP address or user agent is stored with submissions.
 */
class FormController
{
    public function __invoke(
        Request $request,
        FormRepository $forms,
        FormProtector $protector,
        FormUploader $uploader,
        string $form,
    ): RedirectResponse|JsonResponse {
        $form = $forms->find($form);
        abort_if($form === null, 404);

        if (filled($request->input($form->honeypot()))) {
            return $this->succeeded($request, $form);
        }

        // Silent drop for bots that submit too fast / with a stale or missing token.
        if ($protector->startedTooFastOrExpired($request)) {
            return $this->succeeded($request, $form);
        }

        if ($protector->captchaFailed($request)) {
            return $this->failed($request, $form, [FormProtector::CAPTCHA_FIELD => [__('Please complete the captcha.')]]);
        }

        $fields = $form->fields();
        $values = [];

        foreach ($fields as $field) {
            $value = $field->fieldtype() instanceof Files
                ? $request->file($field->handle())
                : $request->input($field->handle());
            data_set($values, $field->handle(), $value);
        }

        $conditionValues = [];
        foreach ($fields as $field) {
            $raw = data_get($values, $field->handle());
            $filled = $raw instanceof \Illuminate\Http\UploadedFile
                || (is_array($raw) && $raw !== []);
            data_set($conditionValues, $field->handle(), $filled ? '1' : $raw);
        }

        $visible = $fields->filter(fn (Field $field) => $field->conditionsMet($conditionValues));

        $rules = [];
        $attributes = [];

        foreach ($visible as $field) {
            $handle = $field->handle();
            $attributes[$handle] = mb_strtolower($field->display());
            $fieldtype = $field->fieldtype();

            if ($fieldtype instanceof Files) {
                if ($fieldtype->single()) {
                    $rules[$handle] = array_values(array_unique(array_merge(
                        in_array('required', $field->rules(), true) ? ['required'] : ['nullable'],
                        $fieldtype->fileRules(),
                    )));
                } else {
                    $rules[$handle] = array_values(array_unique(array_merge(
                        in_array('required', $field->rules(), true) ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
                        ['max:'.$fieldtype->maxFiles()],
                    )));
                    $rules[$handle.'.*'] = $fieldtype->fileRules();
                    $attributes[$handle.'.*'] = mb_strtolower($field->display());
                }

                continue;
            }

            $rules[$handle] = $field->rules();
        }

        $validator = Validator::make($values, $rules, [], $attributes);

        if ($validator->fails()) {
            return $this->failed($request, $form, $validator->errors()->toArray());
        }

        $data = [];

        foreach ($visible as $field) {
            $fieldtype = $field->fieldtype();
            $raw = data_get($values, $field->handle());

            if ($fieldtype instanceof Files) {
                data_set($data, $field->handle(), $uploader->store($form, $field, $raw));
                continue;
            }

            data_set($data, $field->handle(), $field->process($raw));
        }

        $submission = Submission::make($form->handle(), $data);

        if ($form->storesSubmissions()) {
            $submission->save();
        }

        event(new FormSubmitted($form, $submission));

        foreach ($form->notifications() as $notification) {
            try {
                Mail::to($notification['to'])->send(new SubmissionMail($form, $submission, $notification['subject'], $notification['reply_to']));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->succeeded($request, $form);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function failed(Request $request, Form $form, array $errors): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['message' => collect($errors)->flatten()->first(), 'errors' => $errors], 422);
        }

        $bag = new \Illuminate\Support\MessageBag($errors);

        return back()
            ->withErrors($bag, $form->errorBag())
            ->withInput($request->except(array_merge(
                ['_token', $form->honeypot(), FormProtector::STARTED_FIELD, FormProtector::CAPTCHA_FIELD, 'cf-turnstile-response', 'g-recaptcha-response'],
                $form->fields()->filter(fn (Field $f) => $f->fieldtype() instanceof Files)->map->handle()->all(),
            )))
            ->with(FormView::LAST_FORM_KEY, $form->handle())
            ->withFragment('form-'.$form->handle());
    }

    private function succeeded(Request $request, Form $form): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['success' => true, 'message' => $form->successMessage()]);
        }

        $response = $form->redirect() ? redirect()->to($form->redirect()) : back()->withFragment('form-'.$form->handle());

        return $response->with($form->sessionKey(), true);
    }
}
