<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Forms\Form;
use Crom\Forms\Submission;

/**
 * Dispatched after a visitor submitted a form, once it is stored (if the form keeps submissions)
 * and before notification emails are sent.
 */
class FormSubmitted
{
    public function __construct(
        public readonly Form $form,
        public readonly Submission $submission,
    ) {}
}
