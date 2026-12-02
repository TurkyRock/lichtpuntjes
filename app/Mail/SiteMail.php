<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content, Envelope, Headers};

class SiteMail extends Mailable
{
    public function __construct(
        public readonly string $heading,
        public readonly string $intro,
        public readonly array $items,
        public readonly string $language,
        public readonly string $unsubscribeUrl,
        public readonly string $preferencesUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: str_replace(["\r","\n"],' ',$this->heading));
    }

    public function content(): Content
    {
        return new Content(view:'mail.site-mail');
    }

    public function headers(): Headers
    {
        return new Headers(text:['List-Unsubscribe'=>'<'.$this->unsubscribeUrl.'>']);
    }
}
