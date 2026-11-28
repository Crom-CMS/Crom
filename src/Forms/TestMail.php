<?php

declare(strict_types=1);

namespace Crom\Forms;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Short message used by the Utilities "test email" action.
 */
class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Crom test email');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>This is a test email from Crom. If you received it, mail is configured correctly.</p>');
    }
}
