<?php

namespace Tests\Feature;

use App\Mail\QrTicket;
use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentReconciliationCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(string $reference, string $status = 'pending'): array
    {
        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'reconcile-'.uniqid().'@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => $reference,
        ]);
        $payment->status = $status;
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 1500000;
        $payment->save();

        return [$category, $booker, $payment];
    }

    private function fakePaystackSuccess(string $reference, int $bookerId): void
    {
        Http::fake([
            'api.paystack.co/transaction/verify/'.$reference => Http::response([
                'status' => true,
                'data' => [
                    'id' => 987654321,
                    'reference' => $reference,
                    'status' => 'success',
                    'amount' => 1500000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-11-28T10:00:00.000Z',
                    'metadata' => ['booker_id' => $bookerId],
                ],
            ]),
        ]);
    }

    public function test_command_confirms_a_pending_payment_that_paystack_accepted(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        [, $booker, $payment] = $this->makeOrder('FF2026_cronpending');
        $this->fakePaystackSuccess('FF2026_cronpending', $booker->id);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('Confirmed FF2026_cronpending')
            ->assertSuccessful();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'paid',
            'amount_minor' => 1500000,
        ]);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'confirmed' => true,
        ]);
        Mail::assertSent(QrTicket::class);
    }

    public function test_group_tickets_include_one_bonus_adult_per_ticket(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        // 4 × Group of 5 = 20 guests + 4 bonus adults = 24 admissions.
        $category = Category::create([
            'name' => 'Group of 5',
            'amount' => 70000,
            'admits' => 5,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Group Buyer',
            'email' => 'group-'.uniqid().'@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 4,
        ]);

        $payment = new Payment([
            'amount' => 280000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_groupof5',
        ]);
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 28000000;
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_groupof5' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 987654322,
                    'reference' => 'FF2026_groupof5',
                    'status' => 'success',
                    'amount' => 28000000,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-11-28T10:00:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('Confirmed FF2026_groupof5')
            ->assertSuccessful();

        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'ticket_number' => 1,
            'group_label' => 'Group 1',
            'quantity' => 1,
            'confirmed' => true,
        ]);
        // 4 tickets x 6 admissions (Group of 5 = 5 + 1 bonus adult) = 24 unique QRs.
        $this->assertDatabaseCount('bookings', 24);
    }

    public function test_command_does_not_touch_payments_outside_the_lookback_window(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Http::fake();

        [, , $payment] = $this->makeOrder('FF2026_cronold');
        $payment->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();

        $this->artisan('payments:reconcile', ['--days' => 2])
            ->expectsOutputToContain('No unfinished payments')
            ->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_dry_run_lists_candidates_without_calling_paystack(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Http::fake();

        $this->makeOrder('FF2026_crondryrun');

        $this->artisan('payments:reconcile', ['--dry-run' => true])
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDatabaseHas('payments', [
            'tx_ref' => 'FF2026_crondryrun',
            'status' => 'pending',
        ]);
    }

    public function test_command_retries_the_qr_email_for_a_paid_payment_without_notification(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        [$category, $booker, $payment] = $this->makeOrder('FF2026_cronmail', 'paid');

        Booking::create([
            'code' => 'FF26-CRONMAIL',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'payment_id' => $payment->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        $this->fakePaystackSuccess('FF2026_cronmail', $booker->id);

        $this->assertNull($payment->fresh()->notified_at);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('Confirmed FF2026_cronmail')
            ->assertSuccessful();

        $this->assertNotNull($payment->fresh()->notified_at);
        $this->assertDatabaseCount('bookings', 1);
        Mail::assertSent(QrTicket::class);
    }

    public function test_reference_option_reconciles_an_old_payment_outside_the_window(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        [, $booker, $payment] = $this->makeOrder('FF2026_cronoldref');
        $payment->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();
        $this->fakePaystackSuccess('FF2026_cronoldref', $booker->id);

        $this->artisan('payments:reconcile', ['--reference' => 'FF2026_cronoldref'])
            ->expectsOutputToContain('Confirmed FF2026_cronoldref')
            ->assertSuccessful();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'confirmed' => true,
        ]);
    }

    public function test_reference_option_recovers_a_payment_that_has_no_local_row(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Mail::fake();

        // The buyer and ticket exist because init() stored them before calling
        // Paystack, but the payment attempt itself was never persisted.
        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Recovered Buyer',
            'email' => 'recovered@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        Ticket::create([
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'total' => 1,
        ]);

        $this->fakePaystackSuccess('FF2026_recoverednorow', $booker->id);

        $this->artisan('payments:reconcile', ['--reference' => 'FF2026_recoverednorow'])
            ->expectsOutputToContain('Confirmed FF2026_recoverednorow')
            ->assertSuccessful();

        $payment = Payment::query()->where('tx_ref', 'FF2026_recoverednorow')->first();

        $this->assertNotNull($payment);
        $this->assertSame('paid', $payment->status);
        $this->assertSame(1500000, $payment->amount_minor);
        $this->assertSame($booker->id, $payment->booker_id);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'confirmed' => true,
        ]);
        Mail::assertSent(QrTicket::class);
    }

    public function test_reference_option_fails_when_paystack_does_not_confirm_the_reference(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_missing' => Http::response([
                'status' => false,
                'message' => 'Transaction not found',
            ], 404),
        ]);

        $this->artisan('payments:reconcile', ['--reference' => 'FF2026_missing'])
            ->expectsOutputToContain('Still pending FF2026_missing')
            ->assertFailed();

        Http::assertSentCount(1);
        $this->assertDatabaseMissing('payments', ['tx_ref' => 'FF2026_missing']);
    }

    public function test_command_skips_a_paid_payment_that_was_already_notified(): void
    {
        config()->set('paystack.sec', 'test-secret');
        Http::fake();

        [, , $payment] = $this->makeOrder('FF2026_crondone', 'paid');
        $payment->forceFill(['notified_at' => now()])->save();

        Booking::create([
            'code' => 'FF26-CRONDONE',
            'confirmed' => true,
            'booker_id' => $payment->booker_id,
            'category_id' => Ticket::where('booker_id', $payment->booker_id)->value('category_id'),
            'payment_id' => $payment->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('No unfinished payments')
            ->assertSuccessful();

        Http::assertNothingSent();
    }
}
