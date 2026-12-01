<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Category;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QrTicket extends Mailable
{
    use Queueable, SerializesModels;

    public $recipient;

    public $booking;

    public $category;

    public $qrCode;

    /**
     * Attachment definitions: [['path' => string, 'name' => string], ...].
     *
     * @var array<int, array{path: string, name: string}>
     */
    public $pdfPaths;

    /**
     * Create a new message instance.
     *
     * @param  object  $recipient  Buyer or attendee receiving this email
     * @param  Booking  $booking  Ticket used for the email body details
     * @param  array<int, array{path: string, name: string}>  $pdfPaths  PDF attachments
     */
    public function __construct($recipient, Booking $booking, Category $category, ?string $qrCode, array $pdfPaths = [])
    {
        $this->recipient = $recipient;
        $this->booking = $booking;
        $this->category = $category;
        $this->qrCode = $qrCode;
        $this->pdfPaths = $pdfPaths;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'FunFiesta - Your Ticket QR',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.qr-code',
            with: [
                'user' => $this->recipient,
                'booking' => $this->booking,
                'category' => $this->category,
                'qrCode' => $this->qrCode,
                'admits' => $this->booking->quantity,
            ],
        );
    }

    /**
     * Attach every generated PDF: one per purchased ticket for the buyer, or a
     * single page for an individual attendee.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        $attachments = [];

        foreach ($this->pdfPaths as $pdf) {
            $path = is_array($pdf) ? ($pdf['path'] ?? null) : $pdf;

            if (! $path || ! file_exists($path)) {
                continue;
            }

            $name = is_array($pdf) && isset($pdf['name'])
                ? $pdf['name']
                : basename($path);

            $attachments[] = Attachment::fromPath($path)
                ->as($name)
                ->withMime('application/pdf');
        }

        return $attachments;
    }
}
