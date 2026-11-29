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

    public $pdfPaths;

    /**
     * Create a new message instance.
     *
     * @param  object  $recipient  Booker (toggle OFF) or attendee (toggle ON)
     * @param  array<int, string>  $pdfPaths  Paths to generated PDF attachments
     */
    public function __construct($recipient, Booking $booking, Category $category, string $qrCode, array $pdfPaths = [])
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
     * Attach one PDF per ticket purchased.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        $attachments = [];

        foreach ($this->pdfPaths as $index => $pdfPath) {
            if (! file_exists($pdfPath)) {
                continue;
            }

            $groupLabel = $this->booking->group_label ?? 'Ticket';
            $ticketNumber = $this->booking->ticket_number ?? ($index + 1);

            $attachments[] = Attachment::fromPath($pdfPath)
                ->as("{$groupLabel}-Ticket-{$ticketNumber}.pdf")
                ->withMime('application/pdf');
        }

        return $attachments;
    }
}
