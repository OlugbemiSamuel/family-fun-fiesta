<?php

namespace App\Services;

use App\Mail\QrTicket;
use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class QrTicketMailer
{
    /**
     * Send the ticket email for a single booking.
     *
     * @param  Booker|object  $recipient  Booker model (toggle OFF) or attendee
     *                                    object with name/email (toggle ON)
     */
    public function sendForBooking(Booking $booking, Category $category, $recipient): void
    {
        $recipientEmail = $recipient->email ?? null;
        $recipientName = $recipient->name ?? $booking->booker?->name ?? 'Guest';

        if (! $recipientEmail || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The ticket holder does not have a valid email address.');
        }

        $qrPath = $this->generateQrCode($booking);
        $pdfPaths = $this->generatePdf($booking, $category, $qrPath);

        // In local/development with the log mail driver, write to the log instead
        // of failing outright. Production uses a real mail driver.
        if (config('mail.default') === 'log') {
            Log::info('QR ticket email (log driver, not delivered)', [
                'to' => $recipientEmail,
                'code' => $booking->code,
                'category' => $category?->name,
                'ticket' => $booking->ticketLabel(),
                'pdf_count' => count($pdfPaths),
            ]);

            return;
        }

        Mail::to($recipientEmail, $recipientName)->send(new QrTicket(
            $recipient,
            $booking,
            $category,
            $qrPath,
            $pdfPaths
        ));

        $this->recordNotificationSent($booking);
    }

    /**
     * Generate a QR code PNG for the booking's verification URL.
     */
    private function generateQrCode(Booking $booking): string
    {
        $emailKey = str_replace(['@', '.'], ['_at_', '_dot_'], $booking->booker?->email ?? 'unknown');
        $directory = public_path("qrcode/{$emailKey}");
        File::ensureDirectoryExists($directory);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', $booking->code) ?: 'ticket';
        $filename = $directory.'/'.$safeCode.'.png';

        $verifyUrl = rtrim(config('app.url', url('/')), '/').'/t/'.$booking->code;
        \QrCode::color(255, 0, 127)
            ->format('png')
            ->size(600)
            ->generate($verifyUrl, $filename);

        return $filename;
    }

    /**
     * Generate a per-ticket PDF: one page per QR, each labeled
     * "Ticket N of Group M" (or "Ticket N of Standard"). Returns the saved
     * PDF file path.
     *
     * Returns an array with a single path (one PDF per ticket).
     */
    private function generatePdf(Booking $booking, Category $category, string $qrPath): array
    {
        // PDFs are emailed as attachments, never linked publicly. Keep them in
        // private storage so a physical public/tickets directory can never
        // shadow the /tickets route on Apache (which returns 403).
        $emailKey = str_replace(['@', '.'], ['_at_', '_dot_'], $booking->booker?->email ?? 'unknown');
        $directory = storage_path("app/tickets/{$emailKey}");
        File::ensureDirectoryExists($directory);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', $booking->code) ?: 'ticket';
        $pdfPath = $directory.'/'.$safeCode.'.pdf';

        // Skip regeneration if the PDF already exists (idempotent resends).
        if (file_exists($pdfPath)) {
            return [$pdfPath];
        }

        $admitsPerTicket = $category->admitsPerTicket();
        $ticketNumber = (int) ($booking->ticket_number ?: 1);
        $groupLabel = $booking->group_label ?? ($category->isGroup() ? "Group {$ticketNumber}" : 'Standard');
        $attendeeName = $booking->attendee_name ?? $booking->booker?->name ?? 'Guest';
        $attendeeEmail = $booking->attendee_email ?? $booking->booker?->email ?? '';

        $html = view('pdf.ticket', [
            'booking' => $booking,
            'category' => $category,
            'ticketNumber' => $ticketNumber,
            'groupLabel' => $groupLabel,
            'admitsPerTicket' => $admitsPerTicket,
            'attendeeName' => $attendeeName,
            'attendeeEmail' => $attendeeEmail,
            'qrPath' => $qrPath,
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', public_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        file_put_contents($pdfPath, $dompdf->output());

        return [$pdfPath];
    }

    /**
     * Record that the QR email was sent for this booking's payment.
     */
    private function recordNotificationSent(Booking $booking): void
    {
        if (! $booking->payment_id) {
            return;
        }

        $booking->payment()->update(['notified_at' => now()]);

        try {
            $booking->forceFill(['notified_at' => now()])->save();
        } catch (\Throwable $e) {
            Log::warning('Booking notified_at could not be recorded.', [
                'booking_id' => $booking->id,
                'exception' => $e::class,
            ]);
        }
    }
}
