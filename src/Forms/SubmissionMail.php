<?php

declare(strict_types=1);

namespace Crom\Forms;

use Crom\Blueprints\Field;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Notification of a new submission. Sent synchronously (no queue worker on shared hosting).
 */
class SubmissionMail extends Mailable
{
    public function __construct(
        public readonly Form $form,
        public readonly Submission $submission,
        private readonly string $mailSubject,
        private readonly ?string $replyToField = null,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToField ? $this->submission->text($this->replyToField) : '';

        return new Envelope(
            subject: $this->mailSubject,
            replyTo: filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? [new Address($replyTo)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'crom::mail.submission',
            with: [
                'form' => $this->form,
                'submission' => $this->submission,
                'rows' => $this->form->fields()->values()->map(fn (Field $field) => [
                    'label' => $field->display(),
                    'value' => $this->submission->text($field->handle()),
                ])->all(),
                'url' => route('crom.forms.submissions.show', [$this->form->handle(), $this->submission->id()]),
            ],
        );
    }
}
