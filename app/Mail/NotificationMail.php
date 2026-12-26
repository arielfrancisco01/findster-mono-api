<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email genérico em português: título, texto e, se houver, um botão para a plataforma. Sem dados pessoais. */
class NotificationMail extends Mailable
{
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly string $text,
        public readonly ?string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Findster: '.$this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.notification');
    }
}
