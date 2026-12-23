<?php

namespace App\Modules\Core\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * REQ-CORE-007, `RN-COM-09`, `CA-COM-010`: correo genérico de un aviso. HTML y
 * texto plano, sin adjuntos; remitente de la plataforma con el nombre del centro
 * como nombre visible; `Reply-To` solo si el centro fija una dirección y, sin
 * ella, el pie pide no responder. Avisar y enlazar.
 */
class NotificationMail extends Mailable
{
    public function __construct(
        public readonly string $senderName,
        public readonly string $givenName,
        public readonly string $subjectLine,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url,
        public readonly string $opaqueRef,
        public readonly ?string $replyToAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->senderName),
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress)],
            subject: $this->subjectLine,
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['X-Notification-Ref' => $this->opaqueRef]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'core::mail.notification',
            text: 'core::mail.notification-text',
            with: [
                'givenName' => $this->givenName,
                'heading' => $this->title,
                'body' => $this->body,
                'url' => $this->url,
                'senderName' => $this->senderName,
                'footerKey' => $this->replyToAddress === null ? 'core.mail.notification.footer' : 'core.mail.notification.footer_reply',
            ],
        );
    }
}
