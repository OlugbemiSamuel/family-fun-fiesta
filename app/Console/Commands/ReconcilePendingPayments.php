<?php

namespace App\Console\Commands;

use App\Http\Controllers\PaymentController;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Safety net for payments that Paystack accepted but this application has not
 * finished recording (no booking, no QR email, or a stuck "pending" row).
 *
 * It re-verifies each unfinished reference directly against Paystack, so it
 * does not depend on the webhook or on the buyer returning to the callback URL.
 * Verification itself is idempotent, so running this repeatedly is safe.
 */
class ReconcilePendingPayments extends Command
{
    protected $signature = 'payments:reconcile
        {--reference= : Reconcile one specific Paystack reference (ignores --days)}
        {--days=2 : Only re-check payments created within this many days}
        {--limit=25 : Maximum number of payments to check per run}
        {--dry-run : List the payments that would be checked without contacting Paystack}';

    protected $description = 'Re-verify unfinished Paystack payments and re-issue missing ticket QR emails';

    public function handle(PaymentController $paymentController): int
    {
        if (trim((string) config('paystack.sec')) === '') {
            $this->error('PAYSTACK_SEC_KEY is not configured, so payments cannot be reconciled.');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $limit = max(1, (int) $this->option('limit'));
        $since = Carbon::now()->subDays($days);

        $reference = trim((string) $this->option('reference'));
        $explicit = $reference !== '';

        if ($explicit) {
            if (! preg_match('/\A[A-Za-z0-9._-]{1,120}\z/', $reference)) {
                $this->error('The reference contains invalid characters.');

                return self::FAILURE;
            }

            // An explicit reference is checked directly against Paystack, even
            // when no local payment attempt was stored. This is the recovery
            // path for payments that never reached the database.
            $references = collect([$reference]);
        } else {
            $references = $this->unfinishedPayments($since)
                // Least recently checked first, so a permanently failing row cannot
                // starve the rest of the queue. The timestamp is touched after each
                // attempt below.
                ->orderBy('updated_at')
                ->orderBy('id')
                ->limit($limit)
                ->pluck('tx_ref')
                ->filter(fn ($value) => is_string($value) && $value !== '')
                ->values();
        }

        if ($references->isEmpty()) {
            $this->info('No unfinished payments to reconcile.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $local = Payment::query()
                ->whereIn('tx_ref', $references)
                ->get()
                ->keyBy('tx_ref');

            $this->table(
                ['Reference', 'Local status', 'Notified', 'Created'],
                $references->map(function (string $ref) use ($local) {
                    $payment = $local->get($ref);

                    return [
                        $ref,
                        $payment?->status ?? 'no local row',
                        $payment?->notified_at?->toDateTimeString() ?? 'no',
                        $payment?->created_at?->toDateTimeString() ?? '-',
                    ];
                })->all()
            );

            return self::SUCCESS;
        }

        $confirmed = 0;
        $needsReview = 0;
        $stillPending = 0;
        $exitCode = self::SUCCESS;

        foreach ($references as $ref) {
            $payment = Payment::query()->where('tx_ref', $ref)->first();

            try {
                $result = $paymentController->verify($ref);
                $statusCode = $result->getStatusCode();
                $decoded = json_decode((string) $result->getContent(), true);
                $message = is_array($decoded) ? (string) ($decoded['message'] ?? '') : '';
            } catch (Throwable $exception) {
                $stillPending++;
                Log::warning('Automatic payment reconciliation failed for a reference.', [
                    'payment_id' => $payment?->id,
                    'exception' => $exception::class,
                ]);
                $this->warn('Could not check '.$ref.': '.$exception::class);

                // Still touch the row so the next run moves on to other payments.
                $this->markChecked($ref);

                if ($explicit) {
                    $exitCode = self::FAILURE;
                }

                continue;
            }

            if ($statusCode === 200) {
                $confirmed++;
                $this->line("Confirmed {$ref}");
            } elseif ($statusCode === 422) {
                // Paystack says the payment is successful but the stored order
                // data does not match. That needs a human, so surface it loudly.
                $needsReview++;
                Log::warning('Automatic payment reconciliation needs manual review.', [
                    'payment_id' => $payment?->id,
                    'reason' => $message,
                ]);
                $this->warn("Needs review {$ref}: {$message}");

                if ($explicit) {
                    $exitCode = self::FAILURE;
                }
            } else {
                // 402 (not paid yet), 502 (Paystack unreachable), 500 (internal).
                // Leave the row pending and try again on a later run.
                $stillPending++;
                $this->line("Still pending {$ref}: {$message}");

                if ($explicit) {
                    $exitCode = self::FAILURE;
                }
            }

            $this->markChecked($ref);
        }

        $this->info(sprintf(
            'Reconciled %d payment(s): %d confirmed, %d still pending, %d need review.',
            $references->count(),
            $confirmed,
            $stillPending,
            $needsReview
        ));

        return $exitCode;
    }

    /**
     * Payments that are unfinished from this application's point of view:
     *  - pending attempts that may have actually succeeded at Paystack;
     *  - paid attempts whose QR email was never accepted for sending;
     *  - paid attempts with no confirmed buyer booking.
     */
    private function unfinishedPayments(Carbon $since)
    {
        return Payment::query()
            ->whereNotNull('tx_ref')
            ->where('tx_ref', '!=', '')
            ->whereNotNull('booker_id')
            ->where('created_at', '>=', $since)
            ->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(function ($query) {
                        $query->where('status', 'paid')->whereNull('notified_at');
                    })
                    ->orWhere(function ($query) {
                        $query->where('status', 'paid')
                            ->whereDoesntHave('bookings', function ($booking) {
                                $booking->whereColumn('bookings.booker_id', 'payments.booker_id');
                            });
                    });
            });
    }

    private function markChecked(string $reference): void
    {
        // A query update keeps this working for references that have no local
        // row yet; it is simply a no-op until verify() creates the row.
        Payment::query()
            ->where('tx_ref', $reference)
            ->update(['updated_at' => now()]);
    }
}
