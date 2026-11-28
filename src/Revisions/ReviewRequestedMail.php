<?php

declare(strict_types=1);

namespace Crom\Revisions;

use Crom\Content\Entry;
use Crom\Content\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Notifies reviewers that an entry was submitted for review.
 */
class ReviewRequestedMail extends Mailable
{
    public function __construct(
        public readonly Entry $entry,
        public readonly ?User $author = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Review requested: :title', ['title' => $this->entry->title()]),
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: sprintf(
                '<p>%s</p><p><a href="%s">%s</a></p>',
                e(__(':author submitted “:title” for review.', [
                    'author' => $this->author?->name() ?? __('Someone'),
                    'title' => $this->entry->title(),
                ])),
                e(route('crom.entries.edit', [$this->entry->collectionHandle(), $this->entry->id()])),
                e(__('Open in the control panel')),
            ),
        );
    }
}
