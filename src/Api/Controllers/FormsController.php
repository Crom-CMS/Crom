<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Contracts\FormRepository;
use Crom\Events\FormSubmitted;
use Crom\Forms\Form;
use Crom\Forms\FormProtector;
use Crom\Forms\FormUploader;
use Crom\Forms\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class FormsController
{
    use RespondsWithApi;

    public function __construct(
        private readonly FormRepository $forms,
        private readonly FormProtector $protector,
        private readonly FormUploader $uploader,
    ) {}

    public function show(Request $request, string $handle): JsonResponse
    {
        return $this->cached($request, 'forms', function () use ($handle) {
            $form = $this->forms->find($handle) ?? abort(404);

            $fields = $form->fields()->map(fn ($field) => [
                'handle' => $field->handle(),
                'type' => $field->type(),
                'display' => $field->display(),
                'instructions' => $field->get('instructions'),
                'required' => $field->isRequired(),
                'width' => $field->get('width'),
            ])->values()->all();

            return $this->json($this->serializer()->wrap([
                'handle' => $form->handle(),
                'title' => $form->title(),
                'honeypot' => $form->honeypot(),
                'submit_label' => $form->submitLabel(),
                'success_message' => $form->successMessage(),
                'fields' => $fields,
            ]));
        });
    }

    public function submit(Request $request, string $handle): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'forms')) {
            // Form submissions: allow when writes enabled OR when forms are public-read + write forms ability,
            // Spec: POST /forms/{handle}/submissions is a write endpoint (separately enabled).
            return $denied;
        }

        $form = $this->forms->find($handle) ?? abort(404);

        if ($request->filled($form->honeypot())) {
            return $this->json($this->serializer()->wrap(['ok' => true]), 201);
        }

        if ($this->protector->startedTooFastOrExpired($request)) {
            return $this->json($this->serializer()->wrap(['ok' => true]), 201);
        }

        $values = [];
        $rules = [];

        foreach ($form->fields() as $field) {
            if (! in_array($field->type(), Form::FIELDTYPES, true)) {
                continue;
            }
            $raw = $request->file($field->handle()) ?? $request->input($field->handle());
            $values[$field->handle()] = $raw;
            $rules[$field->handle()] = $field->rules();
        }

        $validator = Validator::make($values, $rules);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = [];
        foreach ($form->fields() as $field) {
            if (! in_array($field->type(), Form::FIELDTYPES, true)) {
                continue;
            }
            $raw = $values[$field->handle()] ?? null;
            $data[$field->handle()] = $field->type() === 'files'
                ? $this->uploader->store($form, $field, $raw)
                : $field->process($raw);
        }

        $submission = Submission::make($form->handle(), $data);
        if ($form->storesSubmissions()) {
            $submission->save();
        }

        event(new FormSubmitted($form, $submission));

        return $this->json($this->serializer()->wrap([
            'ok' => true,
            'id' => $submission->id(),
            'message' => $form->successMessage(),
        ]), 201);
    }
}
