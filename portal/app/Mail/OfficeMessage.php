<?php

namespace App\Mail;

use App\Models\EmailContact;
use App\Models\EmailMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/** A message GMU wrote in the email manager, in the same design as the portal's other emails. */
class OfficeMessage extends Mailable
{
    // `$office`, not `$message`: Laravel keeps that name for itself in a mail view.
    public string $stopUrl;

    public bool $inPortal;

    public function __construct(public EmailMessage $office, public ?string $recipientName, ?EmailContact $contact = null)
    {
        // Signed on the path only, so it holds behind the server's proxy.
        $this->stopUrl = $contact?->exists ? url(URL::signedRoute('emails.stop', $contact, absolute: false)) : url('/');
        $this->inPortal = $contact?->user !== null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: (string) $this->office->subject,
            replyTo: $this->office->reply_to ? [new Address($this->office->reply_to)] : [],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<' . $this->stopUrl . '>']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.office-message');
    }
}
