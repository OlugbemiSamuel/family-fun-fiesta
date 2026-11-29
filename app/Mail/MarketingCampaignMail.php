<?php

namespace App\Mail;

use App\Models\EmailCampaignLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Throwable;

class MarketingCampaignMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3; // Retry up to 3 times on SMTP hiccups

    public function __construct(public EmailCampaignLog $log) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Exciting Updates From Family Fun Fiesta!',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.marketing',
            with: [
                'name' => $this->log->name ?? 'Valued Guest',
                'trackingUrl' => route('email.track.open', ['token' => $this->log->tracking_token]),
            ],
        );
    }

    public function failed(Throwable $exception): void
    {
        $this->log->update([
            'status' => 'failed',
            'error_message' => $exception->getMessage(),
        ]);
    }
}