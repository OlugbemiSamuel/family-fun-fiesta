<?php

namespace App\Services;

use App\Mail\QrTicket;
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
     * Send a single ticket to one recipient.
     *
     * Used when attendee details are collected (one attendee, one unique QR,
     * one single-page PDF) and for manual per-ticket resends from the admin.
     *
     * @param  object  $recipient  Attendee object or the Booker model
     */
    public function sendForBooking(Booking $booking, Category $category, $recipient): void
    {
        $recipientEmail = $recipient->email ?? null;
        $recipientName = $recipient->name ?? $booking->booker?->name ?? 'Guest';

        if (! $recipientEmail || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The ticket holder does not have a valid email address.');
        }

        $qrPath = $this->generateQrCode($booking);
        $pdfPath = $this->singlePdfPath($booking);

        $this->renderPdf([$booking], $category, $pdfPath);

        $this->deliver(
            $recipientEmail,
            $recipientName,
            $booking,
            $category,
            $qrPath,
            [['path' => $pdfPath, 'name' => $this->singleAttachmentName($booking)]],
            [$booking]
        );
    }

    /**
     * Send the buyer every purchased ticket in one email.
     *
     * One PDF per purchased ticket, and one page per admitted guest inside that
     * PDF (Standard = 1, Group of 3 = 4, Group of 5 = 6). Every page carries its
     * own unique QR code.
     *
     * @param  array<int, array<int, Booking>>  $groups  Purchased tickets, each an
     *                                                   ordered list of that ticket's admissions
     */
    public function sendOrderToBuyer(array $groups, Category $category, $recipient): void
    {
        $recipientEmail = $recipient->email ?? null;
        $recipientName = $recipient->name ?? 'Guest';

        if (! $recipientEmail || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The ticket holder does not have a valid email address.');
        }

        $groups = array_values(array_filter($groups, fn ($group) => ! empty($group)));

        if ($groups === []) {
            return;
        }

        $attachments = [];
        $notify = [];
        $contextBooking = null;
        $contextQr = '';

        foreach ($groups as $group) {
            foreach ($group as $booking) {
                if ($contextBooking === null) {
                    $contextBooking = $booking;
                    $contextQr = $this->generateQrCode($booking);
                } else {
                    // QR files are embedded into the PDF, so every page needs one.
                    $this->generateQrCode($booking);
                }

                $notify[] = $booking;
            }

            $pdfPath = $this->groupPdfPath($group[0]);
            $this->renderPdf($group, $category, $pdfPath);
            $attachments[] = [
                'path' => $pdfPath,
                'name' => $this->groupAttachmentName($group[0]),
            ];
        }

        $this->deliver(
            $recipientEmail,
            $recipientName,
            $contextBooking,
            $category,
            $contextQr,
            $attachments,
            $notify
        );
    }

    /**
     * Generate a QR code PNG for the booking's verification URL.
     */
    public function generateQrCode(Booking $booking): string
    {
        // QR PNGs stay public because the email body links to them inline.
        $directory = $this->qrDirectory($booking);
        File::ensureDirectoryExists($directory);

        $filename = $this->qrPathFor($booking);
        $verifyUrl = rtrim(config('app.url', url('/')), '/').'/t/'.$booking->code;

        \QrCode::color(255, 0, 127)
            ->format('png')
            ->size(600)
            ->generate($verifyUrl, $filename);

        return $filename;
    }

    /**
     * Where generated PDFs for this buyer live. Private storage, so a physical
     * public/tickets folder can never shadow the /tickets route.
     */
    private function ticketDirectory(Booking $booking): string
    {
        return storage_path('app/tickets/'.$this->emailKey($booking));
    }

    /**
     * Where the QR PNGs live: public, because the email body embeds them inline.
     */
    private function qrDirectory(Booking $booking): string
    {
        return public_path('qrcode/'.$this->emailKey($booking));
    }

    private function emailKey(Booking $booking): string
    {
        return str_replace(
            ['@', '.'],
            ['_at_', '_dot_'],
            $booking->booker?->email ?? $booking->attendee_email ?? 'unknown'
        );
    }

    private function safeCode(Booking $booking): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $booking->code) ?: 'ticket';
    }

    private function singlePdfPath(Booking $booking): string
    {
        return $this->ticketDirectory($booking).'/'.$this->safeCode($booking).'.pdf';
    }

    private function groupPdfPath(Booking $booking): string
    {
        $order = $booking->order_id ?: preg_replace('/-\d+$/', '', (string) $booking->code);
        $group = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($booking->group_label ?? 'Standard'));

        if ($group === 'Standard') {
            $group .= '-'.$this->safeCode($booking);
        }

        return $this->ticketDirectory($booking).'/'.trim($order.'-'.$group, '-').'.pdf';
    }

    private function singleAttachmentName(Booking $booking): string
    {
        $group = $booking->group_label ?? 'Standard';
        $number = (int) ($booking->ticket_number ?: 1);

        return "{$group}-Ticket-{$number}.pdf";
    }

    private function groupAttachmentName(Booking $booking): string
    {
        $group = $booking->group_label ?? 'Standard';

        return $group === 'Standard'
            ? $group.'-'.$this->safeCode($booking).'.pdf'
            : $group.'.pdf';
    }

    /**
     * Render one PDF containing one page per booking, each page with its own QR.
     *
     * @param  array<int, Booking>  $bookings
     */
    private function renderPdf(array $bookings, Category $category, string $pdfPath): void
    {
        File::ensureDirectoryExists(dirname($pdfPath));

        // Skip regeneration if the PDF already exists (idempotent resends).
        if (file_exists($pdfPath) && filesize($pdfPath) > 0) {
            return;
        }

        $pages = [];

        foreach ($bookings as $booking) {
            $qrPath = $this->qrPathFor($booking);

            $pages[] = [
                'booking' => $booking,
                'ticketNumber' => (int) ($booking->ticket_number ?: 1),
                'groupLabel' => $booking->group_label ?? ($category->isGroup() ? 'Group 1' : 'Standard'),
                'attendeeName' => $booking->attendee_name ?? $booking->booker?->name ?? 'Guest',
                'attendeeEmail' => $booking->attendee_email ?? $booking->booker?->email ?? '',
                'qrDataUri' => $qrPath && file_exists($qrPath)
                    ? 'data:image/png;base64,'.base64_encode(file_get_contents($qrPath))
                    : null,
            ];
        }

        $html = view('pdf.ticket', [
            'category' => $category,
            'pages' => $pages,
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', public_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        file_put_contents($pdfPath, $dompdf->output());
    }

    private function qrPathFor(Booking $booking): string
    {
        return $this->qrDirectory($booking).'/'.$this->safeCode($booking).'.png';
    }

    /**
     * @param  array<int, array{path: string, name: string}>  $attachments
     * @param  array<int, Booking>  $notifyBookings
     */
    private function deliver(
        string $recipientEmail,
        string $recipientName,
        Booking $booking,
        Category $category,
        string $qrPath,
        array $attachments,
        array $notifyBookings
    ): void {
        // In local/development with the log mail driver, write to the log instead
        // of failing outright. Production uses a real mail driver.
        if (config('mail.default') === 'log') {
            Log::info('QR ticket email (log driver, not delivered)', [
                'to' => $recipientEmail,
                'ticket' => $booking->ticketLabel(),
                'pdf_count' => count($attachments),
            ]);

            return;
        }

        Mail::to($recipientEmail, $recipientName)->send(new QrTicket(
            (object) ['name' => $recipientName, 'email' => $recipientEmail],
            $booking,
            $category,
            $qrPath,
            $attachments
        ));

        foreach ($notifyBookings as $notified) {
            $this->recordNotificationSent($notified);
        }
    }

    /**
     * Record that the QR email was sent for this booking and its payment.
     */
    private function recordNotificationSent(Booking $booking): void
    {
        if ($booking->payment_id) {
            $booking->payment()->update(['notified_at' => now()]);
        }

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
