<?php

namespace App\Console\Commands;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Read-only inspection of a single Paystack reference. It prints the local
 * payment row (if any), what Paystack says, the recovered buyer, the stored
 * tickets and the expected order amount. It never changes data and never
 * prints the Paystack secret or the raw metadata payload.
 */
class DiagnosePayment extends Command
{
    protected $signature = 'payments:diagnose
        {reference : The Paystack reference to inspect}';

    protected $description = 'Show local and Paystack state for one payment reference without changing anything';

    public function handle(): int
    {
        $reference = trim((string) $this->argument('reference'));

        if (! preg_match('/\A[A-Za-z0-9._-]{1,120}\z/', $reference)) {
            $this->error('The reference contains invalid characters.');

            return self::FAILURE;
        }

        $payment = Payment::query()->where('tx_ref', $reference)->first();

        $this->info('Reference: '.$reference);

        if ($payment) {
            $this->line('Local payment: row #'.$payment->id);
            $this->table(['Field', 'Value'], [
                ['status', (string) ($payment->status ?? '(null)')],
                ['amount (major)', (string) $payment->amount],
                ['amount_minor', (string) ($payment->amount_minor ?? '(null)')],
                ['expected_amount_minor', (string) ($payment->expected_amount_minor ?? '(null)')],
                ['currency', (string) ($payment->currency ?? '(null)')],
                ['booker_id', (string) ($payment->booker_id ?? '(null)')],
                ['notified_at', $payment->notified_at?->toDateTimeString() ?? '(null)'],
                ['bookings', (string) $payment->bookings()->count()],
            ]);
        } else {
            $this->warn('Local payment: no row for this reference.');
        }

        $secret = (string) config('paystack.sec');
        $paystack = null;

        if ($secret === '') {
            $this->warn('Paystack: PAYSTACK_SEC_KEY is not configured, so it cannot be checked.');
        } else {
            try {
                $response = Http::withToken($secret)
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));

                if ($response->successful() && $response->json('status') === true && is_array($response->json('data'))) {
                    $paystack = $response->json('data');
                } else {
                    $this->warn('Paystack: could not verify this reference (HTTP '.$response->status().').');
                }
            } catch (Throwable $exception) {
                $this->warn('Paystack: request failed ('.$exception::class.').');
            }
        }

        if ($paystack !== null) {
            $this->table(['Paystack field', 'Value'], [
                ['status', (string) ($paystack['status'] ?? '(null)')],
                ['reference', (string) ($paystack['reference'] ?? '(null)')],
                ['amount (minor)', (string) ($paystack['amount'] ?? '(null)')],
                ['currency', (string) ($paystack['currency'] ?? '(null)')],
                ['channel', (string) ($paystack['channel'] ?? '(null)')],
                ['paid_at', (string) ($paystack['paid_at'] ?? '(null)')],
                ['metadata.booker_id', (string) (data_get($paystack, 'metadata.booker_id') ?? '(null)')],
                ['metadata.quantity', (string) (data_get($paystack, 'metadata.quantity') ?? '(null)')],
            ]);
        }

        $bookerId = $payment?->booker_id ?? data_get($paystack, 'metadata.booker_id');
        $booker = $bookerId ? Booker::find($bookerId) : null;

        if (! $booker) {
            $this->warn('Buyer: could not resolve a ticket buyer for this reference.');

            return $this->finish($reference);
        }

        $this->line(sprintf(
            'Buyer: #%d %s <%s> %s (confirmed: %s)',
            $booker->id,
            (string) $booker->name,
            (string) $booker->email,
            (string) ($booker->phone ?? '-'),
            $booker->confirmed ? 'yes' : 'no'
        ));

        $tickets = Ticket::query()->with('category')->where('booker_id', $booker->id)->get();

        if ($tickets->isEmpty()) {
            $this->warn('Tickets: none stored for this buyer.');
        } else {
            $rows = [];
            $expectedAmountMajor = 0.0;
            $incomplete = false;

            foreach ($tickets as $ticket) {
                $category = $ticket->category;
                $lineMinor = $category
                    ? (int) round((float) $category->amount * max(1, (int) $ticket->total)) * 100
                    : null;

                if ($lineMinor === null) {
                    $incomplete = true;
                } else {
                    $expectedAmountMajor += (float) $category->amount * max(1, (int) $ticket->total);
                }

                $rows[] = [
                    '#'.$ticket->id,
                    $category?->name ?? '(missing category)',
                    (string) max(1, (int) $ticket->total),
                    $category ? number_format((float) $category->amount, 2) : '-',
                    $lineMinor === null ? '-' : (string) $lineMinor,
                ];
            }

            $this->table(['Ticket', 'Category', 'Qty', 'Unit (NGN)', 'Line (minor)'], $rows);

            if ($incomplete) {
                $this->warn('Expected order amount: cannot be computed because a ticket category is missing.');
            } else {
                $expectedMinor = (int) round($expectedAmountMajor) * 100;
                $this->line('Expected order amount: '.$expectedMinor.' minor');

                if ($paystack !== null) {
                    $paystackAmount = (int) ($paystack['amount'] ?? -1);

                    $this->line('Amount check: '.(
                        $paystackAmount < $expectedMinor
                            ? 'below the ticket order total (Paystack '.((string) ($paystack['amount'] ?? '(null)')).')'
                            : ($paystackAmount === $expectedMinor
                                ? 'matches Paystack'
                                : 'Paystack confirms an amount above the ticket total ('.((string) ($paystack['amount'] ?? '(null)')).')')
                    ));
                }
            }
        }

        $bookingQuery = Booking::query()->where('booker_id', $booker->id);
        $bookingCount = (clone $bookingQuery)->count();
        $confirmedBuyerBooking = (clone $bookingQuery)->where('confirmed', true)->latest()->first();

        $this->line(sprintf(
            'Bookings: %d total, %s',
            $bookingCount,
            $confirmedBuyerBooking
                ? 'confirmed buyer booking '.$confirmedBuyerBooking->code
                : 'no confirmed buyer booking'
        ));

        if ($payment) {
            $this->line('QR email recorded: '.($payment->notified_at?->toDateTimeString() ?? 'no'));
        }

        return $this->finish($reference);
    }

    private function finish(string $reference): int
    {
        $this->newLine();
        $this->comment('Next step: php artisan payments:reconcile --reference='.$reference);

        return self::SUCCESS;
    }
}
