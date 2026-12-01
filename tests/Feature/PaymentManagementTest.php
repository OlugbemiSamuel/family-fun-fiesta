<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\QrTicketMailer;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class PaymentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_payment_management_is_limited_to_the_configured_verified_admin(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $this->get('/dashboard/payments')->assertRedirect(route('login'));

        $regularUser = User::factory()->create([
            'email' => 'user@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($regularUser)
            ->get('/dashboard/payments')
            ->assertForbidden();

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/dashboard/payments')
            ->assertOk();
    }

    public function test_resending_a_paid_payment_uses_the_existing_booking_and_code(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);

        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+2348012345678',
            'confirmed' => true,
            'is_buyer' => true,
        ]);

        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_existingbooking',
            'tx_id' => 'paystack-transaction',
        ]);
        $payment->status = 'paid';
        $payment->currency = 'NGN';
        $payment->save();

        $booking = Booking::create([
            'code' => 'FF26-EXISTING',
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'payment_id' => $payment->id,
            'quantity' => 1,
            'status' => 'valid',
        ]);

        $mailer = Mockery::mock(QrTicketMailer::class);
        $mailer->shouldReceive('sendForBooking')->once();
        $this->app->instance(QrTicketMailer::class, $mailer);

        $this->actingAs($admin)
            ->post(route('dashboard.payments.resend', $payment))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'code' => 'FF26-EXISTING',
            'payment_id' => $payment->id,
        ]);
        $this->assertNotNull($payment->fresh()->notified_at);
    }

    public function test_a_paid_payment_without_an_existing_booking_cannot_create_one_to_resend(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+2348012345678',
        ]);
        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_nobooking',
            'tx_id' => 'paystack-transaction',
        ]);
        $payment->status = 'paid';
        $payment->save();

        $mailer = Mockery::mock(QrTicketMailer::class);
        $mailer->shouldNotReceive('sendForBooking');
        $this->app->instance(QrTicketMailer::class, $mailer);

        $this->actingAs($admin)
            ->post(route('dashboard.payments.resend', $payment))
            ->assertRedirect()
            ->assertSessionHas('paymentError');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_admin_can_reconcile_a_successful_pending_payment_and_issue_the_buyer_ticket(): void
    {
        config()->set('services.admin.email', 'admin@example.com');
        config()->set('paystack.sec', 'test-secret');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);
        $category = Category::create([
            'name' => 'Standard',
            'amount' => 15000,
            'admits' => 1,
            'event' => 'ff',
        ]);
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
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
            'tx_ref' => 'FF2026_pendingreconcile',
        ]);
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 1500000;
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_pendingreconcile' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 123456789,
                    'reference' => 'FF2026_pendingreconcile',
                    'status' => 'success',
                    'amount' => 1555838,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-11-27T12:00:00.000Z',
                    'metadata' => ['booker_id' => $booker->id],
                ],
            ]),
        ]);

        $mailer = Mockery::mock(QrTicketMailer::class);
        $mailer->shouldReceive('sendOrderToBuyer')->once();
        $this->app->instance(QrTicketMailer::class, $mailer);

        $this->actingAs($admin)
            ->from(route('dashboard.payments'))
            ->post(route('dashboard.payments.reconcile'), [
                'reference' => $payment->tx_ref,
            ])
            ->assertRedirect(route('dashboard.payments'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'paid',
            'amount_minor' => 1555838,
            'expected_amount_minor' => 1500000,
        ]);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'confirmed' => true,
        ]);
        $this->assertNotNull($payment->fresh()->notified_at);
        Http::assertSentCount(2);
    }

    public function test_reconciliation_rejects_a_reference_for_a_different_ticket_buyer(): void
    {
        config()->set('services.admin.email', 'admin@example.com');
        config()->set('paystack.sec', 'test-secret');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);
        $booker = Booker::create([
            'name' => 'Recorded Buyer',
            'email' => 'recorded@example.com',
            'phone' => '+2348012345678',
        ]);
        $payment = new Payment([
            'amount' => 15000,
            'booker_id' => $booker->id,
            'tx_ref' => 'FF2026_mismatchedbuyer',
        ]);
        $payment->status = 'pending';
        $payment->currency = 'NGN';
        $payment->expected_amount_minor = 1500000;
        $payment->save();

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_mismatchedbuyer' => Http::response([
                'status' => true,
                'data' => [
                    'reference' => 'FF2026_mismatchedbuyer',
                    'status' => 'success',
                    'amount' => 1500000,
                    'currency' => 'NGN',
                    'metadata' => ['booker_id' => $booker->id + 1],
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from(route('dashboard.payments'))
            ->post(route('dashboard.payments.reconcile'), [
                'reference' => $payment->tx_ref,
            ])
            ->assertRedirect(route('dashboard.payments'))
            ->assertSessionHas('paymentError');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('bookings', 0);
        Http::assertSentCount(1);
    }

    public function test_admin_can_reconcile_a_successful_payment_with_no_local_payment_row(): void
    {
        config()->set('services.admin.email', 'admin@example.com');
        config()->set('paystack.sec', 'test-secret');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);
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

        // Deliberately no Payment row: this is the live failure being recovered.
        $this->assertDatabaseCount('payments', 0);

        Http::fake([
            'api.paystack.co/transaction/verify/FF2026_recoveredlive' => Http::response([
                'status' => true,
                'data' => [
                    'id' => 123456789,
                    'reference' => 'FF2026_recoveredlive',
                    'status' => 'success',
                    'amount' => 1555838,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'paid_at' => '2026-11-27T12:00:00.000Z',
                    'metadata' => ['booker_id' => $booker->id, 'quantity' => 1],
                ],
            ]),
        ]);

        $mailer = Mockery::mock(QrTicketMailer::class);
        $mailer->shouldReceive('sendOrderToBuyer')->once();
        $this->app->instance(QrTicketMailer::class, $mailer);

        $this->actingAs($admin)
            ->from(route('dashboard.payments'))
            ->post(route('dashboard.payments.reconcile'), [
                'reference' => 'FF2026_recoveredlive',
            ])
            ->assertRedirect(route('dashboard.payments'))
            ->assertSessionHas('status');

        $payment = Payment::query()->where('tx_ref', 'FF2026_recoveredlive')->first();

        $this->assertNotNull($payment);
        $this->assertSame('paid', $payment->status);
        $this->assertSame(1555838, $payment->amount_minor);
        $this->assertSame(1500000, $payment->expected_amount_minor);
        $this->assertSame($booker->id, $payment->booker_id);
        $this->assertDatabaseHas('bookings', [
            'payment_id' => $payment->id,
            'booker_id' => $booker->id,
            'confirmed' => true,
        ]);
        $this->assertNotNull($payment->fresh()->notified_at);
        Http::assertSentCount(2);
    }
}
