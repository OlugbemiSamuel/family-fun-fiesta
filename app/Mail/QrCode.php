<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QrCode extends Mailable
{
    use Queueable, SerializesModels;

    public $user;

    public $qrCode;

    public $category;

    public $admits;

    /**
     * Create a new message instance.
     */
    public function __construct($user, $file, $category, $admits = null)
    {
        $this->user = $user;
        $this->qrCode = $file;
        $this->category = $category;
        $this->admits = $admits ?? $category?->admits ?? 1;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'FunFiesta',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.qr-code',
        );
    }

    /**
     * The QR is embedded in the email body only. No attachment is sent.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
