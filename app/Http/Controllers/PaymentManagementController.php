<?php

namespace App\Http\Controllers;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Ticket;
use App\Services\QrTicketMailer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentManagementController extends Controller
{
    public function reconcile(Request $request, PaymentController $paymentController): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:120', 'regex:/\A[A-Za-z0-9._-]+\z/'],
        ]);

        $reference = $data['reference'];
        $payment = Payment::query()->where('tx_ref', $reference)->first();

        $secret = (string) config('paystack.sec');

        if ($secret === '') {
            return back()->with('paymentError', 'Paystack verification is not configured on the server.');
        }

        try {
            $response = Http::withToken($secret)
                ->connectTimeout(5)
                ->timeout(15)
                ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException $exception) {
            Log::warning('Paystack payment reconciliation request failed.', [
                'payment_id' => $payment?->id,
                'exception' => $exception::class,
            ]);

            return back()->with('paymentError', 'Paystack could not be reached. Please try again.');
        }

        $paystackData = $response->json('data');

        if (! $response->successful() || $response->json('status') !== true || ! is_array($paystackData)) {
            return back()->with('paymentError', 'Paystack could not verify this payment reference.');
        }

        if (($paystackData['status'] ?? null) !== 'success') {
            return back()->with('paymentError', 'Paystack has not confirmed a successful payment for this reference.');
        }

        if (! hash_equals($reference, (string) ($paystackData['reference'] ?? ''))) {
            return back()->with('paymentError', 'Paystack returned a different payment reference.');
        }

        $metadataBookerId = data_get($paystackData, 'metadata.booker_id');

        if ($payment) {
            if (! $payment->booker_id || (int) $metadataBookerId !== (int) $payment->booker_id) {
                return back()->with('paymentError', 'The payment reference does not match the recorded ticket buyer.');
            }

            $bookerId = (int) $payment->booker_id;
        } else {
            // No local attempt was ever stored. Paystack is the only source of
            // truth here, so recover the buyer from the payment metadata.
            if (! $metadataBookerId) {
                return back()->with('paymentError', 'Paystack did not return a ticket buyer for this payment, so it cannot be matched safely.');
            }

            $bookerId = (int) $metadataBookerId;
        }

        $booker = Booker::find($bookerId);

        if (! $booker) {
            return back()->with('paymentError', 'The ticket buyer for this payment could not be found.');
        }

        $expectedAmountMinor = $payment
            ? ($payment->expected_amount_minor ?? $payment->amount_minor ?? $this->expectedOrderAmountMinor($booker))
            : $this->expectedOrderAmountMinor($booker);

        if ($expectedAmountMinor === null) {
            return back()->with('paymentError', 'The order details for this ticket buyer are incomplete, so the payment cannot be matched safely.');
        }

        $verifiedAmountMinor = (int) ($paystackData['amount'] ?? 0);

        if ($verifiedAmountMinor < (int) $expectedAmountMinor) {
            return back()->with('paymentError', 'Paystack confirms an amount below the recorded ticket order total. No ticket was issued.');
        }

        if ($verifiedAmountMinor > (int) $expectedAmountMinor) {
            Log::warning('Paystack confirmed an amount above the recorded ticket order during admin reconciliation.', [
                'payment_id' => $payment?->id,
                'booker_id' => $booker->id,
                'expected_amount_minor' => (int) $expectedAmountMinor,
                'verified_amount_minor' => $verifiedAmountMinor,
                'admin_user_id' => $request->user()?->id,
            ]);
        }

        $expectedCurrency = strtoupper((string) ($payment?->currency ?: 'NGN'));

        if (! hash_equals($expectedCurrency, strtoupper((string) ($paystackData['currency'] ?? '')))) {
            return back()->with('paymentError', 'The payment currency does not match the recorded order currency.');
        }

        $verification = $paymentController->verify($reference);

        if ($verification->getStatusCode() !== 200) {
            return back()->with('paymentError', 'Paystack confirmed payment, but ticket reconciliation could not finish. Please retry or check the server logs.');
        }

        $payment = Payment::query()->where('tx_ref', $reference)->first();

        if (! $payment) {
            return back()->with('paymentError', 'Payment verification completed, but the payment record could not be found. Please retry.');
        }

        $payment->refresh();
        $booking = $payment->bookings()
            ->where('booker_id', $payment->booker_id)
            ->where('confirmed', true)
            ->latest()
            ->first();

        if ($payment->status !== 'paid' || ! $booking) {
            return back()->with('paymentError', 'Payment verification completed, but no confirmed buyer ticket was found.');
        }

        if (! $payment->notified_at) {
            return back()->with('paymentError', 'Payment and ticket were confirmed, but email delivery is unconfirmed. Use the resend action below to send the ticket.');
        }

        $message = 'Payment reconciled successfully. The buyer ticket is confirmed and the email send is recorded.';

        if ($verifiedAmountMinor > (int) $expectedAmountMinor) {
            $message .= ' Paystack verified an amount above the ticket total; the discrepancy was recorded for review.';
        }

        return back()->with('status', $message);
    }

    /**
     * Expected order total, in kobo, for a buyer recovered from Paystack when no
     * local payment attempt was stored. Returns null when the stored tickets or
     * categories are missing, because issuing a ticket would then be unsafe.
     */
    private function expectedOrderAmountMinor(Booker $booker): ?int
    {
        $tickets = Ticket::query()
            ->with('category')
            ->where('booker_id', $booker->id)
            ->get();

        if ($tickets->isEmpty() || $tickets->contains(fn (Ticket $ticket) => ! $ticket->category)) {
            return null;
        }

        $orderAmountMajor = 0.0;

        foreach ($tickets as $ticket) {
            $orderAmountMajor += (float) $ticket->category->amount * max(1, (int) $ticket->total);
        }

        $orderAmountMinor = (int) round($orderAmountMajor) * 100;

        return $orderAmountMinor > 0 ? $orderAmountMinor : null;
    }

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:paid,pending,failed'],
        ]);

        $payments = Payment::query()
            ->with(['booker', 'bookings.category'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('tx_ref', 'like', '%'.$search.'%')
                        ->orWhereHas('booker', function ($query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Payment $payment) => [
                'id' => $payment->id,
                'reference' => $payment->tx_ref,
                'status' => $payment->status ?? 'pending',
                'amount' => $payment->amount,
                'amount_minor' => $payment->amount_minor,
                'currency' => $payment->currency ?? 'NGN',
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'created_at' => $payment->created_at?->toIso8601String(),
                'notified_at' => $payment->notified_at?->toIso8601String(),
                'send_count' => (int) ($payment->send_count ?? 0),
                'customer' => [
                    'name' => $payment->booker?->name,
                    'email' => $payment->booker?->email,
                    'phone' => $payment->booker?->phone,
                ],
                'bookings' => $payment->bookings->map(fn (Booking $booking) => [
                    'code' => $booking->code,
                    'category' => $booking->category?->name,
                    'quantity' => $booking->quantity,
                    'status' => $booking->status,
                    'is_buyer_booking' => $booking->booker_id === $payment->booker_id,
                ])->values(),
                'can_resend' => $payment->status === 'paid'
                    && $payment->bookings->contains(
                        fn (Booking $booking) => $booking->booker_id === $payment->booker_id
                            && $booking->confirmed
                    ),
            ]);

        return Inertia::render('Payments', [
            'payments' => $payments,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'status' => session('status'),
            'paymentError' => session('paymentError'),
        ]);
    }

    public function resend(Payment $payment, QrTicketMailer $mailer): RedirectResponse
    {
        if ($payment->status !== 'paid') {
            return back()->with('paymentError', 'A QR pass can only be sent for a confirmed, successful payment.');
        }

        $booking = $payment->bookings()
            ->where('booker_id', $payment->booker_id)
            ->where('confirmed', true)
            ->latest()
            ->first();

        if (! $booking) {
            return back()->with('paymentError', 'There is no existing confirmed booking linked to this payment to resend.');
        }

        return $this->deliver($booking, $mailer, $payment);
    }

    public function resendBooker(int $id, QrTicketMailer $mailer): RedirectResponse
    {
        $booking = Booking::query()
            ->where('booker_id', $id)
            ->where('confirmed', true)
            ->latest()
            ->first();

        if (! $booking) {
            return back()->with('paymentError', 'There is no existing confirmed booking for this ticket holder to resend.');
        }

        $payment = $booking->payment_id ? Payment::find($booking->payment_id) : null;

        return $this->deliver($booking, $mailer, $payment);
    }

    public function resendBookings(Request $request, QrTicketMailer $mailer): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:bookings,id'],
        ]);

        $bookings = Booking::query()
            ->whereIn('id', $data['ids'])
            ->where('confirmed', true)
            ->get();

        $sent = 0;
        $failed = 0;

        foreach ($bookings as $booking) {
            try {
                $booking->loadMissing(['booker', 'category']);
                $mailer->sendForBooking($booking, $booking->category, $booking->booker);
                $sent++;

                if ($booking->payment_id) {
                    $this->recordNotificationSent(Payment::find($booking->payment_id), $booking->id);
                }
            } catch (Throwable $exception) {
                $failed++;
                Log::warning('A booking QR email could not be resent.', [
                    'booking_id' => $booking->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        if ($failed > 0) {
            return back()->with('paymentError', "{$sent} QR email(s) sent; {$failed} could not be sent.");
        }

        return back()->with('status', "{$sent} existing QR email(s) sent.");
    }

    private function deliver(Booking $booking, QrTicketMailer $mailer, ?Payment $payment): RedirectResponse
    {
        try {
            $booking->loadMissing(['booker', 'category']);
            $mailer->sendForBooking($booking, $booking->category, $booking->booker);
        } catch (Throwable $exception) {
            Log::error('QR email sending failed', [
                'booking_id' => $booking->id,
                'payment_id' => $payment?->id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return back()->with(
                'paymentError',
                'The QR email could not be sent. Check the server logs.'
            );
        }

        $notificationRecorded = $this->recordNotificationSent($payment, $booking->id);

        if (! $notificationRecorded) {
            return back()->with(
                'paymentError',
                'The existing QR pass was sent, but its send time could not be recorded. Check the recipient email before trying again.'
            );
        }

        $sendCount = $payment?->fresh()?->send_count ?? 0;

        return back()->with('status', "The existing QR pass was sent to the ticket holder. (Sent {$sendCount} time(s).)");
    }

    private function recordNotificationSent(?Payment $payment, int $bookingId): bool
    {
        if (! $payment) {
            return false;
        }

        try {
            $payment->forceFill([
                'notified_at' => now(),
            ])->save();

            return true;
        } catch (Throwable $exception) {
            Log::warning('A QR email was sent, but its payment notification time could not be recorded.', [
                'booking_id' => $bookingId,
                'payment_id' => $payment->id,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }
}
